/* =====================================================================
 * JCC.LK - Theme Switcher (Light / Dark) & Google Translate Bridge
 * Languages: English (en), Sinhala (si), Tamil (ta)
 * ===================================================================== */
(function (window, document) {
    'use strict';

    const THEME_KEY = 'jcc_theme';
    const LANG_KEY = 'jcc_lang';

    function applyTheme(theme) {
        const next = theme === 'dark' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        document.documentElement.setAttribute('data-bs-theme', next);
        try { localStorage.setItem(THEME_KEY, next); } catch (e) {}

        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = next === 'dark' ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
            }
            btn.setAttribute('title', next === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode');
            btn.setAttribute('aria-label', next === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode');
        });
    }

    function getSavedTheme() {
        try {
            return localStorage.getItem(THEME_KEY) || 'light';
        } catch (e) {
            return 'light';
        }
    }

    function setCookie(name, value) {
        document.cookie = name + '=' + value + '; path=/; max-age=31536000; SameSite=Lax';
        const host = window.location.hostname;
        if (host && host !== 'localhost' && !/^\d+\.\d+\.\d+\.\d+$/.test(host)) {
            document.cookie = name + '=' + value + '; domain=.' + host + '; path=/; max-age=31536000; SameSite=Lax';
        }
    }

    function clearGoogTransCookie() {
        document.cookie = 'googtrans=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
        const host = window.location.hostname;
        if (host && host !== 'localhost' && !/^\d+\.\d+\.\d+\.\d+$/.test(host)) {
            document.cookie = 'googtrans=; domain=.' + host + '; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
        }
    }

    function detectCurrentLang() {
        const m = document.cookie.match(/(?:^|;\s*)googtrans=\/[^/]+\/([a-z]{2})/i);
        if (m && ['en', 'si', 'ta'].includes(m[1].toLowerCase())) {
            return m[1].toLowerCase();
        }
        try {
            const saved = localStorage.getItem(LANG_KEY);
            if (saved && ['en', 'si', 'ta'].includes(saved)) return saved;
        } catch (e) {}
        return 'en';
    }

    const LANG_LABELS = { en: 'EN', si: 'සිං', ta: 'தமிழ்' };

    function highlightLang(lang) {
        const label = LANG_LABELS[lang] || 'EN';
        document.querySelectorAll('[data-lang-current]').forEach(function (el) {
            el.textContent = label;
        });
        document.querySelectorAll('[data-lang]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.dataset.lang === lang);
        });
    }

    function setLanguage(lang) {
        const code = ['en', 'si', 'ta'].includes(lang) ? lang : 'en';
        try { localStorage.setItem(LANG_KEY, code); } catch (e) {}
        highlightLang(code);

        if (code === 'en') {
            clearGoogTransCookie();
            // Also reset active Google Translate dropdown if present
            const combo = document.querySelector('.goog-te-combo');
            if (combo && combo.value !== '') {
                combo.value = 'en';
                combo.dispatchEvent(new Event('change'));
            }
            window.location.reload();
            return;
        }

        setCookie('googtrans', '/en/' + code);
        const combo = document.querySelector('.goog-te-combo');
        if (combo) {
            combo.value = code;
            combo.dispatchEvent(new Event('change'));
        } else {
            // Reload once Google Translate initializes using the cookie
            window.location.reload();
        }
    }

    // Google Translate callback
    window.googleTranslateElementInit = function () {
        if (!window.google || !google.translate) return;
        new google.translate.TranslateElement({
            pageLanguage: 'en',
            includedLanguages: 'en,si,ta',
            layout: google.translate.TranslateElement.InlineLayout.SIMPLE,
            autoDisplay: false
        }, 'google_translate_element');

        const activeLang = detectCurrentLang();
        highlightLang(activeLang);
        if (activeLang !== 'en') {
            let tries = 0;
            const timer = setInterval(function () {
                tries++;
                const combo = document.querySelector('.goog-te-combo');
                if (combo) {
                    if (combo.value !== activeLang) {
                        combo.value = activeLang;
                        combo.dispatchEvent(new Event('change'));
                    }
                    clearInterval(timer);
                } else if (tries > 20) {
                    clearInterval(timer);
                }
            }, 250);
        }
    };

    document.addEventListener('click', function (e) {
        const tBtn = e.target.closest('[data-theme-toggle]');
        if (tBtn) {
            const cur = document.documentElement.getAttribute('data-theme') || 'light';
            applyTheme(cur === 'dark' ? 'light' : 'dark');
            return;
        }
        const lBtn = e.target.closest('[data-lang]');
        if (lBtn) {
            setLanguage(lBtn.dataset.lang);
        }
    });

    function init() {
        applyTheme(getSavedTheme());
        highlightLang(detectCurrentLang());
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.JCCTheme = { apply: applyTheme, setLanguage: setLanguage };
})(window, document);
