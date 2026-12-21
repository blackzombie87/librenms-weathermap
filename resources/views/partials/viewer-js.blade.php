<script>
(function () {
    'use strict';
    var hoverData = {!! json_encode($hover, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!};
    var traffic = {!! json_encode($traffic, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!};
    var REFRESH_MS = 5 * 60 * 1000;

    var holder = document.getElementById('wm-viewer');
    var image = document.getElementById('wm-image');
    var imap = document.getElementById('weathermap_imap');
    if (!holder || !image) { return; }

    // wrapper so the popover anchor and the traffic overlay can be positioned over the image
    var surface = document.createElement('span');
    surface.className = 'wm-surface';
    image.parentNode.insertBefore(surface, image);
    surface.appendChild(image);

    // ---- imagemap rescaling: the browser scales the image (max-width:100%), area coords stay in map pixels ----
    var logicalW = Number(image.getAttribute('width')) || 0;
    var logicalH = Number(image.getAttribute('height')) || 0;
    var areas = imap ? Array.prototype.slice.call(imap.querySelectorAll('area')) : [];
    areas.forEach(function (area) {
        if (!area.hasAttribute('data-coords')) { area.setAttribute('data-coords', area.getAttribute('coords') || ''); }
    });
    function rescaleAreas() {
        var w = logicalW || image.naturalWidth, h = logicalH || image.naturalHeight;
        var rect = image.getBoundingClientRect();
        if (!(w > 0) || !(h > 0) || !(rect.width > 0) || !(rect.height > 0)) { return; }
        var sx = rect.width / w, sy = rect.height / h;
        var fmt = function (n) { return String(Math.round(n * 100) / 100); };
        areas.forEach(function (area) {
            var raw = area.getAttribute('data-coords') || '';
            if (raw.trim() === '') { return; }
            var orig = raw.split(',').map(Number);
            if (!orig.length || !orig.every(Number.isFinite)) { return; }
            var shape = (area.getAttribute('shape') || 'rect').toLowerCase();
            var out;
            if (shape === 'circle' && orig.length >= 3) {
                out = [orig[0] * sx, orig[1] * sy, orig[2] * Math.min(sx, sy)];
            } else {
                // rect and poly: alternating x,y pairs
                out = orig.map(function (v, i) { return v * (i % 2 === 0 ? sx : sy); });
            }
            area.setAttribute('coords', out.map(fmt).join(','));
        });
    }
    rescaleAreas();
    image.addEventListener('load', rescaleAreas);
    window.addEventListener('resize', rescaleAreas);
    if (window.ResizeObserver) { new ResizeObserver(rescaleAreas).observe(image); }

    // ---- hover popover (Bootstrap 3 popover; content built with DOM/textContent only) ----
    var anchor = null, shown = false, hideTimer = null, shownIndex = null;
    var contentCache = {};

    function buildContent(h) {
        var box = document.createElement('div');
        (h.graphs || []).forEach(function (url) {
            var img = document.createElement('img');
            img.setAttribute('alt', '');
            img.src = url; // lazy: created only when the popover is shown
            box.appendChild(img);
        });
        if (h.notes) {
            var notes = document.createElement('div');
            notes.className = 'wm-notes';
            notes.textContent = h.notes;
            box.appendChild(notes);
        }
        return box;
    }

    function hidePopoverNow() {
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
        if (anchor && shown) { $(anchor).popover('destroy'); }
        shown = false;
        shownIndex = null;
    }

    // delayed hide: moving between the areas of one link must not flash the popover
    function hidePopover() {
        if (hideTimer) { clearTimeout(hideTimer); }
        hideTimer = setTimeout(hidePopoverNow, 150);
    }

    function showPopover(index, h, x, y) {
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
        if (!h || (!h.caption && !(h.graphs || []).length && !h.notes)) { hidePopoverNow(); return; }
        if (shown && shownIndex === index) {
            return; // same item (another area of the same link): keep the popover as it is
        }
        hidePopoverNow();
        if (!anchor) {
            anchor = document.createElement('span');
            anchor.className = 'wm-hover-anchor';
            surface.appendChild(anchor);
        }
        placeAnchor(x, y);
        if (!contentCache[index]) { contentCache[index] = buildContent(h); }
        // RULE: no string from hoverData is ever passed to Bootstrap/jQuery as HTML. Bootstrap 3.4.1 inserts the
        // title with .html() when html:true, so the caption is HTML-escaped via text() first. The content is a
        // cached DOM node built with textContent (appended, not parsed).
        var safeTitle = $('<div>').text(h.caption || ' ').html();
        $(anchor).popover({
            sanitize: true,
            html: true,
            animation: false,
            trigger: 'manual',
            placement: 'auto right',
            container: 'body',
            title: safeTitle,
            content: contentCache[index],
            template: '<div class="popover wm-popover" role="tooltip"><div class="arrow"></div><h3 class="popover-title"></h3><div class="popover-content"></div></div>'
        }).popover('show');
        shown = true;
        shownIndex = index;
    }

    function placeAnchor(x, y) {
        var rect = surface.getBoundingClientRect();
        anchor.style.left = (x - rect.left) + 'px';
        anchor.style.top = (y - rect.top) + 'px';
    }

    // keyboard/touch: anchor at the centre of the area's current (scaled) bounding box
    function areaCentre(area) {
        var nums = (area.getAttribute('coords') || '').split(',').map(Number).filter(Number.isFinite);
        var rect = surface.getBoundingClientRect();
        if (nums.length < 2) { return { x: rect.left, y: rect.top }; }
        var shape = (area.getAttribute('shape') || 'rect').toLowerCase();
        var minX, maxX, minY, maxY;
        if (shape === 'circle' && nums.length >= 3) {
            minX = nums[0] - nums[2]; maxX = nums[0] + nums[2]; minY = nums[1] - nums[2]; maxY = nums[1] + nums[2];
        } else {
            var xs = nums.filter(function (v, i) { return i % 2 === 0; }), ys = nums.filter(function (v, i) { return i % 2 === 1; });
            minX = Math.min.apply(null, xs); maxX = Math.max.apply(null, xs);
            minY = Math.min.apply(null, ys); maxY = Math.max.apply(null, ys);
        }
        var imgRect = image.getBoundingClientRect();
        return { x: imgRect.left + (minX + maxX) / 2, y: imgRect.top + (minY + maxY) / 2 };
    }

    if (imap && window.jQuery && $.fn.popover) {
        Array.prototype.forEach.call(imap.querySelectorAll('area[data-wm-hover]'), function (area) {
            var index = Number(area.getAttribute('data-wm-hover'));
            var h = hoverData[index];
            area.addEventListener('mouseover', function (e) { showPopover(index, h, e.clientX, e.clientY); });
            area.addEventListener('mouseout', hidePopover);
            area.addEventListener('focus', function () { var c = areaCentre(area); showPopover(index, h, c.x, c.y); });
            area.addEventListener('blur', hidePopoverNow);
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hidePopoverNow(); } });
    }

    // ---- traffic pulse (port of upstream js/weathermap.js initTrafficGlow, driven by JSON v2 `traffic`) ----
    (function () {
        var data = traffic;
        if (!data || data.enabled !== true) { return; }
        data.width = Number(data.width); data.height = Number(data.height);
        if (!(data.width > 0) || !(data.height > 0) || !Array.isArray(data.regions) || !data.regions.length) { return; }

        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        var ns = 'http://www.w3.org/2000/svg';
        var svg = null;
        var okPoints = function (points) {
            return Array.isArray(points) && points.length >= 3 && points.every(function (p) {
                return Array.isArray(p) && p.length === 2 && p.every(Number.isFinite);
            });
        };
        function el(name, attrs) {
            var node = document.createElementNS(ns, name);
            Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
            return node;
        }
        function motionChanged() {
            if (svg) { svg.classList.toggle('wm-glow-paused', reduced.matches || document.hidden); }
        }
        function align() {
            if (!svg) { return; }
            var rect = image.getBoundingClientRect();
            svg.style.left = image.offsetLeft + 'px';
            svg.style.top = image.offsetTop + 'px';
            svg.style.width = rect.width + 'px';
            svg.style.height = rect.height + 'px';
        }
        function build() {
            svg = el('svg', { viewBox: '0 0 ' + data.width + ' ' + data.height, preserveAspectRatio: 'none', 'aria-hidden': 'true' });
            svg.classList.add('wm-traffic-glow');
            var defs = el('defs'), maskId = 'wm-glow-mask';
            var mask = el('mask', { id: maskId, maskUnits: 'userSpaceOnUse', maskContentUnits: 'userSpaceOnUse', 'mask-type': 'luminance', x: -30, y: -30, width: data.width + 60, height: data.height + 60 });
            mask.appendChild(el('rect', { x: -30, y: -30, width: data.width + 60, height: data.height + 60, fill: 'white' }));
            (data.occlusions || []).forEach(function (points) {
                if (!okPoints(points)) { return; }
                mask.appendChild(el('polygon', { points: points.map(function (p) { return p.join(','); }).join(' '), fill: 'black', stroke: 'black', 'stroke-width': 2 }));
            });
            defs.appendChild(mask); svg.appendChild(defs);
            var arrows = el('g', { mask: 'url(#' + maskId + ')' });
            svg.appendChild(arrows);
            data.regions.forEach(function (region, index) {
                if (!/^#[0-9a-f]{6}$/i.test(region.colour) || !okPoints(region.points)) { return; }
                var xs = region.points.map(function (p) { return p[0]; }), ys = region.points.map(function (p) { return p[1]; });
                var filterId = maskId + '-filter-' + index;
                var filter = el('filter', {
                    id: filterId, filterUnits: 'userSpaceOnUse', 'color-interpolation-filters': 'sRGB',
                    x: Math.min.apply(null, xs) - 30, y: Math.min.apply(null, ys) - 30,
                    width: Math.max.apply(null, xs) - Math.min.apply(null, xs) + 60,
                    height: Math.max.apply(null, ys) - Math.min.apply(null, ys) + 60
                });
                var merge = el('feMerge');
                [2, 5, 9].forEach(function (radius) {
                    filter.appendChild(el('feGaussianBlur', { 'in': 'SourceGraphic', stdDeviation: radius, result: 'glow-' + radius }));
                    merge.appendChild(el('feMergeNode', { 'in': 'glow-' + radius }));
                });
                merge.appendChild(el('feMergeNode', { 'in': 'SourceGraphic' }));
                filter.appendChild(merge); defs.appendChild(filter);
                var polygon = el('polygon', {
                    points: region.points.map(function (p) { return p.join(','); }).join(' '),
                    fill: 'none', stroke: region.colour, 'stroke-width': 2, 'stroke-linejoin': 'round', filter: 'url(#' + filterId + ')'
                });
                polygon.classList.add('wm-traffic-pulse');
                arrows.appendChild(polygon);
            });
            surface.appendChild(svg);
            align();
            motionChanged();
        }
        build();
        if (reduced.addEventListener) { reduced.addEventListener('change', motionChanged); }
        image.addEventListener('load', align);
        window.addEventListener('resize', align);
        document.addEventListener('visibilitychange', motionChanged);
        if (window.ResizeObserver) { var ro = new ResizeObserver(align); ro.observe(image); ro.observe(holder); }
    })();

    // ---- auto refresh: full page reload so imagemap, hover data, traffic overlay and logical size are all current;
    // postponed while a popover is shown or the tab is hidden ----
    setInterval(function () {
        if (document.hidden || shown) { return; }
        location.reload();
    }, REFRESH_MS);
})();
</script>