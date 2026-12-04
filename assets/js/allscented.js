/* Allscented theme JS — adapted from v20 preview for WordPress multi-page */
(function(){
    'use strict';

    /* ── Mobile menu ── */
    var menu = document.getElementById('mobile-menu');
    var toggle = document.getElementById('mobile-menu-toggle');
    var icon = document.getElementById('menu-icon');
    if (toggle && menu) {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            var isOpen = !menu.classList.contains('hidden');
            menu.classList.toggle('hidden');
            document.body.style.overflow = isOpen ? '' : 'hidden';
            if (icon) icon.textContent = isOpen ? 'menu' : 'close';
        });
    }
    document.querySelectorAll('.mobile-nav-link').forEach(function(link) {
        link.addEventListener('click', function() {
            menu.classList.add('hidden');
            document.body.style.overflow = '';
            if (icon) icon.textContent = 'menu';
        });
    });
    window.addEventListener('scroll', function() {
        if (menu && !menu.classList.contains('hidden')) {
            menu.classList.add('hidden');
            document.body.style.overflow = '';
            if (icon) icon.textContent = 'menu';
        }
    });

    /* ── Aura mist ── */
    var aura = document.getElementById('aura-mist');
    if (aura && window.matchMedia('(pointer:fine)').matches) {
        var rafId = null;
        document.addEventListener('mousemove', function(e) {
            if (rafId) return;
            rafId = requestAnimationFrame(function() {
                var lastX = (e.clientX / window.innerWidth) * 100;
                var lastY = (e.clientY / window.innerHeight) * 100;
                aura.style.background = 'radial-gradient(circle at ' + lastX + '% ' + lastY + '%, #d7c6fe 0%, transparent 40%), radial-gradient(circle at 80% 20%, #d3e5f1 0%, transparent 40%), radial-gradient(circle at 10% 80%, #f1f9ff 0%, transparent 40%)';
                rafId = null;
            });
        });
    }

    /* ── Filters + pagination (atelier: 6 per page, auto-pagination; archive: no pagination UI) ── */
    function setupFilteredPagination(itemSelector, pagId, perPage) {
        var btns = document.querySelectorAll('.filter-btn');
        var items = document.querySelectorAll(itemSelector);
        if (!btns.length || !items.length) return;
        var pag = pagId ? document.getElementById(pagId) : null;
        var nums = pagId ? document.getElementById(pagId + '-pages') : null;
        var prev = pag ? pag.querySelector('[data-dir="-1"]') : null;
        var next = pag ? pag.querySelector('[data-dir="1"]') : null;
        var currentFilter = 'all';
        var currentPage = 1;
        function visible() {
            var arr = [];
            items.forEach(function(item) {
                var cat = item.getAttribute('data-category');
                if (currentFilter === 'all' || cat === currentFilter) arr.push(item);
            });
            return arr;
        }
        function render() {
            var v = visible();
            var pages = Math.max(1, Math.ceil(v.length / perPage));
            if (currentPage > pages) currentPage = pages;
            items.forEach(function(item) { item.style.display = 'none'; });
            var start = (currentPage - 1) * perPage;
            var end = Math.min(start + perPage, v.length);
            for (var i = start; i < end; i++) v[i].style.display = '';
            if (!pag || !nums) return;
            if (pages < 2) { pag.style.display = 'none'; return; }
            pag.style.display = 'flex';
            nums.innerHTML = '';
            for (var p = 1; p <= pages; p++) {
                (function(pg) {
                    var b = document.createElement('button');
                    b.textContent = pg;
                    b.setAttribute('data-page', pg);
                    var active = pg === currentPage;
                    b.style.cssText = 'padding:6px 13px;border-radius:999px;border:1px solid ' + (active ? 'var(--secondary)' : 'var(--outline-variant)') + ';color:' + (active ? 'var(--secondary)' : 'var(--on-surface-variant)') + ';background:' + (active ? 'color-mix(in srgb,var(--secondary)12%,transparent)' : 'transparent') + ';font-size:12px;cursor:pointer;transition:all .25s';
                    b.addEventListener('click', function() { currentPage = pg; render(); });
                    nums.appendChild(b);
                })(p);
            }
            if (prev) prev.style.color = currentPage === 1 ? 'var(--outline-variant)' : 'var(--on-surface-variant)';
            if (next) next.style.color = currentPage === pages ? 'var(--outline-variant)' : 'var(--on-surface-variant)';
        }
        btns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                btns.forEach(function(b) {
                    b.style.color = 'var(--on-surface-variant)';
                    b.style.borderColor = 'var(--outline-variant)';
                    b.style.background = 'transparent';
                });
                btn.style.color = 'var(--secondary)';
                btn.style.borderColor = 'var(--secondary)';
                btn.style.background = 'color-mix(in srgb,var(--secondary)12%,transparent)';
                currentFilter = btn.getAttribute('data-filter');
                currentPage = 1;
                render();
            });
        });
        if (pag && prev) prev.addEventListener('click', function() { if (currentPage > 1) { currentPage--; render(); } });
        if (pag && next) next.addEventListener('click', function() { var v = visible(); var pages = Math.max(1, Math.ceil(v.length / perPage)); if (currentPage < pages) { currentPage++; render(); } });
        var first = document.querySelector('.filter-btn');
        if (first) first.click();
    }
    setupFilteredPagination('.shop-item', 'atelier-pagination', 6);
    setupFilteredPagination('.archive-item', null, 6);

    /* ── Sample consultation tabs (AI page) ── */
    function initSampleTabs() {
        document.querySelectorAll('.sample-tab').forEach(function(tab) {
            tab.addEventListener('click', function() {
                var sample = this.getAttribute('data-sample');
                document.querySelectorAll('.sample-tab').forEach(function(t) {
                    t.style.borderColor = 'var(--outline-variant)';
                    t.style.color = 'var(--on-surface-variant)';
                    t.style.background = 'transparent';
                });
                this.style.borderColor = 'var(--secondary)';
                this.style.color = 'var(--secondary)';
                this.style.background = 'color-mix(in srgb,var(--secondary)15%,transparent)';
                document.querySelectorAll('.sample-content').forEach(function(c) {
                    c.style.display = 'none';
                });
                var target = document.querySelector('.sample-content[data-sample="' + sample + '"]');
                if (target) target.style.display = 'block';
            });
        });
    }

    /* ── Recommendations pagination (AI page) ── */
    var totalPages = 0, currentPage = 1, pageOffsets = [];
    function initPagination() {
        var pages = document.querySelectorAll('.rec-page');
        totalPages = pages.length;
        var wrapper = document.getElementById('pagination-wrapper');
        var indicator = document.getElementById('page-indicator-wrapper');
        var counter = document.getElementById('page-counter-wrapper');
        pageOffsets = [];
        var totalItems = 0;
        pages.forEach(function(p) {
            var cards = p.querySelectorAll('.aura-glass');
            var count = cards.length;
            pageOffsets.push({ start: totalItems + 1, end: totalItems + count });
            totalItems += count;
        });
        if (totalItems === 0) {
            pageOffsets = [];
            var lastPageCards = pages[totalPages - 1] ? pages[totalPages - 1].querySelectorAll('.aura-glass').length : 3;
            totalItems = (totalPages - 1) * 3 + lastPageCards;
            for (var i = 0; i < totalPages; i++) {
                var start = i * 3 + 1;
                var end = Math.min(start + 2, totalItems);
                pageOffsets.push({ start: start, end: end });
            }
        }
        if (totalPages < 2) {
            if (wrapper) wrapper.style.display = 'none';
            if (indicator) indicator.style.display = 'none';
            if (counter) counter.style.display = 'none';
            return;
        }
        if (counter) counter.style.display = 'block';
        var totalEl = document.getElementById('page-counter-total');
        if (totalEl) totalEl.textContent = totalItems;
        var dotsContainer = document.getElementById('pagination-dots');
        if (!dotsContainer) return;
        dotsContainer.innerHTML = '';
        for (var i = 1; i <= totalPages; i++) {
            var dot = document.createElement('span');
            dot.className = 'page-dot' + (i === 1 ? ' active' : '');
            dot.style.cssText = 'width:8px;height:8px;border-radius:999px;background:' + (i === 1 ? 'var(--secondary)' : 'var(--outline-variant)') + ';cursor:pointer;transition:all .3s';
            dot.setAttribute('data-page', i);
            dot.onclick = (function(p) { return function() { window.goToPage(p); }; })(i);
            dotsContainer.appendChild(dot);
        }
        var tp = document.getElementById('total-pages');
        if (tp) tp.textContent = totalPages;
        updatePageCounter(1);
    }
    window.changePage = function(delta) {
        var newPage = currentPage + delta;
        if (newPage < 1 || newPage > totalPages) return;
        window.goToPage(newPage);
    };
    function updatePageCounter(page) {
        var start = document.getElementById('page-counter-start');
        var end = document.getElementById('page-counter-end');
        if (!start || !end) return;
        var offset = pageOffsets[page - 1];
        if (offset) {
            start.textContent = offset.start;
            end.textContent = offset.end;
        } else {
            start.textContent = ((page - 1) * 3 + 1);
            var total = parseInt((document.getElementById('page-counter-total') || {}).textContent || '0');
            var pageEnd = page * 3;
            if (pageEnd > total) pageEnd = total;
            end.textContent = pageEnd;
        }
    }
    window.goToPage = function(page) {
        if (page < 1 || page > totalPages) return;
        currentPage = page;
        document.querySelectorAll('.rec-page').forEach(function(el) { el.style.display = 'none'; });
        var target = document.querySelector('.rec-page[data-page="' + page + '"]');
        if (target) target.style.display = 'grid';
        document.querySelectorAll('.page-dot').forEach(function(dot) {
            var dp = parseInt(dot.getAttribute('data-page'));
            if (dp === page) {
                dot.style.background = 'var(--secondary)';
                dot.style.transform = 'scale(1.2)';
            } else {
                dot.style.background = 'var(--outline-variant)';
                dot.style.transform = 'scale(1)';
            }
        });
        var indicator = document.getElementById('page-indicator');
        if (indicator) indicator.textContent = page;
        updatePageCounter(page);
    };

    /* ── Init ── */
    /* ── Journal cover inline editor ── */
    function initCoverEditor() {
        if (typeof allscented_ajax === 'undefined') return;
        var coverBtn = document.querySelector('.journal-edit-cover');
        if (!coverBtn) return;
        document.querySelectorAll('.journal-edit-cover').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var postId = btn.getAttribute('data-post-id');
                if (!postId) return;
                var frame = wp.media({
                    title: allscented_ajax.strings.select_cover,
                    button: { text: allscented_ajax.strings.use_image },
                    library: { type: 'image' },
                    multiple: false
                });
                frame.on('select', function() {
                    var attachment = frame.state().get('selection').first().toJSON();
                    var attachmentId = attachment.id;
                    btn.textContent = '...';
                    btn.style.opacity = '0.6';
                    var formData = new FormData();
                    formData.append('action', 'allscented_update_cover');
                    formData.append('nonce', allscented_ajax.nonce);
                    formData.append('post_id', postId);
                    formData.append('attachment_id', attachmentId);
                    fetch(allscented_ajax.ajax_url, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    }).then(function(r) { return r.json(); }).then(function(data) {
                        btn.textContent = 'Edit cover';
                        btn.style.opacity = '';
                        if (!data.success) {
                            alert(data.data || 'Failed to update cover.');
                            return;
                        }
                        var cover = btn.closest('.journal-cover, .journal-hero-cover');
                        if (!cover) return;
                        var img = cover.querySelector('img');
                        if (img) {
                            img.src = data.data.url;
                            img.removeAttribute('srcset');
                        } else {
                            var fallback = cover.querySelector('.journal-cover-img');
                            if (fallback && fallback.tagName === 'DIV') {
                                var newImg = document.createElement('img');
                                newImg.src = data.data.url;
                                var card = cover.closest('article');
                                newImg.alt = card ? card.querySelector('h3').textContent : '';
                                newImg.className = 'journal-cover-img';
                                newImg.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .4s ease;';
                                fallback.parentNode.replaceChild(newImg, fallback);
                            } else if (cover.classList.contains('journal-hero-cover')) {
                                var ring = cover.querySelector('.ring');
                                var cap = cover.querySelector('.cap');
                                if (ring) ring.remove();
                                if (cap) cap.remove();
                                var heroImg = document.createElement('img');
                                heroImg.src = data.data.url;
                                var heroText = cover.closest('.journal-hero');
                                heroImg.alt = heroText ? heroText.querySelector('h2').textContent : '';
                                heroImg.className = 'journal-hero-img';
                                heroImg.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;';
                                cover.insertBefore(heroImg, cover.firstChild);
                            }
                        }
                    }).catch(function(err) {
                        btn.textContent = 'Edit cover';
                        btn.style.opacity = '';
                        alert('Network error: ' + err.message);
                    });
                });
                frame.open();
            });
        });
    }


    /* ── Product gallery / video switching ── */
    function initProductMedia() {
        var media = document.getElementById('product-main-media');
        if (!media) return;
        var image = document.getElementById('product-main-image');
        var video = document.getElementById('product-main-video');
        var toggle = document.getElementById('product-video-toggle');
        function showVideo() {
            if (!video) return;
            if (image) image.classList.add('product-media-hidden');
            video.classList.remove('product-media-hidden');
            if (toggle) toggle.classList.add('product-video-toggle-active');
            if (video.paused) {
                try { var playPromise = video.play(); if (playPromise && playPromise.catch) playPromise.catch(function(){}); } catch (err) {}
            }
        }
        function showImage(src, alt) {
            if (image && src) {
                image.src = src;
                if (alt) image.alt = alt;
                image.classList.remove('product-media-hidden');
            }
            if (video) video.classList.add('product-media-hidden');
            if (toggle) toggle.classList.remove('product-video-toggle-active');
        }
        document.addEventListener('click', function(e) {
            var thumb = e.target.closest ? e.target.closest('.product-thumbnails a, .product-thumbnails img, .flex-control-thumbs a, .flex-control-thumbs img, .product-thumb, .product-thumb a') : null;
            if (!thumb) return;
            var link = thumb.closest('a[href]');
            if (!link || !link.getAttribute('href')) return;
            e.preventDefault();
            var alt = thumb.getAttribute('alt') || '';
            showImage(link.getAttribute('href'), alt);
            var thumbs = document.querySelectorAll('.product-thumbnails .woocommerce-product-gallery__image, .product-thumbnails .flex-control-thumbs li, .product-thumb');
            var active = link.closest('.woocommerce-product-gallery__image') || link.closest('li') || thumb;
            thumbs.forEach(function(el) {
                el.classList.remove('product-thumb-active');
            });
            if (active) active.classList.add('product-thumb-active');
        });
        if (toggle) toggle.addEventListener('click', showVideo);
    }

    document.addEventListener('DOMContentLoaded', function() {
        /* Scroll reveal */
        var revealEls = document.querySelectorAll('.scroll-reveal');
        if (revealEls.length) {
            if ('IntersectionObserver' in window) {
                var observer = new IntersectionObserver(function(entries) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('visible');
                            observer.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0 });
                revealEls.forEach(function(el) { observer.observe(el); });
            } else {
                revealEls.forEach(function(el) { el.classList.add('visible'); });
            }
            setTimeout(function() {
                revealEls.forEach(function(el) {
                    if (!el.classList.contains('visible')) {
                        el.classList.add('visible');
                    }
                });
            }, 3000);
        }
        try {
            initPagination();
        } catch (err) {
            console.error('initPagination failed:', err);
        }
        try {
            initSampleTabs();
        } catch (err) {
            console.error('initSampleTabs failed:', err);
        }
        initCoverEditor();
        try {
            initProductMedia();
        } catch (err) {
            console.error('initProductMedia failed:', err);
        }
    });
})();

