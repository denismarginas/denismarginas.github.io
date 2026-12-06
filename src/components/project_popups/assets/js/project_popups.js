(function () {
    'use strict';

    var popup = null;
    var scroll = null;
    var ids = [];
    var src = '';
    var cache = {};
    var current = '';
    var loaded = '';
    var pushed = false;
    var token = 0;

    function hashId() {
        try { return decodeURIComponent((window.location.hash || '').slice(1)); } catch (e) { return ''; }
    }

    function load(id) {
        if (!cache[id]) {
            cache[id] = fetch(src.replace('{id}', encodeURIComponent(id)), { credentials: 'same-origin' })
                .then(function (response) {
                    if (!response.ok) throw new Error(response.status);
                    return response.text();
                })
                .catch(function (error) {
                    delete cache[id];
                    throw error;
                });
        }
        return cache[id];
    }

    function hydrate(root) {
        root.dispatchEvent(new CustomEvent('dm:content', { bubbles: true }));
        if (window.UtilitySlider && window.UtilitySlider.initAll) window.UtilitySlider.initAll(root);
        if (window.VideoControls && window.VideoControls.initAll) window.VideoControls.initAll();
        if (window.transitions && window.transitions.refresh) window.transitions.refresh();
        window.dispatchEvent(new Event('resize'));
    }

    function pauseVideos() {
        Array.prototype.forEach.call(scroll.querySelectorAll('video'), function (video) { if (!video.paused) video.pause(); });
    }

    function open(id, fromNavigation) {
        if (current === id && !popup.hidden) return;
        current = id;
        pushed = !!fromNavigation;
        popup.hidden = false;
        document.documentElement.classList.add('project-popup-open');
        var close = popup.querySelector('.project-popup-close');
        if (close) close.focus({ preventScroll: true });
        if (loaded === id) {
            scroll.scrollTop = 0;
            return;
        }

        var ticket = ++token;
        pauseVideos();
        scroll.innerHTML = '';
        popup.classList.add('is-loading');
        load(id).then(function (html) {
            if (ticket !== token) return;
            scroll.innerHTML = html;
            scroll.scrollTop = 0;
            loaded = id;
            var content = scroll.firstElementChild;
            if (content) {
                popup.setAttribute('aria-label', content.getAttribute('data-project-popup-title') || id);
                popup.setAttribute('style', content.getAttribute('style') || '');
            }
            hydrate(scroll);
        }).catch(function () {
            if (ticket === token) close();
        }).then(function () {
            if (ticket === token) popup.classList.remove('is-loading');
        });
    }

    function hide() {
        token++;
        popup.hidden = true;
        popup.classList.remove('is-loading');
        pauseVideos();
        current = '';
        document.documentElement.classList.remove('project-popup-open');
    }

    function close() {
        if (popup.hidden) return;
        var id = current;
        hide();
        if (hashId() !== id) return;
        if (pushed) {
            pushed = false;
            window.history.back();
        } else if (window.history.replaceState) {
            window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
        }
    }

    function sync(fromNavigation) {
        var id = hashId();
        if (ids.indexOf(id) !== -1) open(id, fromNavigation);
        else if (id === '' && !popup.hidden) hide();
    }

    function linkId(link) {
        var href = link.getAttribute('href') || '';
        var index = href.indexOf('#');
        if (index === -1) return '';
        var id;
        try { id = decodeURIComponent(href.slice(index + 1)); } catch (e) { return ''; }
        return ids.indexOf(id) !== -1 ? id : '';
    }

    function init() {
        popup = document.querySelector('[data-project-popups]');
        if (!popup) return;
        if (popup.parentNode !== document.body) document.body.appendChild(popup);
        scroll = popup.querySelector('.project-popup-scroll');
        ids = (popup.getAttribute('data-project-popups') || '').split(/\s+/).filter(Boolean);
        src = popup.getAttribute('data-project-popups-src') || '';

        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-project-popup-close]')) {
                event.preventDefault();
                close();
                return;
            }
            var link = event.target.closest('a[href*="#"]');
            if (!link || popup.hidden || !scroll.contains(link)) return;
            var hash = link.getAttribute('href');
            if (hash.charAt(0) !== '#') return;
            var target = scroll.querySelector('[id="' + hash.slice(1).replace(/"/g, '') + '"]');
            if (!target) return;
            event.preventDefault();
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        document.addEventListener('pointerover', function (event) {
            var link = event.target.closest && event.target.closest('a[href*="#"]');
            var id = link ? linkId(link) : '';
            if (id) load(id).catch(function () {});
        }, { passive: true });

        document.addEventListener('keydown', function (event) {
            if (popup.hidden || event.key !== 'Escape') return;
            var imagePopup = document.getElementById('popup');
            if (imagePopup && !imagePopup.hidden) return;
            close();
        });

        window.addEventListener('hashchange', function () { sync(true); });
        sync(false);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
