/**
 * IIIF Viewer Manager
 *
 * Manages multiple viewer types and switches between them:
 * - OpenSeadragon for IIIF images
 * - Mirador 3 for rich IIIF viewing
 * - PDF.js for PDF documents
 * - Model Viewer for 3D models
 * - Annotorious for annotations
 *
 * Supports both IIIF Presentation API 2.1 and 3.0 manifests.
 *
 * @author Johan Pieterse - The Archive and Heritage Group
 * @version 1.1.0
 */

// WCAG 1.1.1 / 4.1.2 (#213 F-20): OpenSeadragon, alone or inside Mirador, makes its
// canvas focusable with no role or name, so a screen reader meets an anonymous group.
// Name it after the record and say how to operate it.
function labelViewerCanvases() {
    const h1 = document.querySelector('h1');
    const title = h1 ? h1.textContent.replace(/\s+/g, ' ').trim() : '';
    document.querySelectorAll('.openseadragon-canvas:not([aria-label])').forEach((c) => {
        c.setAttribute('role', 'application');
        c.setAttribute('aria-roledescription', 'image viewer');
        c.setAttribute('aria-label', (title ? 'Image: ' + title + '. ' : 'Image. ') + 'Use plus and minus to zoom and the arrow keys to pan.');
    });
}
if (typeof document !== 'undefined') {
    let queued = false;
    new MutationObserver(() => {
        if (queued) { return; }
        queued = true;
        requestAnimationFrame(() => { queued = false; labelViewerCanvases(); });
    }).observe(document.documentElement, { childList: true, subtree: true });
}

export class IiifViewerManager {
    constructor(viewerId, options = {}) {
        this.viewerId = viewerId;
        this.options = {
            objectId: null,
            manifestUrl: null,
            baseUrl: (typeof window !== 'undefined' ? window.location.origin : ''),
            cantaloupeUrl: (typeof window !== 'undefined' ? window.location.origin + '/iiif/2' : '/iiif/2'),
            pluginPath: '/plugins/ahgIiifPlugin',
            defaultViewer: 'openseadragon',
            flags: {},
            osdConfig: {},
            miradorConfig: {},
            embedded: false,
            ...options
        };

        this.currentViewer = null;
        this.osdViewer = null;
        this.miradorInstance = null;
        this.pdfDoc = null;
        this.pdfPage = 1;
        this.pdfScale = 1.5;
        this.annotorious = null;
        this.annotations = [];
        this.contentState = null;
        this.currentCanvasIndex = 0;
        this.pendingContentState = null;  // Holds content state until viewer ready

        this.loaded = {
            osd: false,
            mirador: false,
            pdfjs: false,
            modelViewer: false,
            annotorious: false
        };
    }

    async init() {
        // Content-specific viewers should not be overridden by localStorage
        const contentViewers = ['pdfjs', 'av', 'model-viewer'];
        const isContentSpecific = contentViewers.includes(this.options.defaultViewer);

        // Use content-specific viewer if set, otherwise check localStorage
        const savedViewer = localStorage.getItem('iiif_viewer_pref');

        // Only use saved viewer if it's a valid image viewer type
        const validImageViewers = ['openseadragon', 'mirador'];
        const effectiveSavedViewer = validImageViewers.includes(savedViewer) ? savedViewer : null;

        this.currentViewer = isContentSpecific
            ? this.options.defaultViewer
            : (effectiveSavedViewer || this.options.defaultViewer);

        // Bind events
        this.bindEvents();

        // Load initial viewer with fallback
        try {
            await this.showViewer(this.currentViewer);
        } catch (error) {
            console.error('Initial viewer failed, falling back to openseadragon:', error);
            // Reset localStorage preference on failure
            localStorage.removeItem('iiif_viewer_pref');
            if (this.currentViewer !== 'openseadragon') {
                await this.showViewer('openseadragon');
            }
        }

        // ================================================================
        // IIIF Content State API - apply state from URL if present (#70)
        // ================================================================
        const csParams = new URLSearchParams(window.location.search);
        const csToken = csParams.get('state') || csParams.get('cs');
        if (csToken) {
            // Remove from URL to keep clean
            const cleanUrl = window.location.pathname + window.location.hash;
            window.history.replaceState({}, '', cleanUrl);

            try {
                const decodeRes = await fetch(
                    `${this.options.baseUrl}/iiif/content-state/decode?token=${encodeURIComponent(csToken)}`
                );
                if (decodeRes.ok) {
                    const { contentState } = await decodeRes.json();
                    this.pendingContentState = contentState;
                    // Apply after viewer is ready. A shared view is a region of the
                    // image, which the image viewer can show; Mirador cannot be
                    // driven to it, so open the image viewer for it.
                    this.applyContentStateWhenReady = true;
                    if (this.loaded.osd && this.currentViewer === 'openseadragon') {
                        this.applyContentState(contentState);
                    } else {
                        await this.showViewer('openseadragon');
                    }
                }
            } catch (e) {
                console.warn('Failed to load content state:', e);
            }
        }

        // Load annotations if enabled
        if (this.options.flags.enableAnnotations) {
            await this.loadAnnotations();
        }

        // Store instance in registry keyed by container ID
        if (typeof window !== 'undefined') {
            window.iiifViewerInstances = window.iiifViewerInstances || {};
            window.iiifViewerInstances[this.viewerId] = this;
            // Keep backward-compatible global reference (last initialized)
            window.iiifViewerManager = this;
        }
    }

