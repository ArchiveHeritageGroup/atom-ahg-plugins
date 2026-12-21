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
            byId[n.id] = { id: n.id, label: n.label || 'Unknown', type: n.type, atomUrl: n.atomUrl || null };
            nodes.push(byId[n.id]);
        });
        (data.edges || []).forEach(function(e) {
            var key = [e.source, e.label, e.target].join('|');
            if (!byId[e.source] || !byId[e.target] || seen[key]) return;
            seen[key] = true;
            edges.push({ source: e.source, target: e.target, label: e.label || '' });
            var name = String(e.label || '').replace(/\s/g, '').toLowerCase();
            var holder = /^has(orhad)?holder$/.test(name) ? byId[e.target] : (/^is(orwas)?holderof$/.test(name) ? byId[e.source] : null);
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

    function draw2D(container, graph, focus) {
        var cy = OpenricViewer.init2D(container, graph, { focus: focus, tooltip: false });
        if (!cy) return null;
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

    /** A shape for the key, in a 24 by 24 box. The graph itself is drawn by Cytoscape. */
    function shape(name, colour) {
        function polygon(sides, turn) {
            var points = [];
            for (var i = 0; i < sides; i++) {
                var a = turn + 2 * Math.PI * i / sides;
                points.push((12 + 11 * Math.cos(a)).toFixed(1) + ',' + (12 + 11 * Math.sin(a)).toFixed(1));
            }
            return svg('polygon', { points: points.join(' '), fill: colour });
        }
        switch (name) {
            case 'round-rectangle': return svg('rect', { x: 2, y: 2, width: 20, height: 20, rx: 4, fill: colour });
            case 'barrel': return svg('rect', { x: 1, y: 4, width: 22, height: 16, rx: 6, fill: colour });
            case 'hexagon': return polygon(6, 0);
            case 'octagon': return polygon(8, Math.PI / 8);
            case 'pentagon': return polygon(5, -Math.PI / 2);
            case 'diamond': return polygon(4, -Math.PI / 2);
            case 'triangle': return polygon(3, -Math.PI / 2);
            case 'tag': return svg('polygon', { points: '1,4 16,4 23,12 16,20 1,20', fill: colour });
            default: return svg('circle', { cx: 12, cy: 12, r: 11, fill: colour });
        }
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
            var item = document.createElement('li'), picture = svg('svg', { width: 20, height: 20, viewBox: '0 0 24 24', 'aria-hidden': 'true' });
            picture.appendChild(shape(OpenricViewer.getShape(n), OpenricViewer.getColour(n)));
            item.className = 'list-inline-item me-3';
            item.appendChild(picture);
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

    return { prepare: prepare, focusOf: focusOf, draw2D: draw2D, draw3D: draw3D, key: key, list: list };
})();
