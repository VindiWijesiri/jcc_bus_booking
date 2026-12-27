/* JCC.LK Public Website Scripts */
(function () {
    'use strict';

    // Sync custom hamburger aria-expanded with Bootstrap collapse
    var navCollapse = document.getElementById('jccNavbar');
    var navToggle = document.querySelector('.jcc-nav-toggle');
    function closeSideNav() {
        if (!navCollapse) return;
        navCollapse.classList.remove('is-open');
        document.body.classList.remove('jcc-nav-open');
        if (navToggle) navToggle.setAttribute('aria-expanded', 'false');
    }
    if (navCollapse && navToggle) {
        navToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !navCollapse.classList.contains('is-open');
            navCollapse.classList.toggle('is-open', open);
            document.body.classList.toggle('jcc-nav-open', open);
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (!navCollapse.classList.contains('is-open')) return;
            if (navCollapse.contains(e.target) || navToggle.contains(e.target)) return;
            closeSideNav();
        });
        navCollapse.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closeSideNav);
        });
    }

    // Fixed header: measure height + transparent glass on scroll
    var siteHeader = document.getElementById('jccSiteHeader');
    var headerSpacer = document.querySelector('.jcc-header-spacer');
    function syncHeaderHeight() {
        if (!siteHeader) return;
        // Measure only the visible chrome (announce + navbar row), not open mobile menu
        var announce = siteHeader.querySelector('.jcc-announce');
        var nav = siteHeader.querySelector('.jcc-navbar');
        var h = 0;
        if (announce) h += announce.offsetHeight;
        if (nav) h += nav.offsetHeight;
        if (h < 56) h = siteHeader.offsetHeight || 72;
        document.documentElement.style.setProperty('--jcc-header-height', h + 'px');
        if (headerSpacer && !headerSpacer.classList.contains('d-none')) {
            headerSpacer.style.height = h + 'px';
        }
    }
    function onHeaderScroll() {
        if (!siteHeader) return;
        if (window.scrollY > 24) {
            siteHeader.classList.add('is-scrolled');
        } else {
            siteHeader.classList.remove('is-scrolled');
        }
    }
    if (siteHeader) {
        syncHeaderHeight();
        onHeaderScroll();
        window.addEventListener('scroll', onHeaderScroll, { passive: true });
        window.addEventListener('resize', syncHeaderHeight);
        window.addEventListener('load', syncHeaderHeight);
    }

    // Confirm helpers
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-confirm]');
        if (btn && !window.confirm(btn.dataset.confirm)) {
            e.preventDefault();
        }
    });

    // Auto-dismiss alerts cleanly after 6s
    setTimeout(function () {
        document.querySelectorAll('.alert-dismissible.auto-dismiss').forEach(function (el) {
            if (window.bootstrap && bootstrap.Alert) {
                bootstrap.Alert.getOrCreateInstance(el).close();
            }
        });
    }, 6000);

    // Home hero video playlist (Single <video> element for 100% iOS Safari autoplay reliability)
    var heroSection = document.querySelector('.jcc-hero-video');
    var heroVideo = document.getElementById('jccHeroVideo');
    var heroDots = Array.prototype.slice.call(document.querySelectorAll('[data-banner-dot]'));
    if (heroSection && heroVideo) {
        var playlist = [];
        try {
            playlist = JSON.parse(heroSection.getAttribute('data-banners') || '[]') || [];
        } catch (e) {
            playlist = [];
        }
        var rotateMs = parseInt(heroSection.getAttribute('data-banner-rotate') || '0', 10) || 12000;
        var current = 0;
        var rotateTimer = null;
        var isSwapping = false;

        function forceMuteProps(v) {
            v.muted = true;
            v.defaultMuted = true;
            v.volume = 0;
            v.playsInline = true;
            v.setAttribute('muted', '');
            v.setAttribute('playsinline', '');
            v.setAttribute('webkit-playsinline', '');
            v.setAttribute('autoplay', '');
        }

        function safePlay(v) {
            forceMuteProps(v);
            var p = v.play();
            if (p && typeof p.catch === 'function') {
                p.catch(function () {});
            }
        }

        function clearRotate() {
            if (rotateTimer) {
                window.clearTimeout(rotateTimer);
                rotateTimer = null;
            }
        }

        function scheduleNext() {
            clearRotate();
            if (playlist.length > 1 && rotateMs > 0) {
                rotateTimer = window.setTimeout(function () {
                    switchBanner((current + 1) % playlist.length);
                }, rotateMs);
            }
        }

        function updateDots() {
            heroDots.forEach(function (dot, i) {
                dot.classList.toggle('is-active', i === current);
            });
        }

        function switchBanner(nextIdx) {
            if (playlist.length < 2 || isSwapping) return;
            var target = (nextIdx + playlist.length) % playlist.length;
            if (target === current && !heroVideo.ended) {
                safePlay(heroVideo);
                scheduleNext();
                return;
            }
            isSwapping = true;
            clearRotate();
            current = target;
            updateDots();

            // Smooth cross-fade while reusing the SAME iOS-authorized video decoder
            heroVideo.classList.add('is-fading');
            window.setTimeout(function () {
                heroVideo.src = playlist[current];
                forceMuteProps(heroVideo);
                try { heroVideo.load(); } catch (e) {}
                safePlay(heroVideo);
                window.setTimeout(function () {
                    heroVideo.classList.remove('is-fading');
                    isSwapping = false;
                }, 120);
                scheduleNext();
            }, 380);
        }

        // Start & keep playing cleanly on iOS (never killed by Reduce Motion)
        forceMuteProps(heroVideo);
        if (heroVideo.paused) safePlay(heroVideo);

        heroVideo.addEventListener('canplay', function () {
            if (heroVideo.paused && !document.hidden) safePlay(heroVideo);
        });
        heroVideo.addEventListener('loadeddata', function () {
            if (heroVideo.paused && !document.hidden) safePlay(heroVideo);
        });

        if (playlist.length > 1) {
            heroVideo.removeAttribute('loop');
            heroVideo.addEventListener('ended', function () {
                switchBanner((current + 1) % playlist.length);
            });
            heroVideo.addEventListener('error', function () {
                isSwapping = false;
                switchBanner((current + 1) % playlist.length);
            });
            heroDots.forEach(function (dot) {
                dot.addEventListener('click', function () {
                    var idx = parseInt(dot.getAttribute('data-banner-dot') || '0', 10);
                    switchBanner(idx);
                });
            });
            scheduleNext();
        }

        // Unlock playback on first touch/scroll (covers iOS Low Power Mode & strict Safari policies)
        function unlockOnGesture() {
            if (heroVideo.paused) safePlay(heroVideo);
            ['touchstart', 'touchend', 'pointerdown', 'click', 'scroll'].forEach(function (ev) {
                window.removeEventListener(ev, unlockOnGesture);
            });
        }
        ['touchstart', 'touchend', 'pointerdown', 'click', 'scroll'].forEach(function (ev) {
            window.addEventListener(ev, unlockOnGesture, { passive: true, once: true });
        });

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                clearRotate();
            } else {
                safePlay(heroVideo);
                scheduleNext();
            }
        });
    }

    var swap = document.querySelector('[data-division-swap]');
    if (swap) {
        var tabs = Array.prototype.slice.call(swap.querySelectorAll('[data-swap-tab]'));
        var panels = Array.prototype.slice.call(swap.querySelectorAll('.jcc-folio-card'));
        var countEl = swap.querySelector('[data-swap-count]');
        var swapIndex = 0;
        var swapTimer = null;
        var reducedSwap = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function showDivision(index) {
            swapIndex = (index + panels.length) % panels.length;
            panels.forEach(function (panel, i) {
                panel.classList.toggle('is-on', i === swapIndex);
            });
            tabs.forEach(function (tab, i) {
                tab.setAttribute('aria-selected', i === swapIndex ? 'true' : 'false');
            });
            if (countEl) {
                var label = String(swapIndex + 1).padStart(2, '0');
                countEl.textContent = label + ' / ' + String(panels.length).padStart(2, '0');
            }
        }

        function queueSwap() {
            if (reducedSwap || panels.length < 2) return;
            if (swapTimer) window.clearInterval(swapTimer);
            swapTimer = window.setInterval(function () {
                showDivision(swapIndex + 1);
            }, 5000);
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                showDivision(parseInt(tab.getAttribute('data-swap-tab'), 10) || 0);
                queueSwap();
            });
        });
        var prevBtn = swap.querySelector('[data-swap-prev]');
        var nextBtn = swap.querySelector('[data-swap-next]');
        if (prevBtn) prevBtn.addEventListener('click', function () { showDivision(swapIndex - 1); queueSwap(); });
        if (nextBtn) nextBtn.addEventListener('click', function () { showDivision(swapIndex + 1); queueSwap(); });
        swap.addEventListener('mouseenter', function () {
            if (swapTimer) { window.clearInterval(swapTimer); swapTimer = null; }
        });
        swap.addEventListener('mouseleave', queueSwap);
        showDivision(0);
        queueSwap();
    }

    function closeStopMenus(except) {
        document.querySelectorAll('[data-stop-dd]').forEach(function (dd) {
            if (dd === except) return;
            var menu = dd.querySelector('.jcc-stop-menu');
            if (menu) menu.hidden = true;
        });
    }
    document.querySelectorAll('[data-stop-dd]').forEach(function (dd) {
        var input = dd.querySelector('input');
        var menu = dd.querySelector('.jcc-stop-menu');
        if (!input || !menu) return;
        var items = Array.prototype.slice.call(menu.querySelectorAll('button'));
        function openMenu() {
            closeStopMenus(dd);
            var q = input.value.trim().toLowerCase();
            items.forEach(function (btn) {
                var text = (btn.getAttribute('data-value') + ' ' + btn.textContent).toLowerCase();
                btn.hidden = q !== '' && text.indexOf(q) === -1;
            });
            menu.hidden = false;
            menu.scrollTop = 0;
        }
        input.addEventListener('focus', openMenu);
        input.addEventListener('click', openMenu);
        input.addEventListener('input', openMenu);
        dd.addEventListener('click', function (event) { event.stopPropagation(); });
        items.forEach(function (btn) {
            btn.addEventListener('mousedown', function (e) {
                e.preventDefault();
                input.value = btn.getAttribute('data-value') || '';
                menu.hidden = true;
            });
        });
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-stop-dd]')) closeStopMenus(null);
    });

    var toTop = document.querySelector('[data-to-top]');
    if (toTop) {
        var syncTop = function () {
            toTop.classList.toggle('is-on', window.scrollY > 360);
        };
        window.addEventListener('scroll', syncTop, { passive: true });
        syncTop();
        toTop.addEventListener('click', function () {
            var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
        });
    }

    var reviewOverlay = document.querySelector('[data-review-overlay]');
    if (reviewOverlay) {
        function openReview() {
            reviewOverlay.hidden = false;
            document.body.classList.add('jcc-review-open');
            var first = reviewOverlay.querySelector('input[name="author_name"]');
            if (first) first.focus();
        }
        function closeReview() {
            reviewOverlay.hidden = true;
            document.body.classList.remove('jcc-review-open');
            if (window.location.hash === '#write-review') {
                history.replaceState(null, '', window.location.pathname + window.location.search);
            }
        }
        document.querySelectorAll('[data-review-open]').forEach(function (btn) {
            btn.addEventListener('click', openReview);
        });
        reviewOverlay.querySelectorAll('[data-review-close]').forEach(function (btn) {
            btn.addEventListener('click', closeReview);
        });
        reviewOverlay.addEventListener('click', function (event) {
            if (event.target === reviewOverlay) closeReview();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !reviewOverlay.hidden) closeReview();
        });
        if (window.location.hash === '#write-review') openReview();
    }

    var reviewSwap = document.querySelector('[data-review-swap]');
    if (reviewSwap) {
        var reviewCards = Array.prototype.slice.call(reviewSwap.querySelectorAll('.jcc-review-card'));
        var reviewCount = reviewSwap.querySelector('[data-review-count]');
        var reviewIndex = 0;
        var reviewTimer = null;
        function showReview(index) {
            if (!reviewCards.length) return;
            reviewIndex = (index + reviewCards.length) % reviewCards.length;
            reviewCards.forEach(function (card, i) {
                card.classList.toggle('is-on', i === reviewIndex);
            });
            if (reviewCount) {
                reviewCount.textContent = String(reviewIndex + 1).padStart(2, '0') + ' / ' + String(reviewCards.length).padStart(2, '0');
            }
        }
        function queueReviews() {
            if (reviewCards.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            if (reviewTimer) window.clearInterval(reviewTimer);
            reviewTimer = window.setInterval(function () { showReview(reviewIndex + 1); }, 5000);
        }
        var reviewPrev = reviewSwap.querySelector('[data-review-prev]');
        var reviewNext = reviewSwap.querySelector('[data-review-next]');
        if (reviewPrev) reviewPrev.addEventListener('click', function () { showReview(reviewIndex - 1); queueReviews(); });
        if (reviewNext) reviewNext.addEventListener('click', function () { showReview(reviewIndex + 1); queueReviews(); });
        showReview(0);
        queueReviews();
    }

    function startReveals() {
        var revealNodes = document.querySelectorAll('.jcc-reveal');
        if (revealNodes.length && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            var revealObs = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) return;
                    entry.target.classList.add('is-in');
                    revealObs.unobserve(entry.target);
                });
            }, { threshold: 0.16, rootMargin: '0px 0px -8% 0px' });
            revealNodes.forEach(function (node) { revealObs.observe(node); });
        } else {
            revealNodes.forEach(function (node) { node.classList.add('is-in'); });
        }
    }

    var loader = document.getElementById('jccLoader');
    if (loader) {
        var finishLoader = function () {
            loader.classList.add('is-done');
            document.body.classList.remove('jcc-loading');
            window.setTimeout(startReveals, 120);
        };
        if (document.readyState === 'complete') {
            window.setTimeout(finishLoader, 1500);
        } else {
            window.addEventListener('load', function () {
                window.setTimeout(finishLoader, 1500);
            });
        }
    } else {
        startReveals();
    }
})();