    bindEvents() {
        const vid = this.viewerId;

        // Viewer toggle buttons
        this.on(`btn-osd-${vid}`, 'click', () => this.showViewer('openseadragon'));
        this.on(`btn-mirador-${vid}`, 'click', () => this.showViewer('mirador'));
        this.on(`btn-pdf-${vid}`, 'click', () => this.showViewer('pdfjs'));
        this.on(`btn-3d-${vid}`, 'click', () => this.showViewer('model-viewer'));
        this.on(`btn-av-${vid}`, 'click', () => this.showViewer('av'));

        // Close mirador
        this.on(`close-mirador-${vid}`, 'click', () => this.showViewer('openseadragon'));

        // Control buttons
        this.on(`btn-fullscreen-${vid}`, 'click', () => this.toggleFullscreen());
        this.on(`btn-newwin-${vid}`, 'click', () => this.openInNewWindow());
        this.on(`btn-download-${vid}`, 'click', () => this.downloadImage());
        this.on(`btn-annotations-${vid}`, 'click', () => this.toggleAnnotations());
        this.on(`btn-manifest-${vid}`, 'click', () => this.copyManifestUrl());
        this.addShareButton();

        // PDF controls
        this.on(`pdf-prev-${vid}`, 'click', () => this.pdfPrevPage());
        this.on(`pdf-next-${vid}`, 'click', () => this.pdfNextPage());
        this.on(`pdf-zoom-in-${vid}`, 'click', () => this.pdfZoom(0.25));
        this.on(`pdf-zoom-out-${vid}`, 'click', () => this.pdfZoom(-0.25));

        // Thumbnail strip
        const thumbs = document.querySelectorAll(`#thumbs-${vid} .thumb-item`);
        thumbs.forEach(thumb => {
            thumb.addEventListener('click', () => {
                const index = parseInt(thumb.dataset.index);
                this.goToPage(index);

                // Update active state
                thumbs.forEach(t => t.classList.remove('active'));
                thumb.classList.add('active');
            });
        });
    }

    on(elementId, event, handler) {
        const el = document.getElementById(elementId);
        if (el) {
            el.addEventListener(event, handler);
        } else if (elementId.startsWith('btn-')) {
            console.debug(`IiifViewerManager: DOM element #${elementId} not found (button may not be rendered)`);
        }
    }

    // ========================================================================
    // Viewer Switching
    // ========================================================================

    /**
     * Map the values other layers use onto the ones this switch understands.
     *
     * The server sends whatever `viewer_type` holds, and 'mirador-plugin' is the
     * ViewerInjector's label key - a different namespace from these cases. An
     * unknown value used to fall through the switch silently: every viewer hidden,
     * none shown, nothing thrown, so the openseadragon fallback never ran and the
     * value was then persisted to localStorage. A blank viewer area that survived
     * a reload.
     */
    static normaliseViewerType(viewerType) {
        const aliases = {
            'mirador-plugin': 'mirador',
            'mirador3': 'mirador',
            'osd': 'openseadragon',
            'seadragon': 'openseadragon',
            'openseadragon-plugin': 'openseadragon',
            'pdf': 'pdfjs',
            '3d': 'model-viewer',
        };

        return aliases[viewerType] || viewerType;
    }

    async showViewer(viewerType) {
        const vid = this.viewerId;

        viewerType = IiifViewerManager.normaliseViewerType(viewerType);

        // Hide all viewers
        this.hideElement(`osd-${vid}`);
        this.hideElement(`mirador-wrapper-${vid}`);
        this.hideElement(`pdf-wrapper-${vid}`);
        this.hideElement(`model-wrapper-${vid}`);
        this.hideElement(`av-wrapper-${vid}`);

        // Update button states
        this.updateButtonStates(viewerType);

        // Compare launches Mirador in mosaic mode, so it is only offered while
        // Mirador is the active viewer. classList is a DOM API, not an inline
        // style, so CSP does not touch it.
        document.querySelectorAll('.ahg-iiif-compare-btn').forEach(function (btn) {
            btn.classList.toggle('d-none', 'mirador' !== viewerType);
        });
        // Tell the compare script to re-evaluate: its launcher bar is only shown
        // where a compare button is visible.
        document.dispatchEvent(new CustomEvent('ahg:compare-repaint'));

        // Show the container BEFORE initialising it.
        //
        // Every wrapper was just hidden above, so initialising first means the
        // viewer mounts inside a display:none element and measures zero in every
        // dimension. Mirador lays its workspace out at that size and never
        // re-measures when the wrapper is later shown: the window's title bar
        // renders over a zero-height body and the rest is black. OpenSeadragon
        // survived this only because it re-measures on resize.
        switch (viewerType) {
            case 'openseadragon':
                this.showElement(`osd-${vid}`);
                await this.initOpenSeadragon();
                break;

            case 'mirador':
                this.showElement(`mirador-wrapper-${vid}`);
                await this.initMirador();
                break;

            case 'pdfjs':
                this.showElement(`pdf-wrapper-${vid}`);
                await this.initPdfJs();
                break;

            case 'model-viewer':
                this.showElement(`model-wrapper-${vid}`);
                await this.initModelViewer();
                break;

            case 'av':
                this.showElement(`av-wrapper-${vid}`);
                break;

            default:
                // An unrecognised viewer must not leave the area blank. Show the
                // image viewer, which works for anything with a IIIF service.
                console.warn('Unknown viewer type "' + viewerType + '", using openseadragon');
                this.showElement(`osd-${vid}`);
                await this.initOpenSeadragon();
                viewerType = 'openseadragon';
                break;
        }

        this.currentViewer = viewerType;
        localStorage.setItem('iiif_viewer_pref', viewerType);

        // Re-init annotorious for OSD
        if (viewerType === 'openseadragon' && this.options.flags.enableAnnotations) {
            await this.initAnnotorious();
        }
    }