/* ── AI Synthesis v2.0 conversation engine ── */
/* ── Shared unified composer (Luná / Echo / Sage) ── */
function allscentedEnsureComposer() {
    var section = document.getElementById('ai-chat-section');
    var bubbles = document.getElementById('ai-chat-bubbles');
    var composer = document.getElementById('ai-chat-composer');

    function make(tag, cls, text) {
        var el = document.createElement(tag);
        if (cls) el.className = cls;
        if (text !== undefined && text !== null) el.textContent = text;
        return el;
    }

    if (!composer) {
        if (!section && !bubbles) return null;
        var existingOptions = document.getElementById('ai-chat-options');
        composer = make('div', 'ai-chat-composer');
        composer.id = 'ai-chat-composer';

        var options = existingOptions || make('div', 'ai-chat-options');
        if (!options.id) options.id = 'ai-chat-options';
        options.className = 'ai-chat-options';
        if (!options.getAttribute('role')) options.setAttribute('role', 'group');
        if (!options.getAttribute('aria-label')) options.setAttribute('aria-label', 'Suggested replies');
        if (existingOptions && existingOptions.parentNode) {
            existingOptions.parentNode.removeChild(existingOptions);
        }

        var hint = make('p', 'ai-chat-composer-hint', 'You can type freely, or pick one of our suggestions.');
        hint.id = 'ai-chat-composer-hint';

        var row = make('div', 'ai-chat-composer-row');
        var input = make('textarea', 'ai-chat-input');
        input.id = 'ai-chat-input';
        input.rows = 1;
        input.maxLength = 1000;
        input.setAttribute('aria-label', 'Type your message');
        var send = make('button', 'ai-chat-send', 'Send');
        send.id = 'ai-chat-send';
        send.type = 'button';
        send.setAttribute('aria-label', 'Send message');
        row.appendChild(input);
        row.appendChild(send);

        var meta = make('div', 'ai-chat-composer-meta');
        var restart = make('button', 'ai-chat-restart', 'Start over');
        restart.id = 'ai-chat-restart';
        restart.type = 'button';
        var status = make('span', 'ai-chat-status');
        status.id = 'ai-chat-status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        meta.appendChild(restart);
        meta.appendChild(status);

        composer.appendChild(options);
        composer.appendChild(hint);
        composer.appendChild(row);
        composer.appendChild(meta);

        if (section) {
            section.appendChild(composer);
        } else if (bubbles && bubbles.parentNode) {
            bubbles.parentNode.insertBefore(composer, bubbles.nextSibling);
        }
    }

    composer.hidden = false;
    composer.style.display = '';
    return composer;
}

function allscentedTogglePersonaPicker(visible) {
    var pickers = document.querySelectorAll('[data-persona-picker]');
    for (var i = 0; i < pickers.length; i++) {
        var picker = pickers[i];
        if (!picker) continue;
        if (visible) {
            picker.style.display = '';
            picker.removeAttribute('data-persona-hidden');
            picker.removeAttribute('aria-hidden');
        } else {
            picker.style.display = 'none';
            picker.setAttribute('data-persona-hidden', '1');
            picker.setAttribute('aria-hidden', 'true');
        }
    }
}
window.allscentedTogglePersonaPicker = allscentedTogglePersonaPicker;

function allscentedSetComposerHint(text) {
    var hint = document.getElementById('ai-chat-composer-hint');
    if (hint) hint.textContent = text || '';
}
window.allscentedSetComposerHint = allscentedSetComposerHint;

