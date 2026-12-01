<?php
/**
 * Unified glass Tool Modal — opens the site's interactive tools in one frosted
 * overlay from ANYWHERE: the tools page, the dashboard, a promo block, the
 * footer menu, a featured-tool widget, or any <a> that links to a tool page.
 *
 * Mounted site-wide via footer.php + footer-dashboard.php. Deliberately NOT
 * mounted on the chromeless embed page (footer-embed.php), so a tool loaded in
 * the modal can never recursively spawn another modal inside itself.
 *
 * Behaviour:
 *   - Iframe tools (malnutrition-calculator) load their own WP page with
 *     ?tool_embed=1 (chromeless) inside the modal iframe; the existing
 *     tool-page-shell save / brand-inject / autoresize plumbing runs unchanged.
 *   - The health quiz reuses its existing inline modal (openQuizModal()).
 *   - Progressive enhancement: every trigger is a real <a href> to the tool
 *     page, so tools still work with JS off or when opened in a new tab.
 *
 * The recipe hub/planner (/gastro-meal-planner/) is deliberately NOT a modal
 * tool here — direction 2026-08-20: it's a full page, always the primary
 * entry point, linked to directly from nav/footer/tool cards. Loading the
 * whole hub chromelessly inside this modal's iframe is also what caused the
 * "Add to meal plan" CTA on a single recipe page to open here at the recipe
 * list instead of scrolling to the Weekly Plan — the modal's `tool.url` is a
 * bare page URL with no query string, so a link's own `?add=<slug>#planner`
 * was silently discarded by the interceptor below. "Add to meal plan" now
 * opens its own small native picker instead (assets/js/recipe-quickadd.js) —
 * see single-vance_recipe.php — which is what "modal only for tool features"
 * means in practice: a purpose-built modal for one action, not the whole tool
 * loaded inside a modal.
 *
 * Public API:  window.VanceToolModal.open('<slug>'),  window.VanceToolModal.close()
 * Triggers:    [data-vance-tool-open="<slug>"]  OR  any <a> to a known tool path.
 *              Opt a link out with  data-no-tool-modal  or  target="_blank".
 */

if ( defined( 'VANCE_TOOL_MODAL_RENDERED' ) ) {
    return;
}
define( 'VANCE_TOOL_MODAL_RENDERED', true );

$vance_tm_tools = array(
    'malnutrition-calculator' => array(
        'title'  => vance_get_theme_mod( 'vance_tool_malnutrition_name', 'Gastro Malnutrition Calculator' ),
        'url'    => home_url( '/malnutrition-calculator/' ),
        'inline' => false,
    ),
    'healthcare-quiz' => array(
        'title'  => 'Gastro Self-Assessment',
        'url'    => home_url( '/gastro-health-survey/' ),
        'inline' => true, // reuses openQuizModal()
    ),
    // Gastro Discounts & Freebies tier-1 apply (docs/DISCOUNTS_TOOL_PLAN.md §2/§10
    // step 6). Unlike every other entry here, the URL is a third-party page
    // decided per-scheme at click time — the card sets data-apply-url /
    // data-apply-title on its own trigger (inc/discount-frontend.php's
    // vance_discount_apply_action()), and 'dynamicUrl' below tells the JS to
    // read those instead of this array's (empty) 'url'. 'originStrip' shows
    // "you're on {host}" + a manual "open in a new tab" escape hatch, because
    // this is the one tool here that frames a page we do not control. Keys
    // are camelCase (unlike 'inline' above) because wp_json_encode() ships
    // this array to JS verbatim — no snake_case-to-camelCase translation
    // layer exists, so the PHP key has to already match what the script reads.
    'discount-apply' => array(
        'title'       => 'Apply',
        'url'         => '',
        'inline'      => false,
        'dynamicUrl'  => true,
        'originStrip' => true,
    ),
);