    updateButtonStates(activeViewer) {
        const vid = this.viewerId;
        const buttons = {
            'openseadragon': `btn-osd-${vid}`,
            'mirador': `btn-mirador-${vid}`,
            'pdfjs': `btn-pdf-${vid}`,
            'model-viewer': `btn-3d-${vid}`,
            'av': `btn-av-${vid}`
        };

        Object.entries(buttons).forEach(([viewer, btnId]) => {
            const btn = document.getElementById(btnId);
            if (btn) {
                if (viewer === activeViewer) {
                    btn.classList.remove('btn-outline-primary');
                    btn.classList.add('btn-primary');
                } else {
                    btn.classList.remove('btn-primary');
                    btn.classList.add('btn-outline-primary');
                }
            }
        });
    }

    // ========================================================================
    // OpenSeadragon
    // ========================================================================

    async initOpenSeadragon() {
        if (this.osdViewer) return;

        const vid = this.viewerId;
        const containerId = `osd-${vid}`;

        try {
            // Load OSD if not loaded
            if (!window.OpenSeadragon) {
                await this.loadScript('/plugins/ahgCorePlugin/web/js/vendor/openseadragon/openseadragon.min.js');
            }

            // Verify OpenSeadragon loaded
            if (!window.OpenSeadragon) {
                console.error('OpenSeadragon failed to load');
                this.showError(containerId, 'The image viewer could not be loaded. Please try again later.');
                return;
            }

            // Fetch manifest to get tile sources
            const manifest = await this.fetchManifest();

            if (!manifest) {
                console.error('Failed to fetch manifest from:', this.options.manifestUrl);
                this.showError(containerId, 'The images for this description could not be loaded. Please try again later.');
                return;
            }

            const tileSources = this.extractTileSources(manifest);

            if (tileSources.length === 0) {
                console.error('No tile sources found in manifest:', manifest);
                this.showError(containerId, 'No images are available for this description.');
                return;
            }

            // Filter out any undefined or invalid tile sources
            const validTileSources = tileSources.filter(ts => ts && typeof ts === 'string' && ts.startsWith('http'));

            if (validTileSources.length === 0) {
                console.error('No valid tile sources after filtering:', tileSources);
                this.showError(containerId, 'No images are available for this description.');
                return;
            }

            console.log('IIIF tile sources:', validTileSources);

            const config = {
                id: containerId,
                prefixUrl: '/plugins/ahgIiifPlugin/web/images/',
                tileSources: validTileSources,
                showNavigator: true,
                navigatorPosition: 'BOTTOM_RIGHT',
                showRotationControl: true,
                showFlipControl: true,
                gestureSettingsMouse: { scrollToZoom: true },
                crossOriginPolicy: 'Anonymous',
                ajaxWithCredentials: this._authToken ? true : false,
                ...(this._authToken ? { ajaxHeaders: { 'Authorization': 'Bearer ' + this._authToken } } : {}),
                ...this.options.osdConfig
            };

            // Multi-image mode
            if (validTileSources.length > 1) {
                config.sequenceMode = true;
                config.showReferenceStrip = true;
                config.referenceStripScroll = 'horizontal';
            }

            this.osdViewer = OpenSeadragon(config);

            // Add error handler for debugging
            this.osdViewer.addHandler('open-failed', (event) => {
                console.error('OpenSeadragon open-failed:', {
                    message: event.message,
                    source: event.source,
                    eventSource: event.eventSource ? 'present' : 'none'
                });
            });

            this.osdViewer.addHandler('tile-load-failed', (event) => {
                console.error('OpenSeadragon tile-load-failed:', {
                    message: event.message,
                    tile: event.tile ? event.tile.url : 'unknown'
                });
            });

            // Sync Annotorious overlay with OSD rotation to prevent upside-down annotations
            this.osdViewer.addHandler('rotate', (event) => {
                const overlay = document.querySelector(`#osd-${vid} .a9s-annotationlayer`);
                if (overlay) {
                    overlay.style.transform = `rotate(${event.degrees}deg)`;
                }
            });

            this.loaded.osd = true;

            // Add Share button to OSD toolbar (guard: method may be unimplemented in this build)
            if (typeof this.addShareButton === 'function') {
                this.addShareButton();
            }

            // Apply any pending content state
            if (this.applyContentStateWhenReady && this.pendingContentState
                && typeof this.applyContentState === 'function') {
                setTimeout(() => this.applyContentState(this.pendingContentState), 500);
            }
        } catch (error) {
            console.error('OpenSeadragon initialization failed:', error);
            this.showError(containerId, 'The image viewer could not be loaded. Please try again later.');
        }
    }

    /**
     * Show error message in viewer container
     */
    showError(containerId, message) {
        const container = document.getElementById(containerId);
        if (container) {
            container.innerHTML = `
                <div role="status" data-ahg-style="display:flex;align-items:center;justify-content:center;height:100%;background:#f8f9fa;color:#212529;text-align:center;padding:20px;">
                    <div>
                        <i class="fas fa-exclamation-triangle" aria-hidden="true" data-ahg-style="font-size:48px;color:#856404;margin-bottom:16px;"></i>
                        <p data-ahg-style="margin:0;font-size:16px;">${message}</p>
                    </div>
                </div>
            `;
        }
    }