var AIChatEngine = (function () {
    'use strict';

    var EARLY_LABEL = 'Just show me scents';

    var state = {
        personaId: null,
        config: null,
        products: [],
        affiliates: [],
        externalCatalog: [],
        round: 0,
        maxRounds: 0,
        answers: [],
        slotValues: {},
        lunaRuntime: {},
        busy: false,
        crisis: false,
        doneFollowups: 0
    };

    var els = {};
    var cached = { ready: false };

    function byId(id) {
        return document.getElementById(id);
    }

    function readJson(id) {
        var node = byId(id);
        if (!node) return null;
        try {
            return JSON.parse(node.textContent || 'null');
        } catch (err) {
            return null;
        }
    }

    function loadData() {
        if (cached.ready) return;
        cached.defaults = readJson('ai-engine-defaults') || {};
        cached.products = readJson('ai-wc-products') || [];
        cached.affiliates = readJson('ai-affiliates') || [];
        cached.externalCatalog = readJson('ai-external-catalog') || [];
        cached.lunaContent = readJson('ai-luna-content') || null;
        cached.ready = true;
    }

    function bind() {
        allscentedEnsureComposer();
        els.section = byId('ai-chat-section');
        els.summarySection = byId('ai-summary-section');
        els.bubbles = byId('ai-chat-bubbles');
        els.options = byId('ai-chat-options');
        els.composer = byId('ai-chat-composer');
        els.input = byId('ai-chat-input');
        els.send = byId('ai-chat-send');
        els.restart = byId('ai-chat-restart');
        els.status = byId('ai-chat-status');
        els.headerAvatar = byId('ai-chat-avatar');
        els.headerName = byId('ai-chat-name');
        els.headerRole = byId('ai-chat-role');
        els.progress = byId('ai-chat-progress');
        els.summaryCard = byId('ai-summary-card');

        if (els.send) els.send.addEventListener('click', submitFreeText);
        if (els.restart) els.restart.addEventListener('click', function () { resetChat(); });
        if (els.input) {
            els.input.addEventListener('keydown', onComposerKeyDown);
            els.input.addEventListener('input', autoGrowInput);
        }
    }

    function createEl(tag, className, text) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = text;
        return el;
    }

    function scrollToBottom() {
        if (els.bubbles) els.bubbles.scrollTop = els.bubbles.scrollHeight;
    }

    function scrollToChat() {
        if (els.section && els.section.scrollIntoView) {
            els.section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function clearOptions() {
        if (els.options) els.options.innerHTML = '';
    }

    function disableOptions() {
        if (!els.options) return;
        var buttons = els.options.querySelectorAll('button');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].disabled = true;
        }
    }

    function normalizeOption(option) {
        if (typeof option === 'string') {
            var key = option.replace(/\s*\(.*$/, '').trim().toLowerCase();
            return { label: option, key: key };
        }
        var label = option && option.label ? option.label : '';
        return {
            label: label,
            key: (option && option.key) || label.replace(/\s*\(.*$/, '').trim().toLowerCase()
        };
    }

    function containsCrisisSignal(text) {
        if (!cached.lunaContent || !cached.lunaContent.crisis_keywords) return false;
        var normalized = String(text || '').toLowerCase().replace(/\s+/g, ' ').trim();
        if (!normalized) return false;
        var keywords = cached.lunaContent.crisis_keywords;
        for (var i = 0; i < keywords.length; i++) {
            var needle = String(keywords[i] || '').toLowerCase();
            if (needle && normalized.indexOf(needle) !== -1) return true;
        }
        return false;
    }

    function lunaCrisisFallback() {
        var copy = 'What you just wrote matters, and it is bigger than a scent reading. '
            + 'Please pause this and reach a real person right now: a friend you trust, '
            + 'a local crisis line, or emergency services. You do not have to carry this alone.';
        return {
            copy: copy,
            copy_en: copy,
            region: 'cn',
            hotlines: { cn: '400-161-9995', na: '988' }
        };
    }

    function postLunaCrisis(text) {
        var cfg = window.allscented_public || {};
        if (!cfg.ajax_url) return Promise.resolve(lunaCrisisFallback());
        var body = new URLSearchParams();
        body.append('action', 'allscented_ai_crisis');
        body.append('nonce', cfg.nonce || '');
        body.append('persona', 'luna');
        body.append('text', text);
        return fetch(cfg.ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        }).then(function (response) {
            return response.json();
        }).then(function (json) {
            return json && json.success && json.data ? json.data : lunaCrisisFallback();
        }).catch(function () {
            return lunaCrisisFallback();
        });
    }

    function showLunaCrisis(payload) {
        state.crisis = true;
        state.busy = false;
        clearOptions();
        renderProgress();
        var copy = (payload && (payload.copy_en || payload.copy)) || lunaCrisisFallback().copy;
        var hotlineText = (payload && payload.hotline_text_en) || '';
        if (!hotlineText) {
            var region = (payload && payload.region) || 'cn';
            var hotlines = (payload && payload.hotlines) || { cn: '400-161-9995', na: '988' };
            hotlineText = region === 'na'
                ? 'You can call or text ' + hotlines.na + ' (North America) right now.'
                : 'You can call ' + hotlines.cn + ' (mainland China) right now.';
        }
        var card = createEl('div', 'echo-crisis-card');
        card.setAttribute('role', 'alert');
        card.appendChild(createEl('span', 'echo-crisis-eyebrow', 'Pause here'));
        card.appendChild(createEl('p', 'echo-crisis-copy', copy));
        card.appendChild(createEl('p', 'echo-crisis-hotline', hotlineText));
        if (els.bubbles) els.bubbles.appendChild(card);
        scrollToBottom();
    }

    function handleLunaCrisis(text) {
        state.crisis = true;
        renderProgress();
        postLunaCrisis(text).then(showLunaCrisis);
    }

    function toArray(value) {
        if (Array.isArray(value)) return value;
        if (!value) return [];
        return String(value).split(',').map(function (item) {
            return String(item).trim();
        }).filter(Boolean);
    }

    function readMaxTurns() {
        var section = els.section || byId('ai-chat-section');
        var value = section ? parseInt(section.getAttribute('data-max-turns'), 10) : NaN;
        return isNaN(value) || value < 1 ? 5 : value;
    }

    function uiString(key, fallback) {
        var advisor = window.allscentedAdvisor;
        var text = advisor && advisor.strings ? advisor.strings[key] : '';
        return text ? String(text) : fallback;
    }

    function renderProgress() {
        if (!els.progress) return;
        if (state.crisis) {
            els.progress.textContent = 'Paused for now';
            els.progress.setAttribute('aria-label', 'Paused for now');
            return;
        }
        var label = 'SYNTHESIS READY';
        if (state.round < state.maxRounds) {
            var pattern = uiString('step_label', 'Step %s');
            var step = state.round + 1;
            label = pattern.indexOf('%s') !== -1 ? pattern.replace('%s', step) : pattern + ' ' + step;
        }
        els.progress.textContent = label;
        els.progress.setAttribute('aria-label', label);
    }

    function autoGrowInput() {
        if (!els.input) return;
        els.input.style.height = 'auto';
        var max = 120;
        var next = Math.min(els.input.scrollHeight || 44, max);
        els.input.style.height = next + 'px';
    }

    function setComposerEnabled(enabled) {
        var on = enabled !== false;
        if (els.composer) els.composer.classList.toggle('is-busy', !on);
        if (els.input) {
            els.input.disabled = !on;
            if (on) els.input.removeAttribute('aria-disabled');
            else els.input.setAttribute('aria-disabled', 'true');
        }
        if (els.send) els.send.disabled = !on;
    }

    function setComposerHint(text) {
        allscentedSetComposerHint(text);
    }

    function onComposerKeyDown(event) {
        if (event.key !== 'Enter' && event.keyCode !== 13) return;
        if (event.shiftKey) return;
        if (event.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        submitFreeText();
    }

    function submitFreeText() {
        if (window.EchoRitual && window.EchoRitual.isActive && window.EchoRitual.isActive()) return;
        if (state.busy || state.crisis || !els.input) return;
        var text = String(els.input.value || '').trim();
        if (!text) {
            els.input.focus();
            return;
        }
        els.input.value = '';
        autoGrowInput();

        if (state.done) {
            renderUser(text);
            var used = state.doneFollowups || 0;
            if (used >= 2) {
                setComposerEnabled(false);
                setComposerHint('Those two follow-ups are used. Use "Start over" to run another intake.');
                addAiMessage('Those two follow-ups are used. Use "Start over" to run another intake.', null, false);
                return;
            }
            used += 1;
            state.doneFollowups = used;
            var picks = recommendProducts().slice(0, 2).map(function (product) {
                return product.name || 'this scent';
            });
            var answer = picks.length
                ? 'The picks come from your own answers. ' + picks.join(' and ') + ' are the closest match in this intake; if you want a different direction, start over and I will re-read the same signals.'
                : 'The picks come from your own answers in this intake. Start over if you want to change the direction.';
            addAiMessage(answer, null, false);
            if (used >= 2) {
                setComposerEnabled(false);
                setComposerHint('Those two follow-ups are used. Use "Start over" to run another intake.');
            } else {
                setComposerHint('You can ask about these picks, or start over.');
            }
            return;
        }

        if (!state.config || !state.config.rounds) {
            renderUser(text);
            addAiMessage('Your synthesis is ready above. Use "Start over" to run another intake.', null, false);
            return;
        }

        state.busy = true;
        setComposerEnabled(false);
        disableOptions();

        if (containsCrisisSignal(text)) {
            clearOptions();
            handleLunaCrisis(text);
            return;
        }

        var normalized = { label: text, key: String(text).replace(/\s*\(.*$/, '').trim().toLowerCase() };
        state.answers.push({ label: text, key: normalized.key });
        if (state.config.slots && state.config.slots[state.round]) {
            state.slotValues[state.config.slots[state.round]] = text;
        }
        renderUser(text);
        var round = state.config.rounds[state.round];
        var knowledge = round ? getKnowledge(round, normalized) : '';
        addAiMessage(getTransition(normalized), knowledge, true).then(function () {
            state.round += 1;
            renderProgress();
            if (state.round >= state.maxRounds) {
                endConversation();
            } else {
                state.busy = false;
                setComposerEnabled(true);
                renderRound();
            }
        });
    }

    function setHeader() {
        if (!els.headerName || !state.config) return;
        els.headerName.textContent = state.config.name || 'AI Guide';
        els.headerRole.textContent = state.config.role || 'Professional guide';
        if (!els.headerAvatar) return;
        els.headerAvatar.innerHTML = '';
        if (state.config.avatar) {
            var img = document.createElement('img');
            img.src = state.config.avatar;
            img.alt = '';
            els.headerAvatar.appendChild(img);
        } else {
            var icon = document.createElement('span');
            icon.className = 'material-symbols-outlined';
            icon.textContent = state.config.icon || 'chat';
            els.headerAvatar.appendChild(icon);
        }
    }

    function renderUser(text) {
        var row = createEl('div', 'ai-chat-row ai-chat-row-user');
        var bubble = createEl('div', 'ai-chat-bubble ai-chat-bubble-user', text);
        row.appendChild(bubble);
        els.bubbles.appendChild(row);
        scrollToBottom();
    }

    function addAiMessage(text, knowledge, animate) {
        return new Promise(function (resolve) {
            var isAnimated = !!(animate && text);
            var row = createEl('div', 'ai-chat-row ai-chat-row-ai');
            var bubble = createEl('div', 'ai-chat-bubble ai-chat-bubble-ai');
            var body = createEl('div', 'ai-chat-bubble-text');
            if (isAnimated) {
                bubble.setAttribute('aria-live', 'off');
                bubble.setAttribute('aria-busy', 'true');
            }
            bubble.appendChild(body);
            row.appendChild(bubble);
            els.bubbles.appendChild(row);
            scrollToBottom();

            function finish() {
                if (isAnimated) {
                    body.textContent = text;
                    bubble.removeAttribute('aria-live');
                    bubble.removeAttribute('aria-busy');
                }
                if (knowledge) {
                    var card = createEl('div', 'ai-knowledge-card');
                    var label = createEl('span', 'ai-knowledge-label', 'PROFESSIONAL NOTE');
                    var quote = createEl('blockquote', '', knowledge);
                    card.appendChild(label);
                    card.appendChild(quote);
                    bubble.appendChild(card);
                    scrollToBottom();
                }
                resolve();
            }

            if (!animate || !text) {
                body.textContent = text || '';
                finish();
                return;
            }

            var duration = text.length > 220 ? 800 : 500;
            var step = Math.max(5, Math.floor(duration / Math.max(1, text.length)));
            var index = 0;
            var timer = setInterval(function () {
                index += 1;
                body.textContent = text.slice(0, index);
                scrollToBottom();
                if (index >= text.length) {
                    clearInterval(timer);
                    finish();
                }
            }, step);
        });
    }

    function renderOptions(options) {
        clearOptions();
        if (!els.options || !Array.isArray(options)) return;
        options.slice(0, 7).forEach(function (option, index) {
            var normalized = normalizeOption(option);
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'ai-chat-option';
            button.textContent = normalized.label;
            button.setAttribute('data-option', index);
            button.addEventListener('click', function () {
                handleAnswer(option);
            });
            els.options.appendChild(button);
        });
        setComposerEnabled(true);
        if (!state.busy) {
            var early = document.createElement('button');
            early.type = 'button';
            early.className = 'ai-chat-option as-advisor-early-option';
            early.textContent = EARLY_LABEL;
            early.addEventListener('click', requestEarlyRecommendations);
            els.options.appendChild(early);
        }
    }

    function requestEarlyRecommendations() {
        if (state.busy || !state.config) return;
        state.busy = true;
        clearOptions();
        renderUser(EARLY_LABEL);
        endConversation();
    }

    function renderGreeting() {
        state.busy = true;
        clearOptions();
        renderProgress();
        addAiMessage(state.config.greeting, null, true).then(function () {
            state.busy = false;
            renderRound();
        });
    }

    function renderRound() {
        if (!state.config || state.crisis) return;
        var round = state.config.rounds[state.round];
        if (!round) {
            endConversation();
            return;
        }
        renderProgress();
        addAiMessage(round.question, null, true).then(function () {
            renderOptions(round.options);
            scrollToBottom();
        });
    }

    function lunaEntry(normalized) {
        if (state.personaId !== 'luna' || !cached.lunaContent || !cached.lunaContent.rounds) {
            return null;
        }
        var byRound = cached.lunaContent.rounds[String(state.round + 1)];
        if (!byRound) return null;
        return byRound[normalized.key] || null;
    }

    function getKnowledge(round, normalized) {
        var entry = lunaEntry(normalized);
        if (entry && entry.knowledge) {
            return entry.knowledge;
        }
        var base = round && round.knowledge ? round.knowledge : '';
        if (state.config.meanings && state.config.meanings[normalized.label]) {
            base = state.config.meanings[normalized.label] + ' ' + base;
        }
        return base.trim();
    }

    function getTransition(normalized) {
        var persona = state.config ? state.config.id : '';
        if (persona === 'luna') {
            var entry = lunaEntry(normalized);
            if (entry && entry.catch) {
                return entry.catch;
            }
            return 'Logged: ' + normalized.label + '. I am narrowing the aromatherapy shortlist to match that intake signal.';
        }
        if (persona === 'echo') {
            return 'The ' + normalized.label + ' is reflected in the reading. I am translating it into a scent direction, not a prediction.';
        }
        return 'Constraint logged: ' + normalized.label + '. That changes the diffusion and intensity profile.';
    }

    function handleAnswer(option) {
        if (state.busy || state.crisis) return;
        var probe = normalizeOption(option);
        if (containsCrisisSignal(probe.label + ' ' + probe.key)) {
            state.busy = true;
            disableOptions();
            clearOptions();
            handleLunaCrisis(probe.label + ' ' + probe.key);
            return;
        }
        state.busy = true;
        setComposerEnabled(false);
        var normalized = normalizeOption(option);
        state.answers.push({ label: normalized.label, key: normalized.key });
        if (state.config.slots && state.config.slots[state.round]) {
            state.slotValues[state.config.slots[state.round]] = normalized.label;
        }
        renderUser(normalized.label);
        disableOptions();
        var round = state.config.rounds[state.round];
        var knowledge = getKnowledge(round, normalized);
        addAiMessage(getTransition(normalized), knowledge, true).then(function () {
            state.round += 1;
            renderProgress();
            if (state.round >= state.maxRounds) {
                endConversation();
            } else {
                state.busy = false;
                renderRound();
            }
        });
    }

    function endConversation() {
        clearOptions();
        var closing = state.config.closing || 'Your synthesis is ready.';
        if (state.personaId === 'luna' && cached.lunaContent && cached.lunaContent.closing_suffix) {
            var suffix = cached.lunaContent.closing_suffix;
            if (closing.indexOf(suffix) === -1) closing += ' ' + suffix;
        }
        addAiMessage(closing, null, true).then(function () {
            state.busy = false;
            state.done = true;
            state.doneFollowups = 0;
            setComposerEnabled(true);
            setComposerHint('You can ask about these picks, or start over.');
            renderSummary();
        });
    }

    function fillTemplate(template) {
        var out = String(template || '');
        var values = Object.assign({}, state.slotValues, state.lunaRuntime || {});
        Object.keys(values).forEach(function (key) {
            out = out.split('{' + key + '}').join(values[key] || 'your selection');
        });
        out = out.replace(/\{[^}]+\}/g, 'your selection');
        return out;
    }

    function normalizeSlug(value) {
        return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    function findLunaProduct(product) {
        if (state.personaId !== 'luna' || !cached.lunaContent || !cached.lunaContent.products) {
            return null;
        }
        var catalog = cached.lunaContent.products;
        var slug = normalizeSlug(product && (product.slug || product.name));
        if (slug && catalog[slug]) return catalog[slug];
        var name = normalizeSlug(product && product.name);
        var keys = Object.keys(catalog);
        for (var i = 0; i < keys.length; i++) {
            var meta = catalog[keys[i]];
            if (normalizeSlug(meta.name) === name) {
                return meta;
            }
        }
        return null;
    }

    function lunaAnswerLabel(index) {
        var answer = state.answers[index];
        if (!answer || !answer.label) return 'right now';
        return String(answer.label).replace(/\s*\(.*$/, '').trim();
    }

    function lunaMatchSentence(meta) {
        var family = meta.family || 'this scent family';
        var notes = meta.notes || 'its notes';
        var sentence = 'In your "' + lunaAnswerLabel(0) + '" state, "' + lunaAnswerLabel(1) +
            '" is the hardest part. What you want ("' + lunaAnswerLabel(2) + '") needs the ' +
            family + ' of ' + notes + ', held in a "' + lunaAnswerLabel(3) + '" way.';
        if (state.answers[4]) {
            sentence += ' "' + lunaAnswerLabel(4) + '" sets the boundary for the scent.';
        }
        return sentence;
    }

    function lunaProductDetails(product) {
        var meta = findLunaProduct(product);
        if (!meta) return null;
        return {
            meta: meta,
            mechanism: meta.mechanism || '',
            match: lunaMatchSentence(meta),
            ritual: meta.ritual || ''
        };
    }

    function buildLunaRuntime(product) {
        var details = lunaProductDetails(product);
        if (!details) return {};
        return {
            mechanism: details.mechanism,
            match: details.match,
            ritual: details.ritual,
            why_scent: 'In your "' + lunaAnswerLabel(0) + '" state, what you actually want is "' +
                lunaAnswerLabel(2) + '". ' + details.mechanism
        };
    }

    function productKey(product) {
        return String(product.slug || product.name || product.id || '');
    }

    function bumpScore(scores, reasons, product, points, reason) {
        var key = productKey(product);
        if (!key) return;
        scores[key] = (scores[key] || 0) + points;
        if (reason && !reasons[key]) reasons[key] = reason;
    }

    function recommendProducts() {
        var selected = state.answers.map(function (answer) {
            return (answer.label + ' ' + answer.key).toLowerCase();
        }).join(' ');
        var scores = {};
        var reasons = {};

        (state.products || []).forEach(function (product) {
            bumpScore(scores, reasons, product, 0, '');
        });

        (state.config.mappings || []).forEach(function (mapping) {
            var keywords = toArray(mapping.keywords);
            var matched = keywords.some(function (keyword) {
                var kw = String(keyword).toLowerCase();
                return kw && selected.indexOf(kw) !== -1;
            });
            if (!matched) return;
            var categoryTargets = toArray(mapping.categories);
            var productTargets = toArray(mapping.products);
            (state.products || []).forEach(function (product) {
                var hay = ((product.name || '') + ' ' + (product.slug || '') + ' ' + (product.excerpt || '') + ' ' + (product.categories || []).join(' ')).toLowerCase();
                var refMatch = productTargets.some(function (target) {
                    return hay.indexOf(String(target).toLowerCase()) !== -1;
                });
                var catMatch = categoryTargets.some(function (category) {
                    return product.cat === category || (product.categories || []).indexOf(category) !== -1;
                });
                if (refMatch) {
                    bumpScore(scores, reasons, product, 5, mapping.reason || '');
                } else if (catMatch) {
                    bumpScore(scores, reasons, product, 2, mapping.reason || '');
                }
            });
        });

        (state.products || []).forEach(function (product) {
            var hay = ((product.name || '') + ' ' + (product.slug || '') + ' ' + (product.excerpt || '') + ' ' + (product.categories || []).join(' ')).toLowerCase();
            selected.split(/\s+/).forEach(function (word) {
                if (word.length > 2 && hay.indexOf(word) !== -1) {
                    bumpScore(scores, reasons, product, 1, 'Your choices include ' + word + '; this product matches that cue.');
                }
            });
        });

        var sorted = (state.products || []).slice().sort(function (a, b) {
            return (scores[productKey(b)] || 0) - (scores[productKey(a)] || 0);
        });

        if (state.personaId === 'luna') {
            var lunaCovered = sorted.filter(function (product) {
                return !!findLunaProduct(product);
            });
            if (lunaCovered.length) sorted = lunaCovered;
        }

        var top = sorted.filter(function (product) {
            return (scores[productKey(product)] || 0) > 0;
        }).slice(0, 3);

        if (top.length) {
            return top.map(function (product) {
                return Object.assign({}, product, {
                    reason: reasons[productKey(product)] || (state.config.fallback_reason || 'Best available match for your persona.')
                });
            });
        }

        var categories = state.config.fallback_categories || [];
        var fallback = sorted.filter(function (product) {
            return categories.indexOf(product.cat) !== -1;
        }).slice(0, 3);
        if (!fallback.length) fallback = sorted.slice(0, 3);
        return fallback.map(function (product) {
            return Object.assign({}, product, {
                reason: state.config.fallback_reason || 'Best available match for your persona.'
            });
        });
    }

    function normalizeInternalCard(product) {
        return Object.assign({}, product, {
            image: product.image || product.img || '',
            notes: Array.isArray(product.notes) ? product.notes : (product.categories || []),
            category: product.category || product.categories || [],
            reason: product.reason || state.config.fallback_reason || 'Best available match for your persona.'
        });
    }

    function selectedText() {
        return state.answers.map(function (answer) {
            return (answer.label + ' ' + answer.key);
        }).join(' ').toLowerCase();
    }

    function lastAnswerLabel() {
        if (!state.answers.length) return 'your choices';
        var text = String(state.answers[state.answers.length - 1].label || '').replace(/\s+/g, ' ').trim();
        if (text.length > 64) {
            text = text.slice(0, 64).replace(/\s+\S*$/, '');
        }
        return text || 'your choices';
    }

    function firstMatched(values, selected) {
        for (var i = 0; i < values.length; i++) {
            var value = String(values[i] || '').toLowerCase();
            if (value && selected.indexOf(value) !== -1) return value;
        }
        return '';
    }

    function externalReason(item, selected, cue) {
        var note = firstMatched(Array.isArray(item.notes) ? item.notes : [], selected);
        var tag = firstMatched(Array.isArray(item.tags) ? item.tags : [], selected);
        if (note && tag) return 'Its ' + note + ' note fits the ' + tag + ' direction from your ' + cue + ' choice.';
        if (note) return 'Its ' + note + ' note echoes your ' + cue + ' choice.';
        if (tag) return 'Chosen for ' + tag + ' moments, matching your ' + cue + ' choice.';
        var category = Array.isArray(item.category) && item.category.length ? item.category[0] : 'scent';
        return 'A ' + category + ' partner pick that rounds out your ' + cue + ' brief.';
    }

    function catalogToExternalCard(item, selected, cue) {
        var affiliate = item.affiliate_url || '';
        return {
            id: item.id || '',
            type: 'external',
            source: 'external',
            brand: item.brand || 'Amazon',
            name: item.name || '',
            retailer: item.retailer || 'Amazon',
            link: affiliate || item.url || '',
            url: item.url || '',
            affiliate_url: affiliate,
            brand_color: item.brand_color || '#1c1c1c',
            category: Array.isArray(item.category) ? item.category : [],
            notes: Array.isArray(item.notes) ? item.notes : [],
            tags: Array.isArray(item.tags) ? item.tags : [],
            price_usd: item.price_usd || 0,
            price_label: item.price_label || '',
            tier: item.tier || '',
            format: item.format || '',
            scent_family: item.scent_family || '',
            mood: Array.isArray(item.mood) ? item.mood : [],
            occasion: Array.isArray(item.occasion) ? item.occasion : [],
            charity: item.charity || null,
            why_hint: item.why_hint || '',
            why_notes: item.why_notes || '',
            why_ritual: item.why_ritual || '',
            why_caveat: item.why_caveat || '',
            why_read: item.why_read || '',
            reason: item.why_read || item.reason || externalReason(item, selected, cue),
            quote: cue === 'your choices' ? '' : cue
        };
    }

    function affiliateToExternalCard(affiliate, cue) {
        return {
            id: 'affiliate-' + productKey(affiliate),
            type: 'external',
            source: 'affiliate',
            brand: 'Amazon',
            name: affiliate.name || 'Amazon pick',
            retailer: 'Amazon',
            link: affiliate.url || '',
            url: affiliate.url || '',
            affiliate_url: affiliate.url || '',
            brand_color: '#1c1c1c',
            category: [],
            notes: [],
            tags: [],
            reason: affiliate.note || 'A partner pick chosen to complement your ' + cue + ' brief.',
            quote: cue === 'your choices' ? '' : cue
        };
    }

    function recommendExternal(products) {
        var selected = selectedText();
        var cue = lastAnswerLabel();
        var internalNames = products.map(function (product) {
            return String(product.name || '').toLowerCase();
        });
        var catalog = Array.isArray(state.externalCatalog) ? state.externalCatalog : [];
        if (catalog.length) {
            var scored = catalog.map(function (item, index) {
                var score = 0;
                (item.notes || []).forEach(function (note) {
                    if (String(note).toLowerCase() && selected.indexOf(String(note).toLowerCase()) !== -1) score += 7;
                });
                (item.tags || []).forEach(function (tag) {
                    if (String(tag).toLowerCase() && selected.indexOf(String(tag).toLowerCase()) !== -1) score += 5;
                });
                (item.category || []).forEach(function (category) {
                    if (String(category).toLowerCase() && selected.indexOf(String(category).toLowerCase()) !== -1) score += 2;
                });
                return { item: item, score: score, order: index };
            }).filter(function (row) {
                return internalNames.indexOf(String(row.item.name || '').toLowerCase()) === -1;
            }).sort(function (a, b) {
                if (a.score === b.score) return a.order - b.order;
                return b.score - a.score;
            });
            return scored.slice(0, Math.min(4, scored.length)).map(function (row) {
                return catalogToExternalCard(row.item, selected, cue);
            });
        }
        return (state.affiliates || []).filter(function (affiliate) {
            if (!affiliate || (!affiliate.name && !affiliate.url)) return false;
            var name = String(affiliate.name || '').toLowerCase();
            return name === '' || internalNames.indexOf(name) === -1;
        }).slice(0, 5).map(function (affiliate) {
            return affiliateToExternalCard(affiliate, cue);
        });
    }

    function recommendAffiliates(products) {
        return recommendExternal(products);
    }

    function buildProductCard(product) {
        var card = createEl('article', 'ai-recommendation-card');
        var luna = state.personaId === 'luna' ? lunaProductDetails(product) : null;
        if (product.img) {
            var media = createEl('div', 'ai-recommendation-media');
            var img = createEl('img', '');
            img.src = product.img;
            img.alt = product.name || '';
            img.loading = 'lazy';
            media.appendChild(img);
            card.appendChild(media);
        }
        var body = createEl('div', 'ai-recommendation-body');
        body.appendChild(createEl('h4', 'ai-recommendation-name', product.name || 'Product'));
        if (product.price) body.appendChild(createEl('span', 'ai-recommendation-price', product.price));
        if (luna) {
            if (luna.meta && (luna.meta.family || luna.meta.notes)) {
                body.appendChild(createEl('span', 'ai-recommendation-notes',
                    [luna.meta.family, luna.meta.notes].filter(Boolean).join(' · ')));
            }
            var triplet = createEl('div', 'ai-luna-triplet');
            [['Mechanism', luna.mechanism], ['Match', luna.match], ['Ritual', luna.ritual]].forEach(function (line) {
                if (!line[1]) return;
                var row = createEl('p', 'ai-luna-line');
                row.appendChild(createEl('span', 'ai-luna-line-label', line[0]));
                row.appendChild(createEl('span', '', line[1]));
                triplet.appendChild(row);
            });
            body.appendChild(triplet);
        } else if (product.reason) {
            body.appendChild(createEl('p', 'ai-recommendation-reason', product.reason));
        }
        if (product.link) {
            var link = createEl('a', 'ai-recommendation-link', 'View Product →');
            link.href = product.link;
            body.appendChild(link);
        } else {
            body.appendChild(createEl('span', 'ai-coming-soon-inline', 'Coming Soon'));
        }
        card.appendChild(body);
        return card;
    }

    function buildProductSection(products) {
        var section = createEl('section', 'ai-recommendation-section');
        section.appendChild(createEl('h3', 'ai-recommendation-heading', 'ON-SITE RECOMMENDATIONS'));
        var grid = createEl('div', 'ai-products-grid');
        if (!products.length) {
            grid.appendChild(createEl('div', 'ai-coming-soon', 'Coming Soon — new products are on the way.'));
        } else {
            products.forEach(function (product) {
                grid.appendChild(buildProductCard(product));
            });
        }
        section.appendChild(grid);
        return section;
    }

    function buildAffiliateCard(affiliate) {
        var card = createEl('article', 'ai-affiliate-card');
        if (affiliate.image) {
            var media = createEl('div', 'ai-affiliate-media');
            var img = createEl('img', '');
            img.src = affiliate.image;
            img.alt = affiliate.name || 'Affiliate product';
            img.loading = 'lazy';
            media.appendChild(img);
            card.appendChild(media);
        }
        var body = createEl('div', 'ai-affiliate-body');
        body.appendChild(createEl('h4', 'ai-affiliate-name', affiliate.name || 'Affiliate pick'));
        if (affiliate.price) body.appendChild(createEl('span', 'ai-affiliate-price', affiliate.price));
        if (affiliate.note) body.appendChild(createEl('p', 'ai-affiliate-note', affiliate.note));
        var link = createEl('a', 'ai-affiliate-link', 'View on Amazon →');
        link.href = safeAffiliateHref(affiliate.url) || '#';
        link.target = '_blank';
        link.rel = 'noopener nofollow';
        body.appendChild(link);
        card.appendChild(body);
        return card;
    }

    function safeAffiliateHref(value) {
        if (!value || typeof value !== 'string') return '';
        try {
            var url = new URL(value, window.location.origin);
            return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
        } catch (err) {
            return '';
        }
    }

    function buildAffiliateSection(affiliates) {
        var section = createEl('section', 'ai-affiliate-section');
        section.appendChild(createEl('h3', 'ai-affiliate-heading', 'AFFILIATE PICKS'));
        var grid = createEl('div', 'ai-affiliate-grid');
        if (!affiliates.length) {
            var empty = createEl('div', 'ai-affiliate-empty');
            var icon = createEl('span', 'material-symbols-outlined ai-affiliate-empty-icon', 'shopping_bag');
            empty.appendChild(icon);
            empty.appendChild(createEl('p', '', 'Curated picks are on their way — check back soon'));
            grid.appendChild(empty);
        } else {
            affiliates.forEach(function (affiliate) {
                grid.appendChild(buildAffiliateCard(affiliate));
            });
        }
        section.appendChild(grid);
        return section;
    }

    function renderSummary() {
        if (!els.summaryCard) return;
        els.summaryCard.innerHTML = '';
        els.summarySection.style.display = 'block';

        var products = recommendProducts().map(normalizeInternalCard);
        var external = recommendExternal(products);
        if (state.personaId === 'luna' && products.length) {
            state.lunaRuntime = buildLunaRuntime(products[0]);
        } else {
            state.lunaRuntime = {};
        }
        var card = createEl('div', 'ai-summary-inner');
        var top = createEl('div', 'ai-summary-top');
        top.appendChild(createEl('span', 'ai-summary-eyebrow', 'YOUR PERSONALIZED SYNTHESIS'));
        top.appendChild(createEl('div', 'ai-summary-pct', 'Example match'));
        top.appendChild(createEl('h2', 'ai-summary-title', state.config.name));
        card.appendChild(top);

        card.appendChild(createEl('p', 'ai-summary-copy', fillTemplate(state.config.summary_template)));

        var why = createEl('div', 'ai-why-list');
        why.appendChild(createEl('h3', 'ai-why-title', 'Why this match'));
        var whyList = createEl('ul', '');
        (state.config.why_lines || []).slice(0, 3).forEach(function (line) {
            whyList.appendChild(createEl('li', '', fillTemplate(line)));
        });
        why.appendChild(whyList);
        card.appendChild(why);

        if (state.config.safety_note) {
            card.appendChild(createEl('p', 'ai-safety-note', state.config.safety_note));
        }

        var cardsApi = window.AllScentedAdvisorCards;
        if (cardsApi && typeof cardsApi.build === 'function') {
            var cardWrap = cardsApi.build(products, external);
            if (cardWrap) {
                var cardSection = createEl('div', 'ai-summary-recommendations');
                cardSection.appendChild(cardWrap);
                card.appendChild(cardSection);
            }
        } else {
            card.appendChild(buildProductSection(products));
            card.appendChild(buildAffiliateSection(external.map(function (item) {
                return {
                    name: item.name,
                    image: '',
                    price: '',
                    note: item.reason,
                    url: item.affiliate_url || item.url
                };
            })));
        }

        var actions = createEl('div', 'ai-summary-actions');
        var restart = createEl('button', 'ai-start-over', 'Start Over');
        restart.type = 'button';
        restart.addEventListener('click', function () {
            resetChat();
        });
        actions.appendChild(restart);
        card.appendChild(actions);

        els.summaryCard.appendChild(card);
        if (els.summarySection.scrollIntoView) {
            els.summarySection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function renderGuidedBadge() {
        if (!els.bubbles) return;
        var previous = byId('ai-guided-badge');
        if (previous && previous.parentNode) previous.parentNode.removeChild(previous);
        var advisor = window.allscentedAdvisor;
        var text = advisor && advisor.strings && advisor.strings.guided_badge
            ? advisor.strings.guided_badge
            : 'Guided demo — not live AI';
        var badge = createEl('div', 'ai-chat-bubble ai-chat-bubble-ai ai-guided-badge', text);
        badge.id = 'ai-guided-badge';
        badge.setAttribute('role', 'note');
        els.bubbles.insertBefore(badge, els.bubbles.firstChild);
    }

    function init(personaId, options) {
        if (state.busy) return;
        loadData();
        if (!cached.defaults[personaId]) return;
        if (!els.bubbles) bind();
        if (!els.bubbles) return;

        var preserveBubbles = !!(options && options.preserveBubbles);
        var config = cached.defaults[personaId];
        var rounds = config && Array.isArray(config.rounds) ? config.rounds : [];
        var resume = preserveBubbles && !!(els.bubbles && els.bubbles.querySelector('.ai-chat-row-user'));

        state = {
            personaId: personaId,
            config: config,
            products: cached.products,
            affiliates: cached.affiliates,
            externalCatalog: cached.externalCatalog,
            round: 0,
            maxRounds: Math.min(readMaxTurns(), rounds.length),
            answers: [],
            slotValues: {},
            lunaRuntime: {},
            busy: false,
            crisis: false,
            done: false,
            doneFollowups: 0
        };

        setComposerEnabled(true);
        setComposerHint('You can type freely, or pick one of our suggestions.');
        if (!preserveBubbles) els.bubbles.innerHTML = '';
        clearOptions();
        els.summaryCard.innerHTML = '';
        els.summarySection.style.display = 'none';
        els.section.style.display = 'block';
        setHeader();
        renderGuidedBadge();
        if (resume) {
            state.busy = false;
            if (els.progress) {
                els.progress.textContent = '';
                els.progress.setAttribute('aria-label', '');
            }
            renderSummary();
            return;
        }
        renderProgress();
        scrollToChat();
        renderGreeting();
    }

    function reset() {
        state = {
            personaId: null,
            config: null,
            products: [],
            affiliates: [],
            externalCatalog: [],
            round: 0,
            maxRounds: 0,
            answers: [],
            slotValues: {},
            lunaRuntime: {},
            busy: false,
            crisis: false,
            done: false,
            doneFollowups: 0
        };
        allscentedTogglePersonaPicker(true);
        if (els.bubbles) els.bubbles.innerHTML = '';
        clearOptions();
        if (els.summaryCard) els.summaryCard.innerHTML = '';
        if (els.section) els.section.style.display = 'none';
        if (els.summarySection) els.summarySection.style.display = 'none';
        if (els.progress) els.progress.textContent = '';
        var cards = document.querySelector('.char-cards-grid');
        if (cards && cards.scrollIntoView) {
            cards.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    return {
        init: init,
        reset: reset,
        bind: bind
    };
})();

/* ── Echo ritual draw engine (server-side random only) ── */
var EchoRitual = (function () {
    "use strict";

    var els = {};
    var state = {
        active: false,
        config: null,
        persona: null,
        token: "",
        topic: null,
        drawn: 0,
        maxRounds: 4,
        followupsUsed: 0,
        stage: "idle",
        busy: false,
        closed: false,
        crisis: false
    };
    var reduceMotion = !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);

    function byId(id) {
        return document.getElementById(id);
    }

    function readJson(id) {
        var node = byId(id);
        if (!node) return null;
        try {
            return JSON.parse(node.textContent || "null");
        } catch (err) {
            return null;
        }
    }

    function createEl(tag, className, text) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = text;
        return el;
    }

    function safeHref(value) {
        if (!value || typeof value !== "string") return "";
        try {
            var url = new URL(value, window.location.origin);
            return url.protocol === "http:" || url.protocol === "https:" ? url.href : "";
        } catch (err) {
            return "";
        }
    }

    var TAROT_SUITS = {
        wands: {
            label: "Wands",
            icon: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M13.5 2.2c.4 3.1-.5 5.4-2.2 7.1-1.4 1.4-2.3 2.7-2.3 4.5 0 1.6 1.1 2.8 2.6 2.8 1.7 0 2.9-1.3 2.9-3.1 0-1.3-.5-2.5-1.3-3.5 2.8 1.2 4.6 3.5 4.6 6.3 0 3.6-2.7 6.1-6.4 6.1-3.9 0-6.7-2.5-6.7-6.2 0-2.5 1.2-4.6 3.3-6.5 2.1-1.9 3.3-3.8 3.5-6.1.1-.8.8-1.4 1.6-1.4.2 0 .3 0 .4 0z"/></svg>'
        },
        cups: {
            label: "Cups",
            icon: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.4c-.4 0-.7.2-1 .5C8.2 6.2 5.2 9.8 5.2 13c0 3.8 3 6.4 6.8 6.4s6.8-2.6 6.8-6.4c0-3.2-3-6.8-5.8-10.1-.3-.3-.6-.5-1-.5zm0 3.1c1.9 2.4 3.8 4.8 4.5 6.7H7.5c.7-1.9 2.6-4.3 4.5-6.7zM9.4 20.1h5.2v1.5H9.4z"/></svg>'
        },
        swords: {
            label: "Swords",
            icon: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 7.5h9.2c1.1 0 2-.9 2-2s-.9-2-2-2c-.4 0-.8.1-1.1.3l-3.3.3c.9-1.4 2.5-2.3 4.4-2.3 2.9 0 5.2 2.3 5.2 5.2 0 .5-.1 1-.2 1.5h4.3v1.8h-6.2c-.3 1.1-1.3 1.9-2.5 1.9H3zm0 5h13.4c1.1 0 2 .9 2 2s-.9 2-2 2c-.4 0-.8-.1-1.1-.3l-3.3-.3c.9 1.4 2.5 2.3 4.4 2.3 2.9 0 5.2-2.3 5.2-5.2 0-.5-.1-1-.2-1.5H21v-1.8h-4.3c-.3-1.1-1.3-1.9-2.5-1.9H3z"/></svg>'
        },
        pentacles: {
            label: "Pentacles",
            icon: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 19.8l5.4-6.7 3.4 3.9 3-3.4 6.2 6.2H3zm3.1-10.6a2.1 2.1 0 1 1 4.2 0 2.1 2.1 0 0 1-4.2 0zm-1.3 5.2l3-3.5 2.2 2.6-2.8 3.4z"/></svg>'
        }
    };

    function safeEchoCardImage(value) {
        if (!value || typeof value !== "string") return "";
        try {
            var url = new URL(value, window.location.origin);
            if (url.protocol !== "http:" && url.protocol !== "https:") return "";
            if (url.origin !== window.location.origin) return "";
            if (!/(^|\/)assets\/tarot\/m(?:0[0-9]|1[0-9]|2[01])\.webp$/.test(url.pathname)) return "";
            return url.href;
        } catch (err) {
            return "";
        }
    }

    function tarotSuitKey(value) {
        var key = String(value || "").toLowerCase();
        return TAROT_SUITS[key] ? key : "";
    }

    function tarotRankText(value) {
        var key = String(value || "").toLowerCase();
        var roman = {
            ace: "I", "1": "I", "2": "II", "3": "III", "4": "IV", "5": "V",
            "6": "VI", "7": "VII", "8": "VIII", "9": "IX", "10": "X"
        };
        if (roman[key]) return roman[key];
        if (key === "page" || key === "knight" || key === "queen" || key === "king") {
            return key.charAt(0).toUpperCase() + key.slice(1);
        }
        return key ? key.toUpperCase() : "";
    }

    function tarotSuitIcon(key) {
        var node = createEl("span", "echo-card-suit-icon");
        if (TAROT_SUITS[key]) node.innerHTML = TAROT_SUITS[key].icon;
        return node;
    }

    function renderCardFace(target, draw, compact) {
        if (!target) return;
        draw = draw || {};
        target.innerHTML = "";
        target.classList.remove("echo-card-face-art", "echo-card-face-fallback");

        var imageSrc = safeEchoCardImage(draw.image);
        if (imageSrc) {
            target.classList.add("echo-card-face-art");
            var art = createEl("span", "echo-card-art");
            if (draw.orientation === "reversed") art.classList.add("is-reversed");
            var img = document.createElement("img");
            img.src = imageSrc;
            img.alt = draw.name || "Tarot card";
            img.loading = "lazy";
            img.decoding = "async";
            img.width = 300;
            img.height = 514;
            art.appendChild(img);
            target.appendChild(art);

            if (!compact) {
                var labels = createEl("span", "echo-card-front-labels");
                labels.appendChild(createEl("span", "echo-card-front-star", "✶"));
                labels.appendChild(createEl("span", "echo-card-front-position", draw.position_label || ""));
                labels.appendChild(createEl("span", "echo-card-front-name", draw.name || ""));
                labels.appendChild(createEl("span", "echo-card-front-orientation", draw.orientation_label || ""));
                target.appendChild(labels);
            }
            return;
        }

        target.classList.add("echo-card-face-fallback");
        var suitKey = tarotSuitKey(draw.suit);
        var fallback = createEl("span", "echo-card-front-fallback");
        if (draw.orientation === "reversed") fallback.classList.add("is-reversed");
        fallback.setAttribute("data-suit", suitKey || "unknown");
        fallback.setAttribute("data-rank", String(draw.rank || "").toLowerCase());
        fallback.setAttribute("data-card-id", draw.id || "");
        fallback.appendChild(createEl("span", "echo-card-fallback-rank", tarotRankText(draw.rank)));
        fallback.appendChild(tarotSuitIcon(suitKey));
        fallback.appendChild(createEl("span", "echo-card-fallback-name", draw.name || ""));
        fallback.appendChild(createEl("span", "echo-card-fallback-suit", TAROT_SUITS[suitKey] ? TAROT_SUITS[suitKey].label : ""));
        target.appendChild(fallback);
    }

    function bind() {
        allscentedEnsureComposer();
        if (els.bound) return;
        els.section = byId("ai-chat-section");
        els.summarySection = byId("ai-summary-section");
        els.bubbles = byId("ai-chat-bubbles");
        els.options = byId("ai-chat-options");
        els.composer = byId("ai-chat-composer");
        els.input = byId("ai-chat-input");
        els.send = byId("ai-chat-send");
        els.restart = byId("ai-chat-restart");
        els.status = byId("ai-chat-status");
        els.headerAvatar = byId("ai-chat-avatar");
        els.headerName = byId("ai-chat-name");
        els.headerRole = byId("ai-chat-role");
        els.progress = byId("ai-chat-progress");
        els.summaryCard = byId("ai-summary-card");

        if (els.send) els.send.addEventListener("click", submitInput);
        if (els.restart) els.restart.addEventListener("click", function () {
            if (state.active) reset();
        });
        if (els.input) {
            els.input.addEventListener("keydown", onComposerKeyDown);
            els.input.addEventListener("input", autoGrowInput);
        }
        els.bound = true;
    }

    function scrollBottom() {
        if (els.bubbles) els.bubbles.scrollTop = els.bubbles.scrollHeight;
    }

    function scrollToChat() {
        if (els.section && els.section.scrollIntoView) {
            els.section.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
        }
    }

    function clearOptions() {
        if (els.options) els.options.innerHTML = "";
    }

    function disableOptions() {
        if (!els.options) return;
        var buttons = els.options.querySelectorAll("button, input");
        for (var i = 0; i < buttons.length; i++) buttons[i].disabled = true;
    }

    function intro(key, fallback) {
        return state.config && state.config.intro && state.config.intro[key]
            ? state.config.intro[key]
            : fallback;
    }

    function autoGrowInput() {
        if (!els.input) return;
        els.input.style.height = "auto";
        var next = Math.min(els.input.scrollHeight || 44, 120);
        els.input.style.height = next + "px";
    }

    function setComposerEnabled(enabled) {
        var on = enabled !== false;
        if (els.composer) els.composer.classList.toggle("is-busy", !on);
        if (els.input) {
            els.input.disabled = !on;
            els.input.readOnly = !on;
            if (on) els.input.removeAttribute("aria-disabled");
            else els.input.setAttribute("aria-disabled", "true");
        }
        if (els.send) els.send.disabled = !on;
    }

    function setComposerPlaceholder(text) {
        if (!els.input) return;
        els.input.placeholder = text || intro("free_placeholder", "Or write your question in one sentence");
    }

    function onComposerKeyDown(event) {
        if (!state.active) return;
        if (event.key !== "Enter" && event.keyCode !== 13) return;
        if (event.shiftKey) return;
        if (event.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        submitInput();
    }

    function setHeader() {
        var persona = state.persona || {};
        if (els.headerName) els.headerName.textContent = persona.name || "Echo";
        if (els.headerRole) els.headerRole.textContent = persona.role || "Tarot reflection · Ritual";
        if (!els.headerAvatar) return;
        els.headerAvatar.innerHTML = "";
        if (persona.avatar) {
            var img = document.createElement("img");
            img.src = persona.avatar;
            img.alt = "";
            els.headerAvatar.appendChild(img);
        } else {
            var icon = createEl("span", "material-symbols-outlined", persona.icon || "auto_awesome");
            els.headerAvatar.appendChild(icon);
        }
    }

    function updateProgress() {
        if (!els.progress) return;
        if (state.crisis) {
            els.progress.textContent = "Paused for now";
            els.progress.setAttribute("aria-label", "Paused for now");
            return;
        }
        if (state.closed) {
            els.progress.textContent = "Reading complete";
            els.progress.setAttribute("aria-label", "Reading complete");
            return;
        }
        if (state.drawn < 1) {
            els.progress.textContent = "Choose a card";
            els.progress.setAttribute("aria-label", "Choose a card");
            return;
        }
        var template = intro("progress", "Card {drawn} of {max}");
        var label = String(template)
            .split("{drawn}").join(String(state.drawn))
            .split("{max}").join(String(state.maxRounds));
        els.progress.textContent = label;
        els.progress.setAttribute("aria-label", label);
    }

    function renderUser(text) {
        var row = createEl("div", "ai-chat-row ai-chat-row-user");
        row.appendChild(createEl("div", "ai-chat-bubble ai-chat-bubble-user", text));
        if (els.bubbles) els.bubbles.appendChild(row);
        scrollBottom();
    }

    function addSystemMessage(text, className) {
        var row = createEl("div", "ai-chat-row ai-chat-row-ai");
        var bubble = createEl("div", "ai-chat-bubble ai-chat-bubble-ai" + (className ? " " + className : ""));
        bubble.appendChild(createEl("div", "ai-chat-bubble-text", text));
        row.appendChild(bubble);
        if (els.bubbles) els.bubbles.appendChild(row);
        scrollBottom();
        return bubble;
    }

    function typeInto(body, text, speed) {
        return new Promise(function (resolve) {
            var chars = Array.from(String(text || ""));
            var ms = parseInt(speed, 10);
            if (isNaN(ms)) ms = 18;
            ms = Math.min(25, Math.max(15, ms));
            if (reduceMotion || chars.length === 0) {
                body.textContent = String(text || "");
                scrollBottom();
                resolve();
                return;
            }
            var index = 0;
            var timer = setInterval(function () {
                index += 1;
                body.textContent = chars.slice(0, index).join("");
                scrollBottom();
                if (index >= chars.length) {
                    clearInterval(timer);
                    resolve();
                }
            }, ms);
        });
    }

    function typeMessage(text) {
        var row = createEl("div", "ai-chat-row ai-chat-row-ai");
        var bubble = createEl("div", "ai-chat-bubble ai-chat-bubble-ai");
        var body = createEl("div", "ai-chat-bubble-text");
        bubble.appendChild(body);
        row.appendChild(bubble);
        if (els.bubbles) els.bubbles.appendChild(row);
        scrollBottom();
        return typeInto(body, text, intro("type_ms", 18));
    }

    function typeSegments(segments) {
        if (!segments || !segments.length) return Promise.resolve();
        var row = createEl("div", "ai-chat-row ai-chat-row-ai");
        var bubble = createEl("div", "ai-chat-bubble ai-chat-bubble-ai echo-followup");
        bubble.appendChild(createEl("span", "echo-followup-label", intro("followup_label", "Follow-up")));
        var body = createEl("div", "echo-followup-body");
        bubble.appendChild(body);
        row.appendChild(bubble);
        if (els.bubbles) els.bubbles.appendChild(row);
        scrollBottom();
        return segments.reduce(function (chain, segment) {
            return chain.then(function () {
                var p = createEl("p", "echo-followup-p");
                body.appendChild(p);
                return typeInto(p, segment, intro("type_ms", 18));
            });
        }, Promise.resolve());
    }

    function ajax(action, params) {
        var cfg = window.allscented_public || {};
        if (!cfg.ajax_url) {
            return Promise.reject(new Error("The reading service is unavailable on this preview."));
        }
        var body = new URLSearchParams();
        body.append("action", action);
        body.append("nonce", cfg.nonce || "");
        Object.keys(params || {}).forEach(function (key) {
            body.append(key, params[key] === undefined || params[key] === null ? "" : String(params[key]));
        });
        return fetch(cfg.ajax_url, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: body.toString()
        }).then(function (response) {
            return response.text().then(function (raw) {
                var json = null;
                try { json = JSON.parse(raw); } catch (err) { json = null; }
                if (json && json.success && json.data) return json.data;
                var data = json && json.data ? json.data : {};
                var error = new Error(data.message || "The reading service did not respond.");
                error.code = data.code || ("http_" + response.status);
                throw error;
            });
        });
    }

    function showCrisis(payload) {
        state.crisis = true;
        state.busy = false;
        state.stage = "closed";
        clearOptions();
        setComposerEnabled(false);
        updateProgress();
        var safety = (state.config && state.config.safety) || {};
        var copy = (payload && (payload.copy_en || payload.copy)) || safety.copy_en || safety.copy || "";
        var hotlineText = (payload && payload.hotline_text_en) || safety.hotline_text_en || "";
        if (!hotlineText) {
            var region = (payload && payload.region) || safety.region || "cn";
            var hotlines = (payload && payload.hotlines) || safety.hotlines || { cn: "400-161-9995", na: "988" };
            hotlineText = region === "na"
                ? "You can call or text " + hotlines.na + " (North America) right now."
                : "You can call " + hotlines.cn + " (mainland China) right now.";
        }
        var card = createEl("div", "echo-crisis-card");
        card.setAttribute("role", "alert");
        card.appendChild(createEl("span", "echo-crisis-eyebrow", "Pause here"));
        card.appendChild(createEl("p", "echo-crisis-copy", copy));
        card.appendChild(createEl("p", "echo-crisis-hotline", hotlineText));
        if (els.bubbles) els.bubbles.appendChild(card);
        scrollBottom();
    }

    function renderTopics() {
        if (!els.options || !state.config) return;
        state.stage = "topic";
        state.busy = false;
        clearOptions();
        state.followupsUsed = 0;
        (state.config.topics || []).forEach(function (topic) {
            var button = createEl("button", "ai-chat-option echo-topic-pill", topic.label);
            button.type = "button";
            button.setAttribute("data-topic", topic.id);
            button.addEventListener("click", function () {
                beginReading(topic.id, "", topic.label);
            });
            els.options.appendChild(button);
        });
        var showNow = createEl("button", "ai-chat-option as-advisor-early-option echo-early-close", "Show me scents now");
        showNow.type = "button";
        showNow.addEventListener("click", function () {
            closeReading(true);
        });
        els.options.appendChild(showNow);
        setComposerPlaceholder(intro("free_placeholder", "Or write your question in one sentence"));
        setComposerEnabled(true);
        scrollBottom();
    }

    function beginReading(topicId, freeText, spokenLabel) {
        if (state.busy || state.crisis || state.closed || state.stage === "closed") return;
        state.busy = true;
        state.stage = "intro";
        setComposerEnabled(false);
        disableOptions();
        clearOptions();
        renderUser(spokenLabel || freeText || String(topicId));
        typeMessage(intro("shuffle", "Let me shuffle for you.")).then(function () {
            return ajax("allscented_echo_start", { topic: topicId, text: freeText });
        }).then(function (data) {
            if (data && data.crisis) {
                showCrisis(data);
                return;
            }
            state.token = data.token || "";
            state.topic = data.topic || null;
            state.maxRounds = parseInt(data.max_rounds || 4, 10) || 4;
            state.drawn = 0;
            state.closed = false;
            state.followupsUsed = 0;
            updateProgress();
            return typeMessage(intro("draw_hint", "Choose one of the three card backs.")).then(function () {
                state.busy = false;
                renderDeck(1);
            });
        }).catch(function (error) {
            state.busy = false;
            addSystemMessage("The draw service could not be reached: " + (error.message || "please try again in a moment."), "echo-error");
            clearOptions();
            var retry = createEl("button", "ai-chat-option echo-retry", "Choose a topic again");
            retry.type = "button";
            retry.addEventListener("click", function () {
                state.busy = false;
                state.stage = "topic";
                renderTopics();
            });
            if (els.options) els.options.appendChild(retry);
            setComposerEnabled(true);
        });
    }

    function renderDeck(round) {
        if (!els.bubbles || state.crisis || state.closed) return;
        state.stage = "deck";
        clearOptions();
        setComposerEnabled(false);
        setComposerPlaceholder("Pick a card to continue.");
        var wrapper = createEl("div", "echo-round");
        wrapper.appendChild(createEl("p", "echo-deck-hint", intro("draw_hint", "Choose one of the three card backs.")));
        var deck = createEl("div", "echo-deck");
        deck.setAttribute("role", "group");
        deck.setAttribute("aria-label", "Card backs — choose one");
        for (var i = 0; i < 3; i++) {
            var card = createEl("button", "echo-card");
            card.type = "button";
            card.setAttribute("aria-label", "Card back " + (i + 1));
            card.style.setProperty("--echo-tilt", ((Math.random() * 4) - 2).toFixed(2) + "deg");
            var inner = createEl("span", "echo-card-inner");
            var back = createEl("span", "echo-card-face echo-card-back");
            back.appendChild(createEl("span", "echo-card-star", "✶"));
            back.appendChild(createEl("span", "echo-card-back-line", ""));
            var front = createEl("span", "echo-card-face echo-card-front");
            inner.appendChild(back);
            inner.appendChild(front);
            card.appendChild(inner);
            (function (node) {
                node.addEventListener("click", function () {
                    chooseCard(node, round);
                });
            })(card);
            deck.appendChild(card);
        }
        wrapper.appendChild(deck);
        els.bubbles.appendChild(wrapper);
        scrollBottom();
    }

    function chooseCard(card, round) {
        if (state.busy || state.crisis || state.closed) return;
        state.busy = true;
        var buttons = card.parentNode ? card.parentNode.querySelectorAll(".echo-card") : [];
        for (var i = 0; i < buttons.length; i++) buttons[i].disabled = true;
        card.classList.add("echo-card-selected");

        ajax("allscented_echo_draw", { token: state.token, round: round }).then(function (data) {
            if (data && data.crisis) {
                showCrisis(data);
                return null;
            }
            state.drawn = parseInt(data.drawn_count || (state.drawn + 1), 10);
            state.maxRounds = parseInt(data.max_rounds || state.maxRounds, 10) || state.maxRounds;
            state.followupsUsed = 0;
            var draw = data.draw || {};
            var front = card.querySelector(".echo-card-front");
            if (front) {
                renderCardFace(front, draw, false);
            }
            card.setAttribute("aria-label", (draw.name || "Tarot card") + (draw.orientation_label ? ", " + draw.orientation_label : ""));
            card.classList.add("is-flipped");
            updateProgress();
            var wait = reduceMotion ? 0 : (parseInt(intro("flip_ms", 600), 10) || 600);
            return new Promise(function (resolve) { setTimeout(resolve, wait); }).then(function () {
                return showReading(data.reading || {}, draw);
            }).then(function () {
                if (data.relation && state.drawn >= 2) return showRelation(data.relation);
                return null;
            }).then(function () {
                state.busy = false;
                var suggestions = (data.reading && data.reading.suggestions) || [];
                renderRoundActions(suggestions, false);
                return null;
            });
        }).catch(function (error) {
            state.busy = false;
            card.classList.remove("echo-card-selected");
            for (var j = 0; j < buttons.length; j++) buttons[j].disabled = false;
            addSystemMessage(error.message || "The draw did not complete. Please try again.", "echo-error");
            setComposerEnabled(true);
        });
    }

    function showReading(reading, draw) {
        var row = createEl("div", "ai-chat-row ai-chat-row-ai");
        var bubble = createEl("div", "ai-chat-bubble ai-chat-bubble-ai echo-reading");
        var layout = createEl("div", "echo-reading-layout");
        var thumb = createEl("div", "echo-reading-thumb");
        renderCardFace(thumb, draw, true);
        var main = createEl("div", "echo-reading-main");
        var head = createEl("div", "echo-reading-head");
        head.appendChild(createEl("span", "echo-reading-position", draw.position_label || reading.position_label || ""));
        head.appendChild(createEl("span", "echo-reading-name", (draw.name || "") + (draw.orientation_label ? " · " + draw.orientation_label : "")));
        var body = createEl("div", "echo-reading-text");
        main.appendChild(head);
        main.appendChild(body);
        layout.appendChild(thumb);
        layout.appendChild(main);
        bubble.appendChild(layout);
        row.appendChild(bubble);
        if (els.bubbles) els.bubbles.appendChild(row);
        scrollBottom();
        return typeInto(body, reading.text || "", intro("type_ms", 18));
    }

    function showRelation(relation) {
        var text = relation && relation.paragraphs && relation.paragraphs.length
            ? relation.paragraphs.join("\n\n")
            : (relation && relation.text) || "";
        if (!text) return Promise.resolve();
        var row = createEl("div", "ai-chat-row ai-chat-row-ai");
        var bubble = createEl("div", "ai-chat-bubble ai-chat-bubble-ai echo-relation");
        bubble.appendChild(createEl("span", "echo-relation-label", intro("relation_label", "Relationship between the cards")));
        var body = createEl("div", "echo-relation-text");
        bubble.appendChild(body);
        row.appendChild(bubble);
        if (els.bubbles) els.bubbles.appendChild(row);
        scrollBottom();
        return typeInto(body, text, intro("type_ms", 18));
    }

    function renderRoundActions(suggestions, limitReached, guidance) {
        if (!els.options) return;
        clearOptions();
        state.stage = "reading";
        if (!limitReached) {
            (suggestions || []).slice(0, 3).forEach(function (question) {
                var chip = createEl("button", "ai-chat-option echo-followup-suggestion", question);
                chip.type = "button";
                chip.addEventListener("click", function () {
                    if (state.busy || state.crisis || state.closed) return;
                    sendFollowup(question);
                });
                els.options.appendChild(chip);
            });
        }
        if (state.drawn < state.maxRounds) {
            var deepen = createEl("button", "ai-chat-option echo-deepen", intro("deepen", "Go deeper · draw another card"));
            deepen.type = "button";
            deepen.addEventListener("click", function () {
                if (state.busy || state.crisis || state.closed) return;
                state.stage = "deck";
                setComposerEnabled(false);
                clearOptions();
                renderDeck(state.drawn + 1);
            });
            els.options.appendChild(deepen);
        }
        var showNow = createEl("button", "ai-chat-option as-advisor-early-option echo-early-close", "Show me scents now");
        showNow.type = "button";
        showNow.addEventListener("click", function () {
            closeReading(true);
        });
        els.options.appendChild(showNow);
        var close = createEl("button", "ai-chat-option echo-close", intro("close", "Close the reading here"));
        close.type = "button";
        close.addEventListener("click", closeReading);
        els.options.appendChild(close);

        setComposerPlaceholder(limitReached
            ? "Two follow-ups used. Draw the next card, close the reading, or type a note."
            : "Ask about this card, or type what you are noticing.");
        setComposerEnabled(true);
        if (guidance) addSystemMessage(guidance, "echo-guidance");
        scrollBottom();
    }

    function submitInput() {
        if (!state.active || state.busy || state.crisis) return;
        if (!els.input) return;
        var text = String(els.input.value || "").trim();
        if (!text) {
            els.input.focus();
            return;
        }
        els.input.value = "";
        autoGrowInput();
        if (state.stage === "topic") {
            beginReading("", text, text);
            return;
        }
        if (state.stage === "reading") {
            sendFollowup(text);
            return;
        }
        if (state.stage === "closed") {
            renderUser(text);
            addSystemMessage("This reading is closed. Use \"Draw again\" to start a new one.", "echo-note");
            return;
        }
        els.input.focus();
    }

    function sendFollowup(text) {
        if (state.busy || state.crisis || state.closed || !state.token) return;
        var message = String(text || "").trim();
        if (!message) return;
        state.busy = true;
        setComposerEnabled(false);
        disableOptions();
        clearOptions();
        renderUser(message);
        ajax("allscented_echo_followup", { token: state.token, text: message, round: state.drawn }).then(function (data) {
            if (data && data.crisis) {
                showCrisis(data);
                return null;
            }
            if (data && data.limit_reached) {
                state.busy = false;
                state.followupsUsed = parseInt(data.followups_used || 2, 10);
                renderRoundActions([], true, data.guidance || intro("followup_limit", "You have asked two follow-ups for this card."));
                return null;
            }
            state.followupsUsed = parseInt(data.followups_used || (state.followupsUsed + 1), 10);
            var segments = (data && data.segments && data.segments.length)
                ? data.segments
                : (data && data.text ? [data.text] : []);
            return typeSegments(segments).then(function () {
                state.busy = false;
                var reached = state.followupsUsed >= 2 || !!(data && data.limit_reached);
                renderRoundActions((data && data.suggestions) || [], reached, reached
                    ? intro("followup_limit", "You have asked two follow-ups for this card. Draw the next card when you are ready, or close the reading.")
                    : "");
            });
        }).catch(function (error) {
            state.busy = false;
            addSystemMessage(error.message || "The follow-up did not go through. Please try again.", "echo-error");
            renderRoundActions([], state.followupsUsed >= 2);
        });
    }

    function closeReading(early) {
        if (state.busy || state.crisis || state.closed) return;
        if (!early && !state.token) return;
        state.busy = true;
        state.stage = "closing";
        clearOptions();
        setComposerEnabled(false);
        var payload = { token: state.token || "" };
        if (!state.token) payload.topic = state.topic || "";
        ajax("allscented_echo_close", payload).then(function (data) {
            if (data && data.crisis) {
                showCrisis(data);
                return;
            }
            showClosing(data);
        }).catch(function (error) {
            state.busy = false;
            addSystemMessage(error.message || "The closing did not complete. Please try again.", "echo-error");
            var retry = createEl("button", "ai-chat-option echo-close", intro("close", "Close the reading here"));
            retry.type = "button";
            retry.addEventListener("click", closeReading);
            if (els.options) els.options.appendChild(retry);
            setComposerEnabled(true);
        });
    }

    function whyBlock(card) {
        var wrap = createEl("div", "echo-scent-why-block");
        var rows = [
            ["Why", card.why_notes],
            ["Ritual", card.why_ritual],
            ["Caveat", card.why_caveat]
        ];
        var rendered = false;
        rows.forEach(function (row) {
            if (!row[1]) return;
            var line = createEl("p", "echo-scent-why-line");
            line.appendChild(createEl("span", "echo-scent-why-label", row[0]));
            line.appendChild(createEl("span", "echo-scent-why-text", row[1]));
            wrap.appendChild(line);
            rendered = true;
        });
        if (!rendered && card.why_read) {
            wrap.appendChild(createEl("p", "echo-scent-why", card.why_read));
        }
        return wrap;
    }

    function buildScentCard(card, index) {
        var article = createEl("article", "echo-scent-card");
        if (card.img) {
            var media = createEl("div", "echo-scent-media");
            var img = createEl("img", "");
            img.src = card.img;
            img.alt = card.name || "";
            img.loading = "lazy";
            media.appendChild(img);
            article.appendChild(media);
        }
        var body = createEl("div", "echo-scent-body");
        body.appendChild(createEl("span", "echo-scent-role", index === 0 ? "Primary pick" : "Backup pick"));
        body.appendChild(createEl("h3", "echo-scent-name", card.name || ""));
        if (card.price) body.appendChild(createEl("span", "echo-scent-price", card.price));
        if (card.family || card.notes) {
            body.appendChild(createEl("span", "echo-scent-notes",
                [card.family, card.notes].filter(Boolean).join(" · ")));
        }
        body.appendChild(whyBlock(card));
        if (card.link) {
            var link = createEl("a", "echo-scent-link", "View this scent →");
            link.href = card.link;
            body.appendChild(link);
        }
        article.appendChild(body);
        return article;
    }

    function buildExternalCard(card) {
        var article = createEl("article", "echo-scent-card echo-scent-external");
        var body = createEl("div", "echo-scent-body");
        body.appendChild(createEl("span", "echo-external-badge", "External pick"));
        if (card.brand) body.appendChild(createEl("span", "echo-scent-brand", card.brand));
        body.appendChild(createEl("h3", "echo-scent-name", card.name || ""));
        if (card.retailer) body.appendChild(createEl("span", "echo-scent-retailer", "Sold by " + card.retailer));
        var priceLabel = card.price_label || card.price || "";
        var tier = String(card.tier || "").toLowerCase();
        if (priceLabel || tier === "low" || tier === "mid" || tier === "high") {
            var meta = createEl("div", "echo-scent-meta");
            if (priceLabel) meta.appendChild(createEl("span", "echo-scent-price", priceLabel));
            if (tier === "low" || tier === "mid" || tier === "high") {
                meta.appendChild(createEl("span", "echo-scent-tier echo-scent-tier-" + tier,
                    tier.charAt(0).toUpperCase() + tier.slice(1)));
            }
            body.appendChild(meta);
        }
        if (card.notes) body.appendChild(createEl("span", "echo-scent-notes", card.notes));
        body.appendChild(whyBlock(card));
        if (card.charity && card.charity.program) {
            body.appendChild(createEl("p", "echo-scent-charity", "Supports: " + card.charity.program));
        }
        var href = safeHref(card.url || card.link);
        if (href) {
            var retailer = card.retailer || "the retailer";
            var link = createEl("a", "echo-scent-link", "View at " + retailer + " →");
            link.href = href;
            link.target = "_blank";
            link.rel = card.sponsored ? "noopener noreferrer sponsored" : "noopener noreferrer";
            body.appendChild(link);
        } else {
            body.appendChild(createEl("span", "echo-scent-note", "Check this scent with " + (card.retailer || "an external retailer") + "."));
        }
        article.appendChild(body);
        return article;
    }

    function showClosing(data) {
        state.closed = true;
        state.stage = "closed";
        state.busy = false;
        clearOptions();
        updateProgress();
        setComposerEnabled(true);
        setComposerPlaceholder("This reading is complete. Use \"Draw again\" to start over.");
        if (!els.summaryCard || !els.summarySection) return;
        els.summaryCard.innerHTML = "";
        els.summarySection.style.display = "block";

        var inner = createEl("div", "ai-summary-inner echo-closing");
        var top = createEl("div", "echo-closing-top");
        top.appendChild(createEl("span", "echo-closing-eyebrow", intro("closing_label", "Closing · scent direction")));
        top.appendChild(createEl("h2", "echo-energy-word", data.energy_word || ""));
        if (data.energy_note) top.appendChild(createEl("p", "echo-energy-note", data.energy_note));
        inner.appendChild(top);

        if (data.summary) inner.appendChild(createEl("p", "echo-closing-summary", data.summary));

        inner.appendChild(createEl("p", "echo-scent-section-label", "On-site picks"));
        var grid = createEl("div", "echo-scent-grid");
        (data.cards || []).slice(0, 2).forEach(function (card, index) {
            grid.appendChild(buildScentCard(card, index));
        });
        inner.appendChild(grid);

        var external = Array.isArray(data.external_cards) ? data.external_cards : [];
        if (external.length) {
            inner.appendChild(createEl("p", "echo-scent-section-label", "External picks"));
            inner.appendChild(createEl("p", "echo-scent-section-note",
                "These are outside our shop. We link out neutrally and are not the seller."));
            var externalGrid = createEl("div", "echo-scent-grid echo-scent-grid-external");
            external.forEach(function (card) {
                externalGrid.appendChild(buildExternalCard(card));
            });
            inner.appendChild(externalGrid);
        }

        var sovereignty = data.sovereignty_text || data.sovereignty_line;
        if (sovereignty) inner.appendChild(createEl("p", "echo-sovereignty", sovereignty));

        var actions = createEl("div", "ai-summary-actions");
        var restart = createEl("button", "ai-start-over echo-restart", "Draw again");
        restart.type = "button";
        restart.addEventListener("click", function () {
            reset();
        });
        actions.appendChild(restart);
        inner.appendChild(actions);

        els.summaryCard.appendChild(inner);
        if (els.summarySection.scrollIntoView) {
            els.summarySection.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
        }
    }

    function leave() {
        state.active = false;
    }

    function start() {
        bind();
        if (!els.bubbles) return;
        state.config = readJson("echo-public-config") || {};
        var defaults = readJson("ai-engine-defaults") || {};
        state.persona = defaults.echo || null;
        if (!state.config.topics || !state.config.topics.length) {
            addSystemMessage("The reading content did not load. Please refresh the page and try again.", "echo-error");
            if (els.section) els.section.style.display = "block";
            return;
        }
        state.active = true;
        state.token = "";
        state.topic = null;
        state.drawn = 0;
        state.maxRounds = parseInt(state.config.max_rounds || 4, 10) || 4;
        state.followupsUsed = 0;
        state.stage = "idle";
        state.busy = true;
        state.closed = false;
        state.crisis = false;

        els.bubbles.innerHTML = "";
        clearOptions();
        if (els.input) els.input.value = "";
        if (els.summaryCard) els.summaryCard.innerHTML = "";
        if (els.summarySection) els.summarySection.style.display = "none";
        if (els.section) els.section.style.display = "block";
        setHeader();
        updateProgress();
        setComposerEnabled(false);
        scrollToChat();

        typeMessage(intro("greeting", "I am Echo. Pick a topic, or write your question. Then draw one card from the three backs.")).then(function () {
            state.busy = false;
            renderTopics();
        });
    }

    function reset() {
        state.active = false;
        state.config = null;
        state.persona = null;
        state.token = "";
        state.topic = null;
        state.drawn = 0;
        state.maxRounds = 4;
        state.followupsUsed = 0;
        state.stage = "idle";
        state.busy = false;
        state.closed = false;
        state.crisis = false;
        if (els.bubbles) els.bubbles.innerHTML = "";
        clearOptions();
        if (els.input) els.input.value = "";
        if (els.summaryCard) els.summaryCard.innerHTML = "";
        if (els.section) els.section.style.display = "none";
        if (els.summarySection) els.summarySection.style.display = "none";
        if (els.progress) els.progress.textContent = "";
        allscentedTogglePersonaPicker(true);
        var cards = document.querySelector(".char-cards-grid");
        if (cards && cards.scrollIntoView) {
            cards.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
        }
    }

    function isActive() {
        return state.active;
    }

    return {
        bind: bind,
        start: start,
        leave: leave,
        reset: reset,
        isActive: isActive
    };
})();
window.startChat = function (personaId, options) {
    if (personaId === 'echo') {
        EchoRitual.start();
        return;
    }
    EchoRitual.leave();
    AIChatEngine.init(personaId, options);
};

window.resetChat = function () {
    if (EchoRitual.isActive()) {
        EchoRitual.reset();
        return;
    }
    AIChatEngine.reset();
};

document.addEventListener('DOMContentLoaded', function () {
    AIChatEngine.bind();
    EchoRitual.bind();
});