// pathname -> slug map for the global <a> interceptor (lowercased, no trailing slash).
// /gastro-meal-planner and its old aliases are deliberately absent — see the
// file header. Any lingering data-vance-tool-open="ibd-recipes" attribute
// elsewhere in the theme now just no-ops (openModal() returns false for an
// unknown slug and the click falls through to a normal navigation).
$vance_tm_paths = array(
    '/malnutrition-calculator' => 'malnutrition-calculator',
    '/gastro-health-survey'    => 'healthcare-quiz',
    // Legacy path, kept so customizer values and external links
    // saved before the page was renamed still open the modal.
    '/healthcare-quiz'         => 'healthcare-quiz',
);
?>
<div id="vance-tool-modal" class="vance-tool-modal vance-glass-scrim" role="dialog" aria-modal="true"
     aria-hidden="true" aria-labelledby="vance-tool-modal-title">
    <div class="vance-tool-modal__panel vance-glass-panel" tabindex="-1">
        <div class="vance-tool-modal__bar">
            <h2 id="vance-tool-modal-title" class="vance-tool-modal__title">Tool</h2>
            <?php // No "open full page" escape hatch: the modal is the tool surface. ?>
            <div class="vance-tool-modal__bar-actions">
                <button type="button" class="vance-tool-modal__close" data-vance-tool-close aria-label="Close tool">&times;</button>
            </div>
        </div>
        <?php // UI spec §8: a strip naming the third-party host, NOT the modal
              // chrome's own colour — it has to read as "about the framed
              // page", not as part of the hub's UI. Hidden by default; shown
              // only for tools with 'origin_strip' => true (discount-apply). ?>
        <div class="vance-tool-modal__origin" id="vance-tool-modal-origin" hidden>
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 4h6v6"/><path d="M20 4L10 14"/><path d="M18 14v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/></svg>
            <span>You're on <strong id="vance-tool-modal-origin-host"></strong></span>
            <a href="#" id="vance-tool-modal-origin-newtab" target="_blank" rel="noopener">Open in a new tab instead</a>
        </div>
        <div class="vance-tool-modal__body">
            <?php // No loading="lazy": src is only set when the modal opens, and deferring it then is the whole delay. ?>
            <iframe id="vance-tool-modal-iframe" title="Vance tool" allow="clipboard-write" loading="eager" fetchpriority="high"></iframe>
            <div class="vance-tool-modal__loading" aria-hidden="true"><span class="vance-tool-modal__spinner"></span></div>
        </div>
    </div>