    /**
     * Extract tile sources from IIIF manifest
     * Supports both IIIF Presentation API 2.1 and 3.0
     */
    extractTileSources(manifest) {
        const tileSources = [];

        if (!manifest) return tileSources;

        // IIIF Presentation API 3.0
        if (manifest.items && Array.isArray(manifest.items)) {
            manifest.items.forEach(canvas => {
                if (canvas.items && canvas.items[0] && canvas.items[0].items) {
                    canvas.items[0].items.forEach(annotation => {
                        if (annotation.body && annotation.body.service) {
                            const service = Array.isArray(annotation.body.service)
                                ? annotation.body.service[0]
                                : annotation.body.service;

                            if (service && service.id) {
                                // Pass just the URL - OpenSeadragon will auto-detect IIIF
                                tileSources.push(service.id + '/info.json');
                            }
                        }
                    });
                }
            });
        }

        // IIIF Presentation API 2.1
        if (manifest.sequences && Array.isArray(manifest.sequences)) {
            manifest.sequences.forEach(sequence => {
                if (sequence.canvases && Array.isArray(sequence.canvases)) {
                    sequence.canvases.forEach(canvas => {
                        if (canvas.images && Array.isArray(canvas.images)) {
                            canvas.images.forEach(image => {
                                if (image.resource && image.resource.service) {
                                    const service = image.resource.service;
                                    const serviceId = service['@id'] || service.id;

                                    if (serviceId) {
                                        // Pass just the URL - OpenSeadragon will auto-detect IIIF
                                        tileSources.push(serviceId + '/info.json');
                                    }
                                }
                            });
                        }
                    });
                }
            });
        }

        return tileSources;
    }

    // ========================================================================
    // Mirador 3
    // ========================================================================

    async initMirador() {
        if (this.miradorInstance) return;

        const vid = this.viewerId;
        const path = this.options.pluginPath;

        try {
            // Load Mirador CSS (styles are bundled in JS, this is just for any overrides)
            if (!document.getElementById('mirador-css')) {
                const link = document.createElement('link');
                link.id = 'mirador-css';
                link.rel = 'stylesheet';
                link.href = '/plugins/ahgCorePlugin/web/js/vendor/mirador/mirador.min.css';
                document.head.appendChild(link);
            }

            // Load Mirador JS. People who may edit the record get the build with the
            // annotation editor (catalog #294); everyone else the smaller stock build.
            if (!window.Mirador) {
                await this.loadScript(this.options.canAnnotate
                    ? `${path}/public/mirador/mirador-annotations.min.js?v=0.4.0-1`
                    : '/plugins/ahgCorePlugin/web/js/vendor/mirador/mirador.min.js');
            }

            // Verify Mirador loaded
            if (!window.Mirador || !window.Mirador.viewer) {
                console.error('Mirador failed to load');
                // Fall back to OpenSeadragon
                await this.showViewer('openseadragon');
                return;
            }

            // Pre-fetch manifest to validate it (supports both v2.1 and v3.0)
            const manifest = await this.fetchManifest();
            const hasV2 = manifest?.sequences?.[0]?.canvases?.length > 0;
            const hasV3 = manifest?.items?.length > 0;
            if (!manifest || (!hasV2 && !hasV3)) {
                console.error('Invalid manifest for Mirador (no canvases in v2.1 or v3.0):', manifest);
                await this.showViewer('openseadragon');
                return;
            }

            console.log('Initializing Mirador with manifest:', this.options.manifestUrl);

            // Hand Mirador the manifest object already fetched and validated
            // above, instead of a URL for it to fetch again. Under a strict
            // Content-Security-Policy Mirador then makes no manifest request,
            // and the double fetch goes. The copy gets a non-fetchable id so
            // nothing can try to resolve it over the network. If this build of
            // Mirador lacks the store actions, fall back to the URL.
            const actions = window.Mirador.actions || {};
            const inline = typeof actions.receiveManifest === 'function' && typeof actions.addWindow === 'function';
            const inlineId = 'urn:ahg:inline-manifest:' + encodeURIComponent(this.options.manifestUrl);

            const annotationPlugins = (this.options.canAnnotate && window.Mirador.annotationPlugins) || [];
            const annotationConfig = annotationPlugins.length ? {
                annotation: {
                    adapter: (canvasId) => new window.Mirador.AhgAnnotationAdapter(canvasId, this.options.baseUrl, this.options.objectId),
                    exportLocalStorageAnnotations: false
                }
            } : {};

            this.miradorInstance = Mirador.viewer({
                id: `mirador-${vid}`,
                windows: inline ? [] : [{ manifestId: this.options.manifestUrl }],
                window: {
                    allowClose: false,
                    allowMaximize: true,
                    defaultSideBarPanel: 'info',
                    sideBarOpenByDefault: false,
                    panels: {
                        info: true,
                        attribution: true,
                        canvas: true,
                        annotations: true,
                        search: true
                    }
                },
                workspace: {
                    showZoomControls: true,
                    // MUST be 'mosaic' or 'elastic'. Those are the only two cases
                    // in Mirador's workspace switch; anything else matches no case,
                    // renders no workspace component, and leaves the window's title
                    // bar with a zero-height body - which looks like a broken
                    // viewer rather than a bad config value.
                    //
                    // 'single' is NOT a workspace type. It is window.defaultView,
                    // the single-page-versus-book view mode, and it appears in the
                    // bundle often enough to be mistaken for one.
                    type: 'mosaic'
                },
                // The left-hand control panel is for juggling several windows;
                // with one manifest it only costs width, which is scarce on mobile.
                workspaceControlPanel: {
                    enabled: false
                },
                osdConfig: {
                    crossOriginPolicy: 'Anonymous',
                    ajaxWithCredentials: false
                },
                ...this.options.miradorConfig,
                ...annotationConfig
            }, annotationPlugins);

            if (inline) {
                const copy = JSON.parse(JSON.stringify(manifest));
                if (hasV3) {
                    copy.id = inlineId;
                } else {
                    copy['@id'] = inlineId;
                }
                this.miradorInstance.store.dispatch(actions.receiveManifest(inlineId, copy));
                this.miradorInstance.store.dispatch(actions.addWindow({ manifestId: inlineId }));
            }

            this.loaded.mirador = true;
        } catch (error) {
            console.error('Mirador initialization failed:', error);
            // Fall back to OpenSeadragon on error
            await this.showViewer('openseadragon');
        }
    }

