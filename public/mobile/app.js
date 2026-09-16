/**
 * Mobile web app behaviour — the browser stand-ins for the Flutter widgets:
 * CarouselSlider, showModalBottomSheet, the paginated ListView and Share.
 */
(function () {
    'use strict';

    /* ------------------------------------------------------------ carousel
       CustomSlider: infinite loop, 5s autoplay, 800ms ease, tappable dots.
       The first slide is cloned onto the end so the loop always slides
       forward — even a single banner keeps auto-scrolling. */
    function initCarousel(root) {
        var track = root.querySelector('.carousel-track');
        var dots = Array.prototype.slice.call(root.querySelectorAll('.carousel-dot'));
        var count = track.children.length;
        if (!count) return;

        track.appendChild(track.children[0].cloneNode(true));

        var index = 0;
        var timer = null;

        function render(anim) {
            track.classList.toggle('no-anim', anim === false);
            track.style.transform = 'translateX(' + -index * 100 + '%)';
            dots.forEach(function (dot, i) {
                dot.classList.toggle('is-active', i === index % count);
            });
        }

        function go(next) {
            index = next > count || next < 0 ? (next + count) % count : next;
            render(true);

            // Landed on the clone: snap back to the real first slide once
            // the 800ms slide has finished, so the next tick moves forward.
            if (index === count) {
                setTimeout(function () {
                    if (index !== count) return;
                    index = 0;
                    render(false);
                }, 850);
            }
        }

        function start() {
            stop();
            timer = setInterval(function () {
                go(index + 1);
            }, 5000);
        }

        function stop() {
            if (timer) clearInterval(timer);
            timer = null;
        }

        dots.forEach(function (dot, i) {
            dot.addEventListener('click', function () {
                go(i);
                start();
            });
        });

        // Horizontal swipe, same direction as the native slider.
        var startX = null;
        var startY = null;

        function swallow(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        root.addEventListener(
            'touchstart',
            function (e) {
                startX = e.touches[0].clientX;
                startY = e.touches[0].clientY;
                stop();
            },
            { passive: true },
        );

        root.addEventListener(
            'touchend',
            function (e) {
                if (startX === null) return;
                var dx = e.changedTouches[0].clientX - startX;
                var dy = e.changedTouches[0].clientY - startY;
                if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
                    go(dx < 0 ? index + 1 : index - 1);
                    // Slides can be links (breaking news); swallow the click
                    // the browser fires after the swipe so it doesn't navigate.
                    root.addEventListener('click', swallow, { capture: true, once: true });
                }
                startX = null;
                start();
            },
            { passive: true },
        );

        // Pause while the page is in the background so slides don't pile up.
        document.addEventListener('visibilitychange', function () {
            document.hidden ? stop() : start();
        });

        render(false);
        start();
    }

    /* -------------------------------------------------------- bottom sheet
       Drives both the menu sheet and the palika contact sheet.             */
    function initSheet(sheetId, scrimId, openerId) {
        var sheet = document.getElementById(sheetId);
        var scrim = document.getElementById(scrimId);
        var opener = document.getElementById(openerId);
        if (!sheet || !scrim || !opener) return;

        function open() {
            sheet.classList.add('is-open');
            scrim.classList.add('is-open');
        }

        function close() {
            sheet.classList.remove('is-open');
            scrim.classList.remove('is-open');
        }

        opener.addEventListener('click', open);
        scrim.addEventListener('click', close);

        // Drag the sheet down to dismiss it, like enableDrag: true. Only the
        // handle drags, so a scrollable sheet body still scrolls.
        var dragStart = null;
        var handle = sheet.querySelector('.sheet-handle') || sheet;

        handle.addEventListener(
            'touchstart',
            function (e) {
                dragStart = e.touches[0].clientY;
            },
            { passive: true },
        );

        handle.addEventListener(
            'touchmove',
            function (e) {
                if (dragStart === null) return;
                var dy = e.touches[0].clientY - dragStart;
                if (dy > 0) sheet.style.transform = 'translate(-50%, ' + dy + 'px)';
            },
            { passive: true },
        );

        handle.addEventListener(
            'touchend',
            function (e) {
                if (dragStart === null) return;
                var dy = e.changedTouches[0].clientY - dragStart;
                sheet.style.transform = '';
                if (dy > 90) close();
                dragStart = null;
            },
            { passive: true },
        );

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') close();
        });
    }

    /* ------------------------------------------------------ infinite scroll
       Mirrors _onScroll in news_screen.dart: fetch the next page at the end. */
    function initInfiniteList() {
        var list = document.getElementById('infinite-list');
        if (!list) return;

        var sentinel = document.getElementById('infinite-sentinel');
        var page = parseInt(list.dataset.page, 10) || 1;
        var hasMore = list.dataset.hasMore === 'true';
        var loading = false;

        if (!hasMore) {
            if (sentinel) sentinel.remove();
            return;
        }

        function load() {
            if (loading || !hasMore) return;
            loading = true;
            page += 1;

            var url = list.dataset.url + (list.dataset.url.indexOf('?') === -1 ? '?' : '&') + 'page=' + page;

            fetch(url, { headers: { Accept: 'application/json' } })
                .then(function (r) {
                    return r.json();
                })
                .then(function (data) {
                    list.insertAdjacentHTML('beforeend', data.html);
                    initImageFallbacks(); // the new rows carry pictures too
                    hasMore = data.hasMore;
                    loading = false;
                    if (!hasMore && sentinel) sentinel.remove();
                })
                .catch(function () {
                    // Say so when the network is gone; the next scroll retries.
                    page -= 1;
                    loading = false;
                    if (sentinel && !navigator.onLine) {
                        sentinel.innerHTML = '<p class="state-hint" style="padding:12px 0">इन्टरनेट जडान छैन — No internet connection</p>';
                    }
                });
        }

        if ('IntersectionObserver' in window && sentinel) {
            new IntersectionObserver(
                function (entries) {
                    if (entries[0].isIntersecting) load();
                },
                { rootMargin: '200px' },
            ).observe(sentinel);
        } else {
            var scroller = document.querySelector('.scroll-area') || window;
            scroller.addEventListener('scroll', function () {
                var el = scroller === window ? document.documentElement : scroller;
                if (el.scrollTop + el.clientHeight >= el.scrollHeight - 200) load();
            });
        }
    }

    /* --------------------------------------------------------------- share */
    function initShare() {
        var btn = document.getElementById('share-app');
        if (!btn) return;

        btn.addEventListener('click', function () {
            var url = btn.dataset.url;
            var text = 'Check out this app: ' + url;

            if (navigator.share) {
                navigator.share({ title: 'Try this app!', text: text, url: url }).catch(function () {});
                return;
            }

            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(function () {
                    toast('Link copied');
                });
                return;
            }

            window.open(url, '_blank');
        });
    }

    /* --------------------------------------------------------------- toast */
    function toast(message) {
        var el = document.createElement('div');
        el.textContent = message;
        el.style.cssText =
            'position:fixed;left:50%;bottom:88px;transform:translateX(-50%);background:#323232;' +
            'color:#fff;padding:10px 16px;border-radius:4px;z-index:200;font-size:14px;';
        document.body.appendChild(el);
        setTimeout(function () {
            el.remove();
        }, 2200);
    }

    /* ------------------------------------------------------- image fallback
       Stands in for CachedNetworkImage's errorWidget.                       */
    function initImageFallbacks() {
        var sel = 'img[data-fallback], img[data-fallback-icon], img[data-fallback-hide]';

        document.querySelectorAll(sel).forEach(function (img) {
            if (img.dataset.fallbackBound) return;
            img.dataset.fallbackBound = '1';

            img.addEventListener('error', function handle() {
                img.removeEventListener('error', handle);

                // A picture that will not load leaves the same mark the screen
                // shows when none was uploaded — the glyph, or nothing at all.
                if ('fallbackHide' in img.dataset) {
                    img.remove();
                    return;
                }

                var icon = img.dataset.fallbackIcon;
                if (icon) {
                    var glyph = document.createElement('span');
                    glyph.className = 'material-symbols-rounded';
                    glyph.textContent = icon;

                    var wrapClass = img.dataset.fallbackWrap;
                    if (wrapClass) {
                        var wrap = document.createElement('span');
                        wrap.className = wrapClass;
                        wrap.appendChild(glyph);
                        img.replaceWith(wrap);
                    } else {
                        img.replaceWith(glyph);
                    }
                    return;
                }

                if (img.dataset.fallback) {
                    img.src = img.dataset.fallback;
                }
            });
        });
    }

    /* ------------------------------------------------- responsive iframes */
    function initEmbeds() {
        document.querySelectorAll('.rich iframe').forEach(function (frame) {
            if (frame.parentElement.classList.contains('video-embed')) return;
            var wrap = document.createElement('div');
            wrap.className = 'video-embed';
            frame.parentNode.insertBefore(wrap, frame);
            wrap.appendChild(frame);
        });

        // Wide tables scroll on their own rather than stretching the page.
        // One with four columns or more is marked so its cells keep a
        // readable width and the scroller, not the wrapping, absorbs it.
        document.querySelectorAll('.rich table').forEach(function (table) {
            if (table.parentElement.classList.contains('table-scroll')) return;
            var wrap = document.createElement('div');
            wrap.className = 'table-scroll';

            var cols = table.querySelectorAll('colgroup col').length;
            if (!cols) {
                table.querySelectorAll('tr').forEach(function (row) {
                    cols = Math.max(cols, row.children.length);
                });
            }
            if (cols >= 4) wrap.classList.add('is-wide');

            table.parentNode.insertBefore(wrap, table);
            wrap.appendChild(table);
        });
    }


    /* ------------------------------------------------------- image viewer
       The page is locked at 1x (user-scalable=no), so pictures could never
       be zoomed. Tapping one opens it full screen with pinch-to-zoom, drag
       to pan and double-tap to toggle — like a native photo viewer. */
    function initImageViewer() {
        var sel = '.rich img, .appbar-cover img';
        var box = null;
        var pic = null;

        var scale = 1;
        var tx = 0;
        var ty = 0;
        var MIN = 1;
        var MAX = 5;

        // Active pointers, for one-finger pan and two-finger pinch.
        var pointers = {};
        var pinchStart = null; // { dist, scale, cx, cy }
        var dragStart = null; // { x, y, tx, ty }
        var moved = false;
        var lastTap = 0;

        function build() {
            box = document.createElement('div');
            box.className = 'lightbox';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.innerHTML =
                '<button type="button" class="lightbox-close" aria-label="Close">' +
                '<span class="material-symbols-rounded">close</span></button>' +
                '<img alt="">';
            document.body.appendChild(box);
            pic = box.querySelector('img');

            box.querySelector('.lightbox-close').addEventListener('click', close);
            box.addEventListener('pointerdown', onDown);
            box.addEventListener('pointermove', onMove);
            box.addEventListener('pointerup', onUp);
            box.addEventListener('pointercancel', onUp);
            box.addEventListener('wheel', onWheel, { passive: false });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && box.classList.contains('is-open')) close();
            });
        }

        function open(src) {
            if (!box) build();
            scale = 1;
            tx = 0;
            ty = 0;
            pic.style.transform = '';
            pic.src = src;
            box.classList.add('is-open');
            document.body.classList.add('lightbox-open');
        }

        function close() {
            box.classList.remove('is-open');
            document.body.classList.remove('lightbox-open');
            pic.src = '';
            pointers = {};
            pinchStart = null;
            dragStart = null;
        }

        // Where the picture sits at 1x with no shift: flex-centred in the box.
        function origin() {
            // Layout size, untouched by the transform.
            var w = pic.offsetWidth;
            var h = pic.offsetHeight;
            return {
                w: w,
                h: h,
                x: (box.clientWidth - w) / 2,
                y: (box.clientHeight - h) / 2,
            };
        }

        // The transform scales about the picture's top-left corner and then
        // shifts it. Keep the picture over the screen: a zoomed picture may
        // not be dragged out of view, a small one stays centred.
        function render() {
            var o = origin();
            var bw = box.clientWidth;
            var bh = box.clientHeight;
            var sw = o.w * scale;
            var sh = o.h * scale;

            tx = sw <= bw ? (bw - sw) / 2 - o.x : Math.min(-o.x, Math.max(bw - o.x - sw, tx));
            ty = sh <= bh ? (bh - sh) / 2 - o.y : Math.min(-o.y, Math.max(bh - o.y - sh, ty));

            pic.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + scale + ')';
        }

        // Zoom so the point (cx, cy) on screen stays under the finger.
        function zoomAt(next, cx, cy) {
            next = Math.min(MAX, Math.max(MIN, next));
            var o = origin();
            var k = next / scale;
            // Picture-space point under the finger, before and after.
            tx = cx - o.x - (cx - o.x - tx) * k;
            ty = cy - o.y - (cy - o.y - ty) * k;
            scale = next;
            render();
        }

        function count() {
            return Object.keys(pointers).length;
        }

        function pair() {
            return Object.keys(pointers).map(function (k) {
                return pointers[k];
            });
        }

        function dist(p) {
            return Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y) || 1;
        }

        function onDown(e) {
            if (e.target.closest('.lightbox-close')) return;
            pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
            moved = false;
            // Keep the moves coming even when a finger slides off the box.
            try {
                box.setPointerCapture(e.pointerId);
            } catch (err) {
                /* not a live pointer; nothing to capture */
            }

            if (count() === 2) {
                var p = pair();
                pinchStart = {
                    dist: dist(p),
                    scale: scale,
                    cx: (p[0].x + p[1].x) / 2,
                    cy: (p[0].y + p[1].y) / 2,
                };
                dragStart = null;
            } else if (count() === 1) {
                dragStart = { x: e.clientX, y: e.clientY, tx: tx, ty: ty };
            }
        }

        function onMove(e) {
            if (!pointers[e.pointerId]) return;
            pointers[e.pointerId] = { x: e.clientX, y: e.clientY };

            if (count() === 2 && pinchStart) {
                var p = pair();
                var cx = (p[0].x + p[1].x) / 2;
                var cy = (p[0].y + p[1].y) / 2;
                // The midpoint moving pans the picture as well.
                tx += cx - pinchStart.cx;
                ty += cy - pinchStart.cy;
                pinchStart.cx = cx;
                pinchStart.cy = cy;
                zoomAt((pinchStart.scale * dist(p)) / pinchStart.dist, cx, cy);
                moved = true;
            } else if (count() === 1 && dragStart) {
                var dx = e.clientX - dragStart.x;
                var dy = e.clientY - dragStart.y;
                if (Math.abs(dx) > 4 || Math.abs(dy) > 4) moved = true;
                if (scale > 1) {
                    tx = dragStart.tx + dx;
                    ty = dragStart.ty + dy;
                    render();
                }
            }
        }

        function onUp(e) {
            delete pointers[e.pointerId];

            if (count() === 1) {
                // One finger lifted from a pinch: carry on as a pan.
                var left = pair()[0];
                dragStart = { x: left.x, y: left.y, tx: tx, ty: ty };
                pinchStart = null;
                return;
            }
            if (count() > 0) return;

            pinchStart = null;
            dragStart = null;
            if (moved) return;
            if (e.target.closest('.lightbox-close')) return;

            var now = Date.now();
            if (now - lastTap < 300) {
                // Double tap: 2.5x about the finger, or back to fit.
                lastTap = 0;
                zoomAt(scale > 1 ? 1 : 2.5, e.clientX, e.clientY);
                return;
            }
            lastTap = now;

            // A single tap at 1x closes, once we know no second tap follows.
            if (scale === 1) {
                setTimeout(function () {
                    if (lastTap === now && box.classList.contains('is-open')) close();
                }, 300);
            }
        }

        function onWheel(e) {
            e.preventDefault();
            zoomAt(scale * (e.deltaY < 0 ? 1.2 : 1 / 1.2), e.clientX, e.clientY);
        }

        document.addEventListener('click', function (e) {
            var img = e.target.closest(sel);
            if (!img) return;
            // A picture that is itself a link keeps its link.
            if (img.closest('a')) return;
            var src = img.currentSrc || img.src;
            if (!src) return;
            e.preventDefault();
            open(src);
        });
    }

    /* ------------------------------------------------- system bar fallback
       Some app WebViews draw the page under the phone's status bar and
       navigation buttons but report both safe-area insets as 0, so the CSS
       has nothing to pad for and the tabs end up under back/home/recents.
       Chrome on the same phone keeps the page clear of the bars itself.
       Spot the case — insets 0 yet the page as tall as the whole screen —
       and pad for Android's usual bars instead. */
    function initSystemBarFallback() {
        if (!window.matchMedia('(pointer: coarse)').matches) return;

        var probe = document.createElement('div');
        probe.style.cssText = 'position:fixed;visibility:hidden;height:env(safe-area-inset-bottom, 0px);width:env(safe-area-inset-top, 0px)';
        document.body.appendChild(probe);

        function apply() {
            var cs = getComputedStyle(probe);
            var reported = parseFloat(cs.height) > 0 || parseFloat(cs.width) > 0;
            var fullScreen = screen.height - window.innerHeight < 20
                && window.innerHeight > window.innerWidth;
            var root = document.documentElement.style;
            if (!reported && fullScreen) {
                root.setProperty('--inset-t', '28px');
                root.setProperty('--inset-b', '48px');
            } else {
                root.removeProperty('--inset-t');
                root.removeProperty('--inset-b');
            }
        }

        apply();
        window.addEventListener('resize', apply);
    }

    /* ------------------------------------------------------ viewport probe
       Open any page with ?debug=viewport to read, on the phone itself, the
       numbers that size the bottom bar: the viewport, the safe-area inset
       the phone reports, and whether the page runs in a browser, a home
       screen shortcut or an app's WebView. For chasing layout gaps that only
       show on one device. */
    function initViewportProbe() {
        if (!/[?&]debug=viewport(&|$)/.test(location.search)) return;

        var probe = document.createElement('div');
        probe.style.cssText = 'position:fixed;visibility:hidden;height:env(safe-area-inset-bottom, 0px);width:env(safe-area-inset-top, 0px)';
        document.body.appendChild(probe);

        var nav = document.querySelector('.bottom-nav');
        var box = document.createElement('pre');
        box.style.cssText = 'position:fixed;left:8px;top:8px;z-index:9999;margin:0;padding:8px 10px;' +
            'background:rgba(0,0,0,.85);color:#fff;font:12px/1.5 monospace;border-radius:6px;white-space:pre-wrap';
        box.textContent = [
            'inner      ' + window.innerWidth + ' x ' + window.innerHeight,
            'screen     ' + screen.width + ' x ' + screen.height,
            'dpr        ' + window.devicePixelRatio,
            'inset-t    ' + getComputedStyle(probe).width,
            'inset-b    ' + getComputedStyle(probe).height,
            'fallback   ' + (document.documentElement.style.getPropertyValue('--inset-b') ? 'on' : 'off'),
            'nav height ' + (nav ? nav.getBoundingClientRect().height + 'px' : 'n/a'),
            'standalone ' + window.matchMedia('(display-mode: standalone)').matches,
            'webview    ' + /; wv\)/.test(navigator.userAgent),
            'ua         ' + navigator.userAgent,
        ].join('\n');
        document.body.appendChild(box);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.carousel').forEach(initCarousel);
        initSheet('contact-sheet', 'contact-scrim', 'contact-open');
        initInfiniteList();
        initShare();
        initImageFallbacks();
        initEmbeds();
        initImageViewer();
        initSystemBarFallback();
        initViewportProbe();
    });
})();