</div>
<style>
.vance-tool-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 100000;
    padding: clamp(12px, 3vw, 40px);
    align-items: center;
    justify-content: center;
}
.vance-tool-modal.is-open { display: flex; }
.vance-tool-modal__panel {
    width: 100%;
    max-width: 1180px;
    height: min(92vh, 980px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 0;
}
/* ---------------------------------------------------------------------------
   Match the health quiz's modal treatment (requested 2026-08-28).

   Both modals already worked; they just looked like different products. The
   quiz uses the modal kit (assets/css/vance-modal-kit.css): a flat navy scrim
   and a solid near-white card. This modal used the glass kit: a teal-to-navy
   radial-gradient scrim and a frosted translucent panel. Measured on the live
   site, the two sets of values were:

                  quiz (.vance-mk-scrim / .vance-mk)   this modal (glass)
     scrim        rgba(10,25,41,.55), blur(6px)        radial teal->navy, blur(6px)
     inset        24px 16px                            clamp(12px,3vw,40px)
     panel bg     #f8fafc                              translucent white->teal
     panel blur   none                                 blur(24px) saturate(130%)
     panel border none                                 1px rgba(255,255,255,.65)
     panel shadow 0 24px 60px rgba(10,25,41,.28)       glass shadow

   The glass classes stay on the element rather than being stripped from the
   markup: they carry the `prefers-reduced-transparency` fallbacks, and those
   should keep working. These rules simply restate the visual layer, doubled on
   the element's own class so they out-rank the single-class glass rules on
   specificity rather than on load order — Jetpack Boost concatenates the
   stylesheets and load order is not ours to guarantee.

   Note the glass scrim tints via background-IMAGE, not background-color, so
   both have to be reset or the gradient survives underneath.
   --------------------------------------------------------------------------- */
.vance-tool-modal.vance-glass-scrim {
    padding: 24px 16px;
    background-image: none;
    background-color: rgba(10, 25, 41, 0.55);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
}
.vance-tool-modal__panel.vance-glass-panel {
    background-image: none;
    background-color: #f8fafc;
    border: 0;
    border-radius: var(--radius-surface, 14px);
    box-shadow: 0 24px 60px rgba(10, 25, 41, 0.28);
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
}

.vance-tool-modal__bar {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 14px 20px;
    border-bottom: 1px solid rgba(0,128,128,0.18);
    background: rgba(255,255,255,0.55);
    -webkit-backdrop-filter: blur(8px);
    backdrop-filter: blur(8px);
}
.vance-tool-modal__title {
    font-family: 'Outfit', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0A1929;
    margin: 0;
}
.vance-tool-modal__bar-actions { display: flex; align-items: center; gap: 14px; }
.vance-tool-modal__close {
    width: 40px; height: 40px;
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; line-height: 1; color: #0A1929;
    background: rgba(255,255,255,0.6);
    border: 1px solid rgba(255,255,255,0.7);
    border-radius: var(--radius-control, 6px) !important;
    cursor: pointer;
    transition: background-color .2s ease;
}
.vance-tool-modal__close:hover { background: #fff; }
.vance-tool-modal__close:focus-visible { outline: 3px solid var(--primary-pale); outline-offset: 2px; }
.vance-tool-modal__origin {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 20px;
    font-size: 13px;
    color: #475569;
    background: #F1F5F9; /* deliberately not the modal chrome's colour — see markup comment */
    border-bottom: 1px solid #E2E8F0;
}
.vance-tool-modal__origin strong { color: #0F172A; }
.vance-tool-modal__origin a { margin-left: auto; color: var(--primary-color, #008080); font-weight: 600; text-decoration: none; white-space: nowrap; }
.vance-tool-modal__origin a:hover { text-decoration: underline; }
.vance-tool-modal__body { position: relative; flex: 1 1 auto; min-height: 0; background: #fff; }
.vance-tool-modal__body iframe { width: 100%; height: 100%; border: 0; display: block; background: #fff; }
.vance-tool-modal__loading {
    position: absolute; inset: 0;
    display: flex; align-items: center; justify-content: center;
    background: #fff;
}
.vance-tool-modal__loading.is-hidden { display: none; }
.vance-tool-modal__spinner {
    width: 44px; height: 44px;
    border: 4px solid var(--primary-pale);
    border-top-color: var(--primary-color);
    border-radius: 50%;
    animation: vanceToolSpin .8s linear infinite;
}
@keyframes vanceToolSpin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) {
    .vance-tool-modal__close { transition: none; }
    .vance-tool-modal__spinner { animation-duration: 1.6s; }
}
@media (max-width: 600px) {
    /* Doubled class to match the specificity of the quiz-look overrides above,
       which set an inset and a radius. Without it those would out-rank these
       and the modal would stop going full-bleed on phones. */
    .vance-tool-modal,
    .vance-tool-modal.vance-glass-scrim { padding: 0; }
    .vance-tool-modal__panel,
    .vance-tool-modal__panel.vance-glass-panel {
        max-width: none;
        height: 100vh;
        height: 100dvh;
        border-radius: 0 !important;
        box-shadow: none;
    }
}
</style>
<script>
(function () {
    var CFG = <?php echo wp_json_encode( array( 'tools' => $vance_tm_tools, 'paths' => $vance_tm_paths ) ); ?>;
    var modal = document.getElementById('vance-tool-modal');
    if (!modal) { return; }
    var panel      = modal.querySelector('.vance-tool-modal__panel');
    var titleEl    = document.getElementById('vance-tool-modal-title');
    var iframe     = document.getElementById('vance-tool-modal-iframe');
    var loading    = modal.querySelector('.vance-tool-modal__loading');
    var closeBtn   = modal.querySelector('.vance-tool-modal__close');
    var originEl     = document.getElementById('vance-tool-modal-origin');
    var originHostEl = document.getElementById('vance-tool-modal-origin-host');
    var originTabEl  = document.getElementById('vance-tool-modal-origin-newtab');
    var lastTrigger = null;
    var loadedSlug  = null;
    // Tracked separately from loadedSlug — every discount-apply click shares
    // one slug but a different URL, so the "already loaded, skip" check below
    // has to compare URLs for a dynamic-url tool, not just the slug.
    var loadedUrl   = null;

    function normalizeSlug(slug) {
        return slug ? String(slug).toLowerCase() : '';
    }
    function addEmbedParam(url) {
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'tool_embed=1';
    }

    // Max Mega Menu's phone drawer stacks at z-index 9999999999, far above this
    // modal, so a tool opened from inside it (a Mobile Menu Banner, or a link to
    // a tool page) would load hidden behind the drawer. Close the drawer first
    // through the plugin's own instance, which also clears its overlay and body
    // classes. No-op on desktop, with the drawer shut, or without the plugin.
    function closeMobileMenu() {
        if (!window.jQuery || !document.querySelector('.mega-menu-toggle.mega-menu-open')) { return; }
        var plugin = window.jQuery('#mega-menu-primary-menu').data('maxmegamenu');
        if (plugin && typeof plugin.hideMobileMenu === 'function') {
            plugin.hideMobileMenu();
            // The trigger is now inside a hidden drawer; return focus to the
            // hamburger when the modal closes instead.
            lastTrigger = document.querySelector('.mega-menu-toggle .mega-toggle-animated') || lastTrigger;
        }
    }

    function openModal(slug, trigger) {
        slug = normalizeSlug(slug);
        var tool = CFG.tools[slug];
        if (!tool) { return false; }
        lastTrigger = trigger || document.activeElement || null;
        closeMobileMenu();

        // The quiz keeps its own inline modal.
        if (tool.inline) {
            if (typeof window.openQuizModal === 'function') {
                var qm = document.getElementById('vance-quiz-modal');
                // Modal kit toggles `is-open`, not an inline display style.
                if (qm && qm.classList.contains('is-open')) { return true; } // already open
                window.openQuizModal();
                return true;
            }
            window.location.href = tool.url; // no inline modal on this page
            return true;
        }

        // Iframe tools.
        var url = tool.url;
        var title = tool.title || 'Tool';

        if (tool.dynamicUrl) {
            var applyUrl = trigger && trigger.getAttribute ? trigger.getAttribute('data-apply-url') : '';
            if (!applyUrl) { return false; } // nothing to show — let the click fall through to the real <a href>
            url = applyUrl;
            var t = trigger.getAttribute('data-apply-title');
            if (t) { title = t; }
        }

        titleEl.textContent = title;

        if (originEl) {
            if (tool.originStrip && url) {
                var host = url;
                try { host = new URL(url, window.location.href).host; } catch (e) { /* leave host as the raw url */ }
                if (originHostEl) { originHostEl.textContent = host; }
                if (originTabEl) { originTabEl.href = url; }
                originEl.hidden = false;
            } else {
                originEl.hidden = true;
            }
        }

        // A dynamic-url tool's slug never changes between clicks, so compare
        // the resolved URL instead — otherwise a second scheme's apply page
        // would never load because "discount-apply" already matched.
        if (loadedSlug !== slug || loadedUrl !== url) {
            if (loading) { loading.classList.remove('is-hidden'); }
            iframe.src = tool.dynamicUrl ? url : addEmbedParam(url);
            loadedSlug = slug;
            loadedUrl  = url;
        }
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        (closeBtn || panel).focus();
        return true;
    }

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        if (lastTrigger && document.contains(lastTrigger) && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
        }
        lastTrigger = null;
    }

    if (iframe) {
        iframe.addEventListener('load', function () {
            if (loading) { loading.classList.add('is-hidden'); }
        });
    }

    window.VanceToolModal = { open: openModal, close: closeModal };

    /**
     * Warm a tool on intent.
     *
     * The tool lives two documents deep — the modal iframe loads a WordPress
     * wrapper page, which loads the bundle in an iframe of its own — so a cold
     * click meant waiting for two round trips plus everything the wrapper page
     * pulls in. Prefetching on hover/focus/touch buys the few hundred
     * milliseconds between "the pointer is heading for this" and the click,
     * which is usually the whole perceived delay.
     *
     * <link rel="prefetch"> only, never a hidden iframe: it is a low-priority
     * hint the browser is free to ignore or drop under load, it never executes
     * the page, and it costs nothing for anyone who does not hover a tool.
     * Each tool is warmed at most once per page.
     */
    var warmed = {};
    function warmTool(slug) {
        slug = normalizeSlug(slug);
        var tool = CFG.tools[slug];
        // dynamicUrl tools have no URL to prefetch until the click supplies
        // one (data-apply-url varies per card), so there's nothing to warm.
        if (!tool || tool.inline || tool.dynamicUrl || warmed[slug]) { return; }
        warmed[slug] = true;
        try {
            var link = document.createElement('link');
            link.rel = 'prefetch';
            link.as = 'document';
            link.href = addEmbedParam(tool.url);
            document.head.appendChild(link);
        } catch (e) { /* prefetch is an optimisation — never break the click path */ }
    }

    function slugFromEvent(e) {
        if (!e.target || !e.target.closest) { return ''; }
        var openEl = e.target.closest('[data-vance-tool-open]');
        if (openEl) { return openEl.getAttribute('data-vance-tool-open'); }
        var a = e.target.closest('a[href]');
        if (!a || a.hasAttribute('data-no-tool-modal')) { return ''; }
        if (a.origin && a.origin !== window.location.origin) { return ''; }
        return CFG.paths[(a.pathname || '').replace(/\/+$/, '').toLowerCase()] || '';
    }

    ['pointerenter', 'focusin', 'touchstart'].forEach(function (evt) {
        document.addEventListener(evt, function (e) {
            var slug = slugFromEvent(e);
            if (slug) { warmTool(slug); }
        }, { capture: true, passive: true });
    });

    // --- Delegated triggers ---
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented) { return; }
        if (!e.target || !e.target.closest) { return; }

        // 1) explicit opener attribute
        var openEl = e.target.closest('[data-vance-tool-open]');
        if (openEl) {
            if (openModal(openEl.getAttribute('data-vance-tool-open'), openEl)) { e.preventDefault(); }
            return;
        }

        // 2) global interceptor for plain links to a tool page
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
        var a = e.target.closest('a[href]');
        if (!a) { return; }
        if (a.hasAttribute('data-no-tool-modal')) { return; }
        if (a.target && a.target !== '' && a.target !== '_self') { return; } // respect _blank etc.
        if (a.origin && a.origin !== window.location.origin) { return; }      // same-origin only
        var path = (a.pathname || '').replace(/\/+$/, '').toLowerCase();
        var slug = CFG.paths[path];
        if (!slug) { return; }
        if (openModal(slug, a)) { e.preventDefault(); }
    }, false);

    // --- Close affordances ---
    modal.addEventListener('click', function (e) {
        if (e.target === modal) { closeModal(); return; }              // backdrop
        if (e.target.closest && e.target.closest('[data-vance-tool-close]')) { closeModal(); }
    });
    document.addEventListener('keydown', function (e) {
        if (!modal.classList.contains('is-open')) { return; }
        if (e.key === 'Escape') { closeModal(); return; }
        if (e.key === 'Tab') {
            var nodes = panel.querySelectorAll('a[href], button, iframe, [tabindex]:not([tabindex="-1"])');
            var f = Array.prototype.filter.call(nodes, function (el) { return el === iframe || el.offsetParent !== null; });
            if (!f.length) { return; }
            var first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    });
})();
</script>
