/*!
 * Suivi des visiteurs — Shop DropDown
 *
 * Ajouté automatiquement à chaque page par le middleware TrackVisitor (jamais pour un administrateur connecté).
 *
 * Ce qui est mesuré :
 *  - pour chaque page : temps passé (onglet visible uniquement), défilement maximum (%), temps de chargement ;
 *  - les actions sur les produits uniquement :
 *      · ouverture d'un produit (clic sur une carte ou un lien produit, où qu'il soit),
 *      · clics sur la fiche produit (Ajouter au panier, Commander, photos, tailles…),
 *      · choix d'une option sur la fiche produit (taille, pointure, quantité).
 *  Les ajouts / retraits du panier sont enregistrés par le serveur.
 *
 * Rien de ce qui est tapé dans les champs de formulaire n'est lu ni envoyé.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script || !script.dataset.pv || window.__adsVisitorTracker) return;
    window.__adsVisitorTracker = true;

    var PV = script.dataset.pv;
    var ENDPOINT = script.dataset.endpoint || '/vt/collect';
    var FLUSH_MS = parseInt(script.dataset.flush, 10) || 5000;
    var PRODUCT_PREFIX = script.dataset.productPrefix || '';   // ex. « /v3dz-k8m/ »
    var ON_PRODUCT_PAGE = script.dataset.productPage === '1';

    var queue = [];
    var deviceSent = false;
    var maxScroll = 0;
    var startedAt = Date.now();
    var hiddenSince = document.visibilityState === 'hidden' ? Date.now() : null;
    var hiddenTotal = 0;
    var dirty = true;
    var leaving = false;

    /* ------------------------------------------------------------------ */

    function cut(str, len) {
        if (str == null) return null;
        str = String(str).replace(/\s+/g, ' ').trim();
        return str.length > len ? str.slice(0, len) + '…' : str;
    }

    function push(type, label, data) {
        queue.push({ t: type, ts: Date.now(), pt: Math.round(performance.now()), l: label || null, d: data || null });
        dirty = true;
    }

    function visibleDuration() {
        var hidden = hiddenTotal + (hiddenSince ? Date.now() - hiddenSince : 0);
        return Math.max(0, Date.now() - startedAt - hidden);
    }

    function scrollPercent() {
        var doc = document.documentElement;
        var max = Math.max(doc.scrollHeight, document.body ? document.body.scrollHeight : 0) - window.innerHeight;
        if (max <= 0) return 100;
        return Math.max(0, Math.min(100, Math.round((window.scrollY / max) * 100)));
    }

    /** Slug du produit visé par un lien, ou null */
    function productSlug(a) {
        if (!PRODUCT_PREFIX || !a || !a.href) return null;
        try {
            var url = new URL(a.href, location.href);
            if (url.host !== location.host || url.pathname.indexOf(PRODUCT_PREFIX) !== 0) return null;
            var slug = url.pathname.slice(PRODUCT_PREFIX.length).split('/')[0];
            return slug ? decodeURIComponent(slug) : null;
        } catch (e) { return null; }
    }

    /** Texte lisible d'un bouton, lien ou image (« Ajouter au panier », « Taille M »…) */
    function labelOf(el) {
        if (!el) return null;
        var t = el.getAttribute('aria-label') || el.getAttribute('title') || '';
        if (!t && el.tagName === 'IMG') t = el.getAttribute('alt') ? 'Photo : ' + el.getAttribute('alt') : 'Photo';
        if (!t && el.tagName === 'INPUT') t = el.value;
        if (!t) t = el.innerText || el.textContent || '';
        if (!t && el.querySelector) {
            var img = el.querySelector('img');
            if (img) t = img.getAttribute('alt') ? 'Photo : ' + img.getAttribute('alt') : 'Photo';
        }
        return cut(t, 100);
    }

    function clickable(el) {
        while (el && el.nodeType === 1 && el !== document.body) {
            var tag = el.tagName;
            if (tag === 'A' || tag === 'BUTTON' || tag === 'SUMMARY' || tag === 'LABEL' || tag === 'IMG'
                || el.getAttribute('role') === 'button' || el.hasAttribute('@click') || el.hasAttribute('x-on:click')) {
                return el;
            }
            el = el.parentElement;
        }
        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Infos appareil (une fois par page)                                  */
    /* ------------------------------------------------------------------ */

    var deviceInfo = null;
    (function collectDevice() {
        var n = navigator, s = window.screen || {};
        var conn = n.connection || n.mozConnection || n.webkitConnection;
        var info = {
            language: n.language,
            timezone: (window.Intl && Intl.DateTimeFormat().resolvedOptions().timeZone) || null,
            screen_w: s.width, screen_h: s.height,
            dpr: window.devicePixelRatio,
            touch: ('ontouchstart' in window) || (n.maxTouchPoints > 0),
            memory: n.deviceMemory,
            cores: n.hardwareConcurrency,
            connection: conn ? conn.effectiveType : null,
            pwa: !!(window.matchMedia && (window.matchMedia('(display-mode: standalone)').matches || n.standalone === true))
        };
        // Modèle exact du téléphone (Chrome, Edge, Samsung Internet…)
        if (n.userAgentData && n.userAgentData.getHighEntropyValues) {
            n.userAgentData.getHighEntropyValues(['model', 'platformVersion'])
                .then(function (h) { info.model = h.model || null; info.platform_version = h.platformVersion || null; deviceInfo = info; })
                .catch(function () { deviceInfo = info; });
        } else {
            deviceInfo = info;
        }
    })();

    /* ------------------------------------------------------------------ */
    /* Envoi                                                               */
    /* ------------------------------------------------------------------ */

    function flush(useBeacon) {
        if (!dirty && !useBeacon && deviceSent) return;

        var body = {
            pv: PV,
            events: queue.splice(0, 100),
            page: {
                title: cut(document.title, 250),
                duration_ms: visibleDuration(),
                max_scroll: maxScroll,
                vw: window.innerWidth,
                vh: window.innerHeight
            }
        };
        var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
        if (nav && nav.loadEventEnd > 0) body.page.load_ms = Math.round(nav.loadEventEnd);
        if (!deviceSent && deviceInfo) { body.device = deviceInfo; deviceSent = true; }
        dirty = queue.length > 0;

        var json = JSON.stringify(body);
        var sent = false;
        if (useBeacon && navigator.sendBeacon) {
            try { sent = navigator.sendBeacon(ENDPOINT, new Blob([json], { type: 'text/plain' })); } catch (e) { sent = false; }
        }
        if (!sent && window.fetch) {
            try {
                fetch(ENDPOINT, {
                    method: 'POST', body: json, keepalive: json.length < 60000, credentials: 'same-origin',
                    headers: { 'Content-Type': 'text/plain' }
                }).catch(function () {});
            } catch (e) { /* rien */ }
        }
    }

    // Toutes les 5 s, et toutes les 15 s au minimum pour mettre à jour le temps passé
    var lastBeat = Date.now();
    setInterval(function () {
        if (document.visibilityState === 'visible' && Date.now() - lastBeat >= 15000) { dirty = true; }
        if (dirty || (!deviceSent && deviceInfo)) { lastBeat = Date.now(); flush(false); }
    }, FLUSH_MS);

    /* ------------------------------------------------------------------ */
    /* Page : chargement, temps passé, défilement, sortie                  */
    /* ------------------------------------------------------------------ */

    function onLoad() {
        maxScroll = Math.max(maxScroll, scrollPercent());
        var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
        push('page_load', null, nav ? { navigation: nav.type, load_ms: Math.round(nav.loadEventEnd) } : null);
        flush(false);
    }

    if (document.readyState === 'complete') setTimeout(onLoad, 0);
    else window.addEventListener('load', function () { setTimeout(onLoad, 0); });

    var scrollTimer = null;
    window.addEventListener('scroll', function () {
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(function () {
            var p = scrollPercent();
            if (p > maxScroll) { maxScroll = p; dirty = true; }
        }, 300);
    }, { passive: true });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            hiddenSince = Date.now();
            flush(true);
        } else {
            if (hiddenSince) hiddenTotal += Date.now() - hiddenSince;
            hiddenSince = null;
            leaving = false;
        }
    });

    function leave() {
        if (leaving) return;
        leaving = true;
        push('page_leave', null, { duration_ms: visibleDuration(), max_scroll: maxScroll });
        flush(true);
    }
    window.addEventListener('pagehide', leave);

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) { // retour arrière depuis le cache du navigateur
            leaving = false;
            startedAt = Date.now(); hiddenTotal = 0; hiddenSince = null;
            push('page_load', null, { navigation: 'back_forward' });
        }
    });

    /* ------------------------------------------------------------------ */
    /* Actions sur les produits                                            */
    /* ------------------------------------------------------------------ */

    document.addEventListener('click', function (e) {
        var el = clickable(e.target);
        if (!el) return;

        // 1. Ouverture d'un produit (carte, produit similaire, lien dans le panier…)
        var link = el.closest ? el.closest('a[href]') : null;
        var slug = productSlug(link);
        if (slug) {
            push('product_open', null, { slug: slug }); // le nom du produit est retrouvé par le serveur
            flush(false);
            return;
        }

        // 2. Clic sur un élément de la fiche produit (ajouter au panier, photos, tailles, partage…)
        if (ON_PRODUCT_PAGE) {
            if (el.closest && el.closest('header, nav, footer, #pwa-banner')) return; // menu du site, pas le produit
            if (el.tagName === 'LABEL' && el.control) return; // compté par « product_option »
            push('product_action', labelOf(el), null);
        }
    }, true);

    // Choix d'une option sur la fiche produit (taille, pointure, quantité, liste déroulante)
    document.addEventListener('change', function (e) {
        if (!ON_PRODUCT_PAGE) return;
        var el = e.target;
        if (!el || !el.tagName) return;
        var type = (el.getAttribute('type') || '').toLowerCase();
        if (type === 'password' || type === 'email' || type === 'tel' || type === 'text' || el.tagName === 'TEXTAREA') return;

        var label = null;
        if (el.tagName === 'SELECT') {
            var opt = el.options[el.selectedIndex];
            label = opt ? opt.text : el.value;
        } else if (type === 'radio' || type === 'checkbox') {
            label = (el.labels && el.labels[0] ? el.labels[0].innerText : '') || el.value;
        } else if (type === 'number') {
            label = 'Quantité : ' + el.value;
        }
        if (label) push('product_option', cut(label, 100), null);
    }, true);
})();