    // ========================================================================
    // PDF.js
    // ========================================================================

    async initPdfJs() {
        if (this.pdfDoc) return;

        // Load PDF.js
        if (!window.pdfjsLib) {
            await this.loadScript('/plugins/ahgCorePlugin/web/js/vendor/pdfjs/pdf.min.js');
            pdfjsLib.GlobalWorkerOptions.workerSrc = '/plugins/ahgCorePlugin/web/js/vendor/pdfjs/pdf.worker.min.js';
        }

        // Use direct PDF URL if provided, otherwise get from manifest
        let pdfUrl = this.options.flags.pdfUrl || null;

        if (!pdfUrl) {
            const manifest = await this.fetchManifest();

            if (manifest && manifest.items) {
                for (const canvas of manifest.items) {
                    if (canvas.rendering) {
                        const rendering = Array.isArray(canvas.rendering) ? canvas.rendering[0] : canvas.rendering;
                        if (rendering.format === 'application/pdf') {
                            pdfUrl = rendering.id;
                            break;
                        }
                    }
                }
            }
        }

        if (!pdfUrl) return;

        const loadingTask = pdfjsLib.getDocument(pdfUrl);
        this.pdfDoc = await loadingTask.promise;

        this.pdfPage = 1;
        await this.renderPdfPage();

        this.loaded.pdfjs = true;
    }

    async renderPdfPage() {
        if (!this.pdfDoc) return;

        const vid = this.viewerId;
        const page = await this.pdfDoc.getPage(this.pdfPage);
        const viewport = page.getViewport({ scale: this.pdfScale });

        const canvas = document.getElementById(`pdf-canvas-${vid}`);
        const context = canvas.getContext('2d');

        canvas.height = viewport.height;
        canvas.width = viewport.width;

        await page.render({
            canvasContext: context,
            viewport: viewport
        }).promise;

        // Update page display
        const pageDisplay = document.getElementById(`pdf-page-${vid}`);
        if (pageDisplay) {
            pageDisplay.textContent = `${this.pdfPage} / ${this.pdfDoc.numPages}`;
        }
    }

    pdfPrevPage() {
        if (this.pdfPage > 1) {
            this.pdfPage--;
            this.renderPdfPage();
        }
    }

    pdfNextPage() {
        if (this.pdfDoc && this.pdfPage < this.pdfDoc.numPages) {
            this.pdfPage++;
            this.renderPdfPage();
        }
    }

    pdfZoom(delta) {
        this.pdfScale = Math.max(0.5, Math.min(3, this.pdfScale + delta));
        this.renderPdfPage();
    }

    // ========================================================================
    // Model Viewer (3D)
    // ========================================================================

    async initModelViewer() {
        // Load model-viewer if not loaded
        if (!customElements.get('model-viewer')) {
            await this.loadScript('/plugins/ahgCorePlugin/web/js/vendor/model-viewer.min.js', 'module');
        }

        this.loaded.modelViewer = true;
    }

    // ========================================================================
    // Annotorious
    // ========================================================================

    async initAnnotorious() {
        if (!this.osdViewer || this.annotorious) return;

        const path = this.options.pluginPath;

        // Load Annotorious CSS
        if (!document.getElementById('annotorious-css')) {
            const link = document.createElement('link');
            link.id = 'annotorious-css';
            link.rel = 'stylesheet';
            link.href = `${path}/public/viewers/annotorious/annotorious.min.css`;
            document.head.appendChild(link);
        }

        // Load Annotorious
        if (!window.Annotorious) {
            await this.loadScript(`${path}/public/viewers/annotorious/openseadragon-annotorious.min.js`);
        }

        // Initialize
        this.annotorious = OpenSeadragon.Annotorious(this.osdViewer, {
            locale: 'auto',
            allowEmpty: true,
            widgets: ['COMMENT', 'TAG']
        });

        // Load existing annotations
        if (this.annotations.length > 0) {
            this.annotorious.setAnnotations(this.annotations);
        }

        // Bind events
        this.annotorious.on('createAnnotation', async (annotation) => {
            await this.saveAnnotation(annotation);
        });

        this.annotorious.on('updateAnnotation', async (annotation, previous) => {
            await this.updateAnnotation(annotation);
        });

        this.annotorious.on('deleteAnnotation', async (annotation) => {
            await this.deleteAnnotation(annotation);
        });

        this.loaded.annotorious = true;
    }

    async loadAnnotations() {
        try {
            const response = await fetch(
                `${this.options.baseUrl}/iiif/annotations/object/${this.options.objectId}`
            );

            if (response.ok) {
                const data = await response.json();
                this.annotations = data.items || [];

                if (this.annotorious && this.annotations.length > 0) {
                    this.annotorious.setAnnotations(this.annotations);
                }
            }
        } catch (error) {
            console.error('Failed to load annotations:', error);
        }
    }

