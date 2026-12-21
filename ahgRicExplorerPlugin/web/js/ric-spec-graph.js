/**
 * RiC Explorer: graphs drawn as the OpenRiC convention asks
 * (https://openric.org/spec/graph-drawing.html): a shape, colour and icon per kind of
 * entity, named lines, the open record larger, a key, and the same graph as a list.
 *
 * Shapes, colours and icons come from @openric/viewer (openric-viewer.umd.js), so
 * this file holds none of its own.
 */
window.RicSpecGraph = (function() {
    'use strict';

    var GROUND = '#1a1a2e';

    /**
     * The convention's own drawings (https://openric.org/assets/graph-icons/), in a 96 by 96
     * box: the shape, the room it takes, and where its icon sits [left, top, size].
     */
    var DRAWING = {
        'round-rectangle': { el: ['rect', { x: 8, y: 8, width: 80, height: 80, rx: 16 }], room: [8, 8, 88, 88], icon: [22, 22, 52] },
        ellipse: { el: ['circle', { cx: 48, cy: 48, r: 42 }], room: [6, 6, 90, 90], icon: [22, 22, 52] },
        hexagon: { el: ['polygon', { points: '26,10 70,10 92,48 70,86 26,86 4,48' }], room: [4, 10, 92, 86], icon: [22, 22, 52] },
        octagon: { el: ['polygon', { points: '32,6 64,6 90,32 90,64 64,90 32,90 6,64 6,32' }], room: [6, 6, 90, 90], icon: [22, 22, 52] },
        pentagon: { el: ['polygon', { points: '48,5 92,38 75,90 21,90 4,38' }], room: [4, 5, 92, 90], icon: [24, 28, 48] },
        diamond: { el: ['polygon', { points: '48,3 93,48 48,93 3,48' }], room: [3, 3, 93, 93], icon: [26, 26, 44] },
        triangle: { el: ['polygon', { points: '48,5 93,90 3,90' }], room: [3, 5, 93, 90], icon: [28, 46, 40] },
        barrel: { el: ['path', { d: 'M12,14 Q48,2 84,14 V82 Q48,94 12,82 Z' }], room: [12, 8, 84, 88], icon: [22, 22, 52] },
        tag: { el: ['polygon', { points: '6,12 64,12 92,48 64,84 6,84' }], room: [6, 12, 92, 84], icon: [16, 24, 48] }
    };

    function drawing(shape) { return DRAWING[shape] || DRAWING.ellipse; }

    function short(type) { return String(type || '').split(/[#\/:]/).pop(); }

    /**
     * The feed, made safe to draw: one node per id, no line without both its ends, and
     * the holder marked. A repository is a corporate body in RiC-O; its relation says
     * that it holds the record, and the convention draws it as an octagon.
     */
    function prepare(data) {
        var byId = {}, nodes = [], edges = [], seen = {};
        (data.nodes || []).forEach(function(n) {
            if (byId[n.id]) return;
            byId[n.id] = { id: n.id, label: n.label || 'Unknown', type: n.type, atomUrl: n.atomUrl || null, verified: Number(n.verified) > 0 };
            if (n.shape) byId[n.id].shape = n.shape;
            nodes.push(byId[n.id]);
        });
        (data.edges || []).forEach(function(e) {
            var key = [e.source, e.label, e.target].join('|');
            if (!byId[e.source] || !byId[e.target] || seen[key]) return;
            seen[key] = true;
            edges.push({ source: e.source, target: e.target, label: e.label || '', style: e.style });
            var name = String(e.label || '').replace(/\s/g, '').toLowerCase();
            var holder = /^(has(orhad)?holder|is(orwas)?heldby)$/.test(name) ? byId[e.target] : (/^is(orwas)?holderof$/.test(name) ? byId[e.source] : null);
            if (holder && short(holder.type) === 'CorporateBody') holder.shape = 'octagon';
        });
        return { nodes: nodes, edges: edges };
    }

    /** The record this page is about: /recordset/829, /record/829 or /recordpart/829. */
    function focusOf(graph, recordId) {
        var end = new RegExp('/(recordset|recordpart|record)/' + recordId + '$');
        var hit = graph.nodes.filter(function(n) { return end.test(n.id); })[0];
        return hit ? hit.id : null;
    }

    function draw2D(container, graph, focus, layout) {
        var cy = OpenricViewer.init2D(container, graph, { focus: focus, tooltip: false, layout: layout });
        if (!cy) return null;
        // Each icon where the convention puts it: low in the triangle, left in the tag.
        Object.keys(DRAWING).forEach(function(name) {
            var room = DRAWING[name].room, icon = DRAWING[name].icon, w = room[2] - room[0], h = room[3] - room[1];
            cy.style().selector('node[icon][shape = "' + name + '"]').style({
                'background-width': 100 * icon[2] / w + '%', 'background-height': 100 * icon[2] / h + '%',
                'background-position-x': 100 * (icon[0] - room[0]) / (w - icon[2]) + '%',
                'background-position-y': 100 * (icon[1] - room[1]) / (h - icon[2]) + '%'
            });
        });
        // Line names are hidden while they are too small to read, and come back on zooming in.
        cy.style().selector('edge').style({ 'min-zoomed-font-size': 6, 'text-background-color': GROUND }).update();
        // Labels are cut at 30 characters; pointing at an entity shows the whole one.
        var whole = {};
        graph.nodes.forEach(function(n) { whole[n.id] = n.label; });
        cy.on('mouseover', 'node', function(ev) { container.title = whole[ev.target.id()] || ''; });
        cy.on('mouseout', 'node', function() { container.title = ''; });
        return cy;
    }

    function escape(text) {
        var el = document.createElement('i');
        el.textContent = text;
        return el.innerHTML;
    }

    /** The same icon on each solid, on the side that faces the reader, whichever way the graph turns. */
    function addIcons3D(g) {
        if (!window.THREE) return;
        var solid = g.nodeThreeObject(), pictures = {}, loader = new THREE.TextureLoader();
        g.nodeThreeObject(function(n) {
            var group = solid(n), uri = OpenricViewer.getIcon(n, n.colour);
            if (!uri) return group;
            pictures[uri] = pictures[uri] || loader.load(uri);
            var icon = new THREE.Sprite(new THREE.SpriteMaterial({ map: pictures[uri], depthWrite: false }));
            var r = n.focus ? 7 : 4, centre = new THREE.Vector3();
            var cone = n.shape === 'triangle', size = r * (cone ? 0.75 : 1.05);
            icon.scale.set(size, size, 1);
            icon.onBeforeRender = function(renderer, scene, camera) {
                group.getWorldPosition(centre);
                icon.position.copy(camera.position).sub(centre).setLength(r * 1.4);
                if (cone) icon.position.y -= r * 0.45;
                icon.updateMatrixWorld(true);
            };
            group.add(icon);
            return group;
        });
    }

    function draw3D(container, graph, focus) {
        var g = OpenricViewer.init3D(container, graph, {
            focus: focus, tooltip: false,
            ForceGraph3D: function() { return ForceGraph3D({ controlType: 'orbit' }); }
        });
        if (!g) return null;
        // 3d-force-graph sets its lamps for three.js r155 and later, where light is counted
        // PI times weaker. With an older three.js every colour would bleach towards white.
        if (window.THREE && parseInt(THREE.REVISION, 10) < 155) {
            g.lights().forEach(function(lamp) { lamp.intensity /= Math.PI; });
        }
        addIcons3D(g);
        // Labels are plain text.
        return g.backgroundColor(GROUND)
            .nodeLabel(function(n) { return escape(n.name); })
            .linkLabel(function(l) { return escape(l.label); });
    }

    function svg(name, attributes) {
        var el = document.createElementNS('http://www.w3.org/2000/svg', name);
        Object.keys(attributes).forEach(function(k) { el.setAttribute(k, attributes[k]); });
        return el;
    }

    /** One entity as the convention draws it, icon included, for the key. */
    function picture(node) {
        var d = drawing(OpenricViewer.getShape(node)), colour = OpenricViewer.getColour(node);
        var whole = svg('svg', { width: 26, height: 26, viewBox: '0 0 96 96', 'aria-hidden': 'true' });
        var body = svg(d.el[0], d.el[1]), uri = OpenricViewer.getIcon(node, colour);
        body.setAttribute('fill', colour);
        whole.appendChild(body);
        if (uri) whole.appendChild(svg('image', { href: uri, x: d.icon[0], y: d.icon[1], width: d.icon[2], height: d.icon[2] }));
        return whole;
    }

    function kindOf(node) { return node.shape === 'octagon' ? 'Holder' : short(node.type); }

    /** One entry for each kind in this drawing. `names` gives the kind's name in the reader's language. */
    function key(container, graph, names) {
        var done = {};
        container.textContent = '';
        graph.nodes.forEach(function(n) {
            var kind = kindOf(n), name = names[kind] || kind;
            if (done[name]) return;
            done[name] = true;
            var item = document.createElement('li');
            item.className = 'list-inline-item me-3';
            item.appendChild(picture(n));
            item.appendChild(document.createTextNode(' ' + name));
            container.appendChild(item);
        });
    }

    /** The same graph in words, for a reader who cannot use the drawing. */
    function list(container, graph, names) {
        var byId = {};
        graph.nodes.forEach(function(n) { byId[n.id] = n; });
        function entity(n) {
            var url = /^\/(?!\/)/.test(n.atomUrl || '') ? n.atomUrl : null;
            var el = document.createElement(url ? 'a' : 'span');
            if (url) el.href = url;
            el.textContent = n.label;
            var whole = document.createElement('span');
            whole.appendChild(el);
            whole.appendChild(document.createTextNode(' (' + (names[kindOf(n)] || kindOf(n)) + ')'));
            return whole;
        }
        container.textContent = '';
        graph.edges.forEach(function(e) {
            var item = document.createElement('li');
            item.appendChild(entity(byId[e.source]));
            item.appendChild(document.createTextNode(' - ' + (e.label || '').toLowerCase() + ' - '));
            item.appendChild(entity(byId[e.target]));
            container.appendChild(item);
        });
    }

    /** A whole page's graph: the drawing, its key and its list. `chain` lays it out from top to bottom. */
    function page(ids, names, chain) {
        var byId = function(id) { return document.getElementById(id); };
        var graph = prepare(JSON.parse(byId(ids.data).textContent || '{}'));
        if (!graph.nodes.length) return null;
        var first = graph.nodes[0].id;
        var layout = chain
            // From the record down, in the order of custody.
            ? { name: 'breadthfirst', directed: true, roots: [first], animate: false, padding: 30, spacingFactor: 1.2 }
            // The open record in the middle, everything else around it.
            : { name: 'concentric', animate: false, padding: 40, minNodeSpacing: 70, levelWidth: function() { return 1; },
                concentric: function(n) { return n.data('id') === first ? 2 : 1; } };
        key(byId(ids.key), graph, names);
        list(byId(ids.list), graph, names);
        var cy = draw2D(byId(ids.graph), graph, first, layout);
        if (!cy) return null;
        graph.nodes.forEach(function(n) {
            if (n.verified) cy.getElementById(n.id).style({ 'border-width': 3, 'border-color': '#ffffff' });
        });
        // Swung out to the side: straight, it runs back up the custody chain and hides it.
        cy.edges('[label = "current custody"]').style({ 'curve-style': 'unbundled-bezier', 'control-point-distances': -220, 'control-point-weights': 0.5 });
        // With few entities the fit would blow the labels up to poster size.
        if (cy.zoom() > 1.6) { cy.zoom(1.6); cy.center(); }
        return cy;
    }

    return { page: page, prepare: prepare, focusOf: focusOf, draw2D: draw2D, draw3D: draw3D, key: key, list: list };
})();
