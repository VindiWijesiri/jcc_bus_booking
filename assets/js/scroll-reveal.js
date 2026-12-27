/* =====================================================================
 * JCC.LK - Smooth Scroll-Reveal Animations (IntersectionObserver)
 * Automatically animates sections & cards as they scroll into view.
 * ===================================================================== */
(function () {
    'use strict';

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const selectors = [
        '.jcc-welcome-frame',
        '.jcc-pillar',
        '.jcc-value-card',
        '.jcc-about-div-pill',
        '.jcc-div-card-v2',
        '.jcc-cap-card',
        '.jcc-dossier',
        '.jcc-qc-item',
        '.jcc-contact-card',
        '.faq-section',
        '.jcc-card',
        '.jcc-fleet-card-v2',
        '.jcc-why-grid article',
        '.jcc-exp-panel',
        '.jcc-exp-result-card',
        '.jcc-exp-schedule-card',
        '.jcc-exp-fleet-card',
        '.jcc-exp-step'
    ];

    const items = Array.from(document.querySelectorAll(selectors.join(',')));
    if (!items.length || !('IntersectionObserver' in window)) return;

    // Assign initial hidden state & gentle stagger within siblings
    items.forEach(function (el) {
        if (el.classList.contains('jcc-reveal-ready')) return;
        el.classList.add('jcc-reveal-ready');
        const parent = el.parentElement;
        const idx = parent ? Array.from(parent.children).indexOf(el) : 0;
        if (idx > 0 && idx <= 8) {
            el.style.transitionDelay = (idx * 55) + 'ms';
        }
    });

    const io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-in-view');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -30px 0px' });

    items.forEach(function (el) { io.observe(el); });

    // Safety fallback so nothing ever stays hidden
    setTimeout(function () {
        items.forEach(function (el) { el.classList.add('is-in-view'); });
    }, 2400);
})();