    async saveAnnotation(annotation) {
        try {
            const response = await fetch(`${this.options.baseUrl}/iiif/annotations`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    ...annotation,
                    object_id: this.options.objectId
                })
            });

            if (response.ok) {
                const saved = await response.json();
                annotation.id = saved.id;
            }
        } catch (error) {
            console.error('Failed to save annotation:', error);
        }
    }

    async updateAnnotation(annotation) {
        const id = annotation.id.replace('#', '');

        try {
            await fetch(`${this.options.baseUrl}/iiif/annotations/${id}`, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(annotation)
            });
        } catch (error) {
            console.error('Failed to update annotation:', error);
        }
    }

    async deleteAnnotation(annotation) {
        const id = annotation.id.replace('#', '');

        try {
            await fetch(`${this.options.baseUrl}/iiif/annotations/${id}`, {
                method: 'DELETE'
            });
        } catch (error) {
            console.error('Failed to delete annotation:', error);
        }
    }

    toggleAnnotations() {
        if (this.annotorious) {
            const readOnly = this.annotorious.readOnly;
            this.annotorious.setVisible(!readOnly);
        }
    }

    // ========================================================================
    // Controls
    // ========================================================================

    toggleFullscreen() {
        const vid = this.viewerId;
        let element;

        switch (this.currentViewer) {
            case 'mirador':
                element = document.getElementById(`mirador-wrapper-${vid}`);
                break;
            case 'pdfjs':
                element = document.getElementById(`pdf-wrapper-${vid}`);
                break;
            case 'model-viewer':
                element = document.getElementById(`model-wrapper-${vid}`);
                break;
            default:
                element = document.getElementById(`osd-${vid}`);
        }

        if (!document.fullscreenElement) {
            element?.requestFullscreen();
        } else {
            document.exitFullscreen();
        }
    }

    openInNewWindow() {
        // Use the plugin's own /iiif/viewer/:id route, not the static HTML files
        // under web/public/.
        //
        // Stock AtoM's nginx serves /plugins/**/*.{css,png,jpg,js,svg,ico,gif,pdf,
        // woff,woff2,otf,ttf} and nothing else, so a .html file in that tree is
        // 403 Forbidden on every standard install - the sibling .js and .css in
        // the same directory load fine, which makes it look like a permissions
        // fault rather than an extension allowlist. The PHP route needs no nginx
        // change, and its template already carries the CSP nonces.
        const objectId = this.options.objectId;

        if (!objectId) {
            console.error('Cannot open viewer in a new window: no objectId');
            return;
        }

        window.open(`/iiif/viewer/${encodeURIComponent(objectId)}`, '_blank');
    }

    downloadImage() {
        if (this.osdViewer) {
            const tiledImage = this.osdViewer.world.getItemAt(0);
            if (tiledImage) {
                const source = tiledImage.source;
                const downloadUrl = source['@id'] || source.id;
                if (downloadUrl) {
                    window.open(downloadUrl.replace('/info.json', '/full/full/0/default.jpg'), '_blank');
                }
            }
        }
    }

    // ========================================================================
    // IIIF Content State: share the current view, apply a shared one
    // ========================================================================

    /** "Share this view" beside the manifest button (called on bind and on OSD init). */
    addShareButton() {
        const vid = this.viewerId;
        const ref = document.getElementById(`btn-manifest-${vid}`);
        if (!ref || document.getElementById(`btn-share-${vid}`)) return;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.id = `btn-share-${vid}`;
        btn.className = ref.className;
        btn.title = 'Share this view';
        btn.setAttribute('aria-label', 'Share this view');
        btn.innerHTML = '<i class="fas fa-share-alt"></i>';
        ref.insertAdjacentElement('afterend', btn);
        btn.addEventListener('click', () => this.shareCurrentView(btn));
    }

    canvasesOf(manifest) {
        if (!manifest) return [];
        if (Array.isArray(manifest.items)) return manifest.items;
        return (manifest.sequences && manifest.sequences[0] && manifest.sequences[0].canvases) || [];
    }

    /** Encode the image viewer's current page and region as a short link and copy it. */
    async shareCurrentView(btn) {
        if (this.currentViewer !== 'openseadragon' || !this.osdViewer) {
            await this.showViewer('openseadragon');
            this.showShareMessage('Zoom to the detail you want to share, then press Share again.', null);
            return;
        }
        const viewer = this.osdViewer;
        const item = viewer.world.getItemAt(0);
        if (!item) return;

        const manifest = await this.fetchManifest();
        const manifestId = (manifest && (manifest.id || manifest['@id'])) || this.options.manifestUrl;
        const page = typeof viewer.currentPage === 'function' ? viewer.currentPage() : 0;
        const canvas = this.canvasesOf(manifest)[page] || {};
        const canvasId = canvas.id || canvas['@id'] || `${manifestId}/canvas/${page + 1}`;

        // Saved in canvas coordinates, as IIIF Content State specifies, not in the
        // pixels of whichever copy this viewer has: staff see the master, visitors
        // the reference copy, on a canvas of the same (master) size, so the same
        // link means the same area for both.
        const size = item.getContentSize();
        const k = (canvas.width && size.x) ? canvas.width / size.x : 1;
        const r = item.viewportToImageRectangle(viewer.viewport.getBounds(true));
        const cw = Math.round(size.x * k), ch = Math.round(size.y * k);
        const x = Math.max(0, Math.round(r.x * k));
        const y = Math.max(0, Math.round(r.y * k));
        const w = Math.max(1, Math.min(cw - x, Math.round(r.width * k)));
        const h = Math.max(1, Math.min(ch - y, Math.round(r.height * k)));

        try {
            const res = await fetch(`${this.options.baseUrl}/iiif/content-state/encode`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    manifestId, canvasId, region: `xywh=${x},${y},${w},${h}`,
                    shortToken: true, ttlDays: 90, objectId: this.options.objectId,
                }),
            });
            const data = await res.json();
            if (!res.ok || !data.token) throw new Error(data.error || `HTTP ${res.status}`);
            const url = `${window.location.origin}${window.location.pathname}?cs=${encodeURIComponent(data.token)}`;
            let copied = false;
            try { await navigator.clipboard.writeText(url); copied = true; } catch (e) { /* show it instead */ }
            this.showShareMessage(copied ? 'Link to this view copied:' : 'Link to this view:', url);
            if (btn) {
                const html = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i>';
                setTimeout(() => { btn.innerHTML = html; }, 2000);
            }
        } catch (e) {
            this.showShareMessage('Could not share this view: ' + e.message, null, true);
        }
    }

    showShareMessage(text, url, isError = false) {
        const vid = this.viewerId;
        const anchor = document.getElementById(`btn-share-${vid}`) || document.getElementById(`btn-manifest-${vid}`);
        const host = anchor ? (anchor.closest('.d-flex, .btn-toolbar, .btn-group')?.parentElement || anchor.parentElement) : null;
        if (!host) return;
        let box = document.getElementById(`share-msg-${vid}`);
        if (!box) {
            box = document.createElement('div');
            box.id = `share-msg-${vid}`;
            host.insertAdjacentElement('afterend', box);
        }
        box.className = `alert ${isError ? 'alert-danger' : 'alert-success'} small py-2 px-3 my-2`;
        box.textContent = text + ' ';
        if (url) {
            const a = document.createElement('a');
            a.href = url;
            a.textContent = url;
            a.className = 'text-break';
            box.appendChild(a);
        }
        clearTimeout(this._shareMsgTimer);
        this._shareMsgTimer = setTimeout(() => box.remove(), 12000);
    }

    /** Show the page and region a shared link points at. */
    async applyContentState(state) {
        const viewer = this.osdViewer;
        if (!viewer || !state) return;
        this.applyContentStateWhenReady = false;
        const cs = state.canonical || state;
        const json = JSON.stringify(cs);

        const target = typeof cs.target === 'string' ? cs.target : (cs.target && (cs.target.id || cs.target['@id']));
        const manifest = await this.fetchManifest();
        const canvases = this.canvasesOf(manifest);
        let index = 0;
        if (target) {
            index = Math.max(0, canvases.findIndex(c => (c.id || c['@id']) === target.split('#')[0]));
            if (index > 0 && typeof viewer.goToPage === 'function' && index !== viewer.currentPage()) {
                await new Promise(resolve => { viewer.addOnceHandler('open', resolve); viewer.goToPage(index); });
            }
        }

        const m = json.match(/xywh=(?:pixel:)?(\d+(?:\.\d+)?),(\d+(?:\.\d+)?),(\d+(?:\.\d+)?),(\d+(?:\.\d+)?)/);
        const item = viewer.world.getItemAt(0);
        if (m && item) {
            // Canvas coordinates to the pixels of the copy this viewer has.
            const size = item.getContentSize();
            const cw = (canvases[index] || {}).width;
            const k = (cw && size.x) ? size.x / cw : 1;
            const [x, y, w, h] = m.slice(1).map(Number).map(v => v * k);
            viewer.viewport.fitBounds(item.imageToViewportRectangle(x, y, w, h), false);
        }
    }

    copyManifestUrl() {
        const vid = this.viewerId;
        const btn = document.getElementById(`btn-manifest-${vid}`);
        const url = btn?.dataset.url || this.options.manifestUrl;

        navigator.clipboard.writeText(url).then(() => {
            if (btn) {
                const originalHtml = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i>';
                btn.classList.add('btn-success');
                btn.classList.remove('btn-outline-secondary');

                setTimeout(() => {
                    btn.innerHTML = originalHtml;
                    btn.classList.remove('btn-success');
                    btn.classList.add('btn-outline-secondary');
                }, 2000);
            }
        });
    }

    goToPage(index) {
        if (this.osdViewer && this.osdViewer.world.getItemCount() > 1) {
            this.osdViewer.goToPage(index);
        } else if (this.pdfDoc) {
            this.pdfPage = index + 1;
            this.renderPdfPage();
        }
    }

    // ========================================================================
    // Utilities
    // ========================================================================

    async fetchManifest() {
        if (this._manifest) return this._manifest;

        try {
            const headers = {};
            if (this._authToken) {
                headers['Authorization'] = 'Bearer ' + this._authToken;
            }
            const response = await fetch(this.options.manifestUrl, { headers });
            this._manifest = await response.json();

            // Check for Auth 2.0 services in the manifest
            await this.handleAuth2(this._manifest);

            return this._manifest;
        } catch (error) {
            console.error('Failed to fetch manifest:', error);
            return null;
        }
    }

    // ========================================================================
    // IIIF Auth API 2.0
    // ========================================================================

    /**
     * Handle Auth 2.0 probe service pattern.
     * Checks manifest for AuthProbeService2, probes for access,
     * and triggers auth flow if needed.
     */
    async handleAuth2(manifest) {
        if (!manifest || !manifest.service) return;

        // Find AuthProbeService2 in manifest services
        const services = Array.isArray(manifest.service) ? manifest.service : [manifest.service];
        const probeService = services.find(s => s.type === 'AuthProbeService2');

        if (!probeService) return;

        console.log('Auth 2.0: Found probe service:', probeService.id);

        // Probe for access (no token initially)
        const probeResult = await this.probeAuth2(probeService.id);

        if (probeResult && probeResult.status === 200) {
            console.log('Auth 2.0: Access granted');
            return;
        }

        console.log('Auth 2.0: Access denied, status:', probeResult?.status);

        // Find access service
        const accessServices = probeService.service || [];
        const accessService = accessServices.find(s => s.type === 'AuthAccessService2');

        if (!accessService) {
            console.error('Auth 2.0: No access service found');
            return;
        }

        // Try token service first (may already have session from prior auth)
        const tokenService = (accessService.service || []).find(s => s.type === 'AuthAccessTokenService2');

        if (tokenService) {
            const tokenResult = await this.requestAuth2Token(tokenService.id);

            if (tokenResult && tokenResult.accessToken) {
                this._authToken = tokenResult.accessToken;
                console.log('Auth 2.0: Token obtained from existing session');
                // Re-probe with token
                const reProbe = await this.probeAuth2(probeService.id);
                if (reProbe && reProbe.status === 200) {
                    // Invalidate cached manifest to re-fetch with auth
                    this._manifest = null;
                    return;
                }
            }
        }

        // Show auth prompt to user
        await this.showAuth2Prompt(accessService, probeService, tokenService, probeResult);
    }

    /**
     * Call Auth 2.0 probe endpoint.
     */
    async probeAuth2(probeUrl) {
        try {
            const headers = {};
            if (this._authToken) {
                headers['Authorization'] = 'Bearer ' + this._authToken;
            }
            // Append object ID as query param
            const url = new URL(probeUrl, window.location.origin);
            if (this.options.objectId) {
                url.searchParams.set('id', this.options.objectId);
            }
            const response = await fetch(url.toString(), {
                headers,
                credentials: 'include'
            });
            return await response.json();
        } catch (error) {
            console.error('Auth 2.0: Probe failed:', error);
            return null;
        }
    }

    /**
     * Request Auth 2.0 access token via postMessage iframe.
     */
    requestAuth2Token(tokenServiceUrl) {
        return new Promise((resolve) => {
            const messageId = 'auth2-' + Date.now() + '-' + Math.random().toString(36).substr(2, 9);

            // Build token URL with params
            const url = new URL(tokenServiceUrl, window.location.origin);
            url.searchParams.set('messageId', messageId);
            url.searchParams.set('origin', window.location.origin);

            // Listen for postMessage response
            const handler = (event) => {
                const data = event.data;
                if (data && data.messageId === messageId) {
                    window.removeEventListener('message', handler);
                    iframe.remove();
                    clearTimeout(timeout);

                    if (data.type === 'AuthAccessToken2' && data.accessToken) {
                        resolve(data);
                    } else {
                        resolve(null);
                    }
                }
            };

            window.addEventListener('message', handler);

            // Create hidden iframe
            const iframe = document.createElement('iframe');
            iframe.style.display = 'none';
            iframe.src = url.toString();
            document.body.appendChild(iframe);

            // Timeout after 5 seconds
            const timeout = setTimeout(() => {
                window.removeEventListener('message', handler);
                iframe.remove();
                resolve(null);
            }, 5000);
        });
    }

    /**
     * Show Auth 2.0 prompt modal.
     */
    async showAuth2Prompt(accessService, probeService, tokenService, probeResult) {
        const vid = this.viewerId;
        const label = this.extractLabel(accessService.label);
        const heading = this.extractLabel(accessService.heading || probeResult?.heading);
        const note = this.extractLabel(accessService.note || probeResult?.note);

        // Build modal HTML
        const modalId = `auth2-modal-${vid}`;
        const modalHtml = `
            <div class="modal fade" id="${modalId}" tabindex="-1" data-bs-backdrop="static">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">${heading || label || 'Authentication Required'}</h5>
                        </div>
                        <div class="modal-body">
                            <p>${note || 'This resource requires authentication to access.'}</p>
                            ${probeResult?.substitute ? '<p class="text-muted"><small>A lower-resolution preview may be available.</small></p>' : ''}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-primary" id="${modalId}-login">${label || 'Log In'}</button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Inject modal
        const wrapper = document.createElement('div');
        wrapper.innerHTML = modalHtml;
        document.body.appendChild(wrapper);

        // Show modal
        let modal;
        if (window.bootstrap && window.bootstrap.Modal) {
            modal = new bootstrap.Modal(document.getElementById(modalId));
            modal.show();
        } else {
            document.getElementById(modalId).style.display = 'block';
            document.getElementById(modalId).classList.add('show');
        }

        // Handle login button
        const loginBtn = document.getElementById(`${modalId}-login`);
        if (loginBtn) {
            loginBtn.addEventListener('click', async () => {
                // Open access service in new tab
                const authWindow = window.open(accessService.id, '_blank');

                // Poll for tab closure
                const pollInterval = setInterval(async () => {
                    if (authWindow && authWindow.closed) {
                        clearInterval(pollInterval);

                        // Try to get token via iframe postMessage
                        if (tokenService) {
                            const tokenResult = await this.requestAuth2Token(tokenService.id);
                            if (tokenResult && tokenResult.accessToken) {
                                this._authToken = tokenResult.accessToken;
                                console.log('Auth 2.0: Token obtained after login');

                                // Close modal and reload viewer
                                if (modal) modal.hide();
                                wrapper.remove();

                                // Re-init viewer with auth
                                this._manifest = null;
                                this.osdViewer = null;
                                this.miradorInstance = null;
                                this.loaded.osd = false;
                                this.loaded.mirador = false;
                                await this.showViewer(this.currentViewer);
                                return;
                            }
                        }

                        // Token retrieval failed
                        if (modal) modal.hide();
                        wrapper.remove();
                        console.error('Auth 2.0: Failed to obtain token after login');
                    }
                }, 500);
            });
        }
    }

    /**
     * Extract a label string from a IIIF language map.
     */
    extractLabel(langMap) {
        if (!langMap) return null;
        if (typeof langMap === 'string') return langMap;

        // Try current language, then 'en', then 'none', then first available
        const lang = document.documentElement.lang || 'en';
        const values = langMap[lang] || langMap['en'] || langMap['none'] || Object.values(langMap)[0];
        return Array.isArray(values) ? values[0] : values;
    }

    loadScript(src, type = 'text/javascript') {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = src;
            script.type = type;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    showElement(id) {
        const el = document.getElementById(id);
        if (el) el.style.display = 'block';
    }

    hideElement(id) {
        const el = document.getElementById(id);
        if (el) el.style.display = 'none';
    }
}

// Export for non-module usage
if (typeof window !== 'undefined') {
    window.IiifViewerManager = IiifViewerManager;
    window.iiifViewerInstances = window.iiifViewerInstances || {};
    window.iiifViewerManager = null;
}
