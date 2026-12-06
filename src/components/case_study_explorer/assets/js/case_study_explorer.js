(function () {
    'use strict';

    function target(link) {
        return decodeURIComponent(link.getAttribute('href').slice(1));
    }

    function ready(panel) {
        return Promise.all(Array.prototype.map.call(panel.querySelectorAll('img'), function (img) {
            if (img.complete && img.naturalWidth) return null;
            img.loading = 'eager';
            return img.decode ? img.decode().catch(function () {}) : null;
        }));
    }

    function setup(root) {
        var links = Array.prototype.slice.call(root.querySelectorAll('.anchor-index-link[href^="#"]'));
        var panels = Array.prototype.slice.call(root.querySelectorAll('[data-case-study-panel]'));
        var stage = root.querySelector('.case-study-explorer-stage');
        var list = root.querySelector('.anchor-index-list');
        var prev = root.querySelector('[data-case-study-prev]');
        var next = root.querySelector('[data-case-study-next]');
        if (!links.length || !panels.length) return;

        list.setAttribute('role', 'tablist');
        links.forEach(function (link) {
            link.setAttribute('role', 'tab');
            link.setAttribute('aria-controls', target(link));
        });

        var token = 0;

        function vertical() {
            return window.getComputedStyle(list).flexDirection === 'column';
        }

        function edges() {
            var down = vertical();
            var pos = down ? list.scrollTop : list.scrollLeft;
            var max = down ? list.scrollHeight - list.clientHeight : list.scrollWidth - list.clientWidth;
            var start = pos > 2;
            var end = pos < max - 2;
            var names = down ? ['mask-fade-y', 'mask-fade-top', 'mask-fade-bottom'] : ['mask-fade-x', 'mask-fade-left', 'mask-fade-right'];
            var other = down ? ['mask-fade-x', 'mask-fade-left', 'mask-fade-right'] : ['mask-fade-y', 'mask-fade-top', 'mask-fade-bottom'];
            other.forEach(function (name) { list.classList.remove(name); });
            list.classList.toggle(names[0], start && end);
            list.classList.toggle(names[1], start && !end);
            list.classList.toggle(names[2], !start && end);
        }

        function reveal(item) {
            if (vertical()) {
                if (list.scrollHeight <= list.clientHeight) return;
                var top = item.offsetTop - list.offsetTop;
                if (top < list.scrollTop || top + item.offsetHeight > list.scrollTop + list.clientHeight) {
                    list.scrollTo({ top: top - (list.clientHeight - item.offsetHeight) / 2, behavior: 'smooth' });
                }
                return;
            }
            if (list.scrollWidth <= list.clientWidth) return;
            var left = item.offsetLeft - list.offsetLeft;
            if (left < list.scrollLeft || left + item.offsetWidth > list.scrollLeft + list.clientWidth) {
                list.scrollTo({ left: left - (list.clientWidth - item.offsetWidth) / 2, behavior: 'smooth' });
            }
        }

        var queued = false;
        function queueEdges() {
            if (queued) return;
            queued = true;
            window.requestAnimationFrame(function () { queued = false; edges(); });
        }

        list.addEventListener('scroll', queueEdges, { passive: true });
        window.addEventListener('resize', queueEdges);
        if ('ResizeObserver' in window) new ResizeObserver(queueEdges).observe(list);
        edges();

        function show(id, keepHeight) {
            var panel = panels.filter(function (p) { return p.id === id; })[0];
            if (!panel) return null;

            var run = ++token;
            if (keepHeight && !panel.hidden) return panel;
            if (keepHeight) stage.style.minHeight = stage.offsetHeight + 'px';

            panels.forEach(function (p) { p.hidden = p !== panel; });
            links.forEach(function (link) {
                var on = target(link) === id;
                link.setAttribute('aria-selected', on ? 'true' : 'false');
                if (on) {
                    link.setAttribute('aria-current', 'true');
                    reveal(link.parentElement);
                } else {
                    link.removeAttribute('aria-current');
                }
            });

            var at = panels.indexOf(panel);
            if (prev) prev.disabled = at <= 0;
            if (next) next.disabled = at >= panels.length - 1;

            if (keepHeight) {
                ready(panel).then(function () {
                    if (run !== token) return;
                    window.requestAnimationFrame(function () { stage.style.minHeight = ''; });
                });
            }
            return panel;
        }

        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                var id = target(link);
                if (!show(id, true)) return;
                try { history.replaceState(null, '', '#' + encodeURIComponent(id)); } catch (e) {}
                if (root.getBoundingClientRect().top < 0) root.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
            link.addEventListener('pointerenter', function () {
                var panel = panels.filter(function (p) { return p.id === target(link); })[0];
                if (panel) ready(panel);
            }, { once: true });
        });

        function step(dir) {
            var at = panels.filter(function (p) { return !p.hidden; }).map(function (p) { return panels.indexOf(p); })[0] || 0;
            var link = links[at + dir];
            if (link) link.click();
        }
        if (prev) prev.addEventListener('click', function () { step(-1); });
        if (next) next.addEventListener('click', function () { step(1); });

        function fromHash(scroll) {
            var id = decodeURIComponent(window.location.hash.slice(1));
            var panel = id ? show(id, false) : null;
            if (panel && scroll) window.requestAnimationFrame(function () { root.scrollIntoView({ block: 'start' }); });
            return panel;
        }

        if (!fromHash(true)) show(panels[0].id, false);
        window.addEventListener('hashchange', function () { fromHash(true); });

        function preload() {
            panels.forEach(ready);
        }
        if (document.readyState === 'complete') window.setTimeout(preload, 300);
        else window.addEventListener('load', function () { window.setTimeout(preload, 300); }, { once: true });
    }

    function init() {
        document.querySelectorAll('[data-case-study-explorer]').forEach(setup);
    }

    document.addEventListener('dm:content', function (event) {
        event.target.querySelectorAll('[data-case-study-explorer]').forEach(setup);
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
