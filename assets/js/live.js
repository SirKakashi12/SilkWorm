/* assets/js/live.js - refreshes the Live Egg page every 2 seconds (no page reload). */
(function () {
    'use strict';

    var root = document.getElementById('liveRoot');
    if (!root) { return; }

    var feedUrl   = root.getAttribute('data-url');
    var TH        = {
        veryCold: parseFloat(root.getAttribute('data-very-cold')),
        cold:     parseFloat(root.getAttribute('data-cold')),
        hot:      parseFloat(root.getAttribute('data-hot'))
    };
    var REFRESH_MS = 2000;
    var ZONE_CLASSES = ['z-ok', 'z-warn', 'z-danger', 'z-fault', 'z-dead'];
    var SVG_NS = 'http://www.w3.org/2000/svg';

    var dot    = document.getElementById('liveDot');
    var status = document.getElementById('liveStatus');
    var banner = document.getElementById('connBanner');

    function field(card, name) { return card.querySelector('[data-f="' + name + '"]'); }
    function setText(card, name, text) { var el = field(card, name); if (el) { el.textContent = text; } }
    function num(v, d) { return (v === null || v === undefined) ? '\u2014' : Number(v).toFixed(d); }

    function ago(s) {
        if (s === null || s === undefined) { return 'never'; }
        if (s < 5)    { return 'just now'; }
        if (s < 60)   { return s + ' s ago'; }
        if (s < 3600) { return Math.floor(s / 60) + ' min ago'; }
        if (s < 86400){ return Math.floor(s / 3600) + ' h ago'; }
        return Math.floor(s / 86400) + ' d ago';
    }
    function duration(s) {
        if (s === null || s === undefined) { return '\u2014'; }
        var d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
        return (d ? d + 'd ' : '') + (h ? h + 'h ' : '') + m + 'm';
    }
    function signal(rssi) {
        if (rssi === null || rssi === undefined) { return '\u2014'; }
        var q = rssi >= -60 ? 'Excellent' : rssi >= -70 ? 'Good' : rssi >= -80 ? 'Fair' : 'Weak';
        return q + ' (' + rssi + ' dBm)';
    }

    function svgEl(name, attrs) {
        var el = document.createElementNS(SVG_NS, name);
        Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
        return el;
    }

    function drawChart(svg, trend) {
        while (svg.firstChild) { svg.removeChild(svg.firstChild); }
        var W = 640, H = 170, padL = 36, padR = 8, padT = 10, padB = 20;
        if (!trend || trend.length < 2) {
            var t = svgEl('text', { x: W / 2, y: H / 2, 'text-anchor': 'middle', fill: '#5d6b63', 'font-size': '13' });
            t.textContent = 'Not enough history yet (one point is saved per minute)';
            svg.appendChild(t);
            return;
        }
        var vals = trend.map(function (p) { return p.v; });
        var lo = Math.min.apply(null, vals.concat([TH.veryCold - 3]));
        var hi = Math.max.apply(null, vals.concat([TH.hot + 3]));
        var plotW = W - padL - padR, plotH = H - padT - padB;
        function X(i) { return padL + (i / (trend.length - 1)) * plotW; }
        function Y(v) { return padT + (1 - (v - lo) / (hi - lo)) * plotH; }

        svg.appendChild(svgEl('rect', { x: padL, y: Y(TH.hot), width: plotW, height: Y(TH.cold) - Y(TH.hot), fill: '#e3f3e8' }));
        [[TH.veryCold, '#d4501c'], [TH.cold, '#e08a00'], [TH.hot, '#e08a00']].forEach(function (l) {
            svg.appendChild(svgEl('line', { x1: padL, x2: W - padR, y1: Y(l[0]), y2: Y(l[0]), stroke: l[1], 'stroke-width': 1, 'stroke-dasharray': '4 4' }));
            var lab = svgEl('text', { x: padL - 4, y: Y(l[0]) + 4, 'text-anchor': 'end', fill: '#5d6b63', 'font-size': '10' });
            lab.textContent = l[0];
            svg.appendChild(lab);
        });
        var pts = trend.map(function (p, i) { return X(i).toFixed(1) + ',' + Y(p.v).toFixed(1); }).join(' ');
        svg.appendChild(svgEl('polyline', { points: pts, fill: 'none', stroke: '#2f6b3f', 'stroke-width': 2, 'stroke-linejoin': 'round' }));

        [[0, 'start'], [trend.length - 1, 'end']].forEach(function (e) {
            var tx = svgEl('text', { x: X(e[0]), y: H - 5, 'text-anchor': e[1], fill: '#5d6b63', 'font-size': '10' });
            tx.textContent = trend[e[0]].t;
            svg.appendChild(tx);
        });
    }

    function updateCard(card, c) {
        ZONE_CLASSES.forEach(function (z) { card.classList.remove(z); });
        card.classList.toggle('is-offline', !c.online);
        if (c.online) { card.classList.add('z-' + c.zone_class); }

        setText(card, 'temp', c.temp === null ? '\u2014' : c.temp.toFixed(2));
        setText(card, 'zone', c.online ? c.zone_text : 'Offline \u2013 ' + c.zone_text + ' (last known)');
        setText(card, 'online', c.online ? 'Online' : 'Offline');
        setText(card, 'age', ago(c.age));
        setText(card, 'cj', c.cj === null ? '\u2014' : c.cj.toFixed(2) + ' \u00B0C');
        if (c.latched) {
            setText(card, 'dead', 'LATCHED (dead)');
        } else if (c.dead_in !== null && c.zone === 2) {
            setText(card, 'dead', c.dead_in + ' s left');
        } else {
            setText(card, 'dead', 'Not counting');
        }
        setText(card, 'fault', '0x' + c.fault.toString(16).toUpperCase().padStart(2, '0'));
        setText(card, 'rssi', signal(c.rssi));
        setText(card, 'uptime', duration(c.uptime));
        setText(card, 'pending', c.reset_pending ? 'Reset requested \u2013 waiting for the device\u2026' : '');

        var fb = field(card, 'faultbox');
        if (fb) {
            if (c.fault_text && c.fault_text.length) {
                fb.textContent = 'Sensor problem: ' + c.fault_text.join('; ');
                fb.style.display = 'block';
            } else {
                fb.style.display = 'none';
            }
        }
        var svg = field(card, 'chart');
        if (svg) { drawChart(svg, c.trend); }
    }

    function render(data) {
        var anyOnline = false;
        data.channels.forEach(function (c) {
            var card = root.querySelector('[data-channel="' + c.id + '"]');
            if (!card) { window.location.reload(); return; }   // a new sensor appeared
            if (c.online) { anyOnline = true; }
            updateCard(card, c);
        });
        dot.className = 'dot ' + (anyOnline ? 'on' : 'off');
        status.textContent = (data.channels.length === 0)
            ? 'Waiting for the first sensor reading\u2026'
            : (anyOnline ? 'Live \u2013 updated ' + data.server_time : 'No sensor is online \u2013 showing last known values');
    }

    function tick() {
        fetch(feedUrl, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) {
                if (r.status === 401) { window.location.reload(); throw new Error('login'); }
                if (!r.ok) { throw new Error('http ' + r.status); }
                return r.json();
            })
            .then(function (data) { banner.classList.remove('show'); render(data); })
            .catch(function () { banner.classList.add('show'); dot.className = 'dot off'; status.textContent = 'Connection lost'; })
            .then(function () { setTimeout(tick, REFRESH_MS); });
    }

    var initial = document.getElementById('liveInitial');
    if (initial) { try { render(JSON.parse(initial.textContent)); } catch (e) { /* first tick will fill it */ } }
    setTimeout(tick, REFRESH_MS);
})();
