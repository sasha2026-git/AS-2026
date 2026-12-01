/**
 * AllScented advisor chat: hybrid pills + free input.
 *
 * The guided engine in allscented.js remains the fallback. If the advisor
 * endpoint is unavailable or the page was built without configuration, this
 * file hands the same persona click back to that engine.
 */
(function () {
    'use strict';

    if (window.__allscentedAdvisorBooted) {
        return;
    }
    window.__allscentedAdvisorBooted = true;

    var cfg = window.allscentedAdvisor || null;
    var originalStart = window.startChat;
    var originalReset = window.resetChat;
    var SESSION_REUSE_MS = 25 * 60 * 1000;
    var els = {};
    var state = {
        persona: null,
        session: null,
        sessionStartedAt: 0,
        sessionPersona: null,
        busy: false,
        fallback: false,
        serial: 0,
        controller: null
    };

    function byId(id) {
        return document.getElementById(id);
    }

    function readJson(id) {
        var node = byId(id);
        if (!node) {
            return null;
        }
        try {
            return JSON.parse(node.textContent || 'null');
        } catch (err) {
            return null;
        }
    }

    function bind() {
        els.section = byId('ai-chat-section');
        els.bubbles = byId('ai-chat-bubbles');
        els.options = byId('ai-chat-options');
        els.avatar = byId('ai-chat-avatar');
        els.name = byId('ai-chat-name');
        els.role = byId('ai-chat-role');
        els.progress = byId('ai-chat-progress');
        els.summarySection = byId('ai-summary-section');
        els.summaryCard = byId('ai-summary-card');
        els.composer = byId('ai-chat-composer');
        els.input = byId('ai-chat-input');
        els.send = byId('ai-chat-send');
        els.restart = byId('ai-chat-restart');
        els.status = byId('ai-chat-status');

        if (els.send) {
            els.send.addEventListener('click', sendFromInput);
        }
        if (els.restart) {
            els.restart.addEventListener('click', restart);
        }
        if (els.input) {
            els.input.addEventListener('keydown', onKeyDown);
            els.input.addEventListener('input', autoGrow);
        }
        document.addEventListener('keydown', onEscape);
        hydrateStrings();
        applyStrings();
    }

    function hydrateStrings() {
        if (!cfg || !cfg.strings) {
            return;
        }
        var section = els.section || byId('ai-chat-section');
        if (!section) {
            return;
        }
        var rateLimited = section.getAttribute('data-rate-limited');
        if (rateLimited) {
            cfg.strings.rate_limited = rateLimited;
        }
        var stepLabel = section.getAttribute('data-step-label');
        if (stepLabel) {
            cfg.strings.step_label = stepLabel;
        }
    }

    function applyStrings() {
        if (!cfg || !cfg.strings) {
            return;
        }
        if (els.input) {
            els.input.placeholder = cfg.strings.placeholder || 'Type a message…';
        }
        if (els.send) {
            els.send.textContent = cfg.strings.send || 'Send';
        }
        if (els.restart) {
            els.restart.textContent = cfg.strings.restart || 'Start over';
        }
    }

    function install() {
        if (!cfg) {
            return;
        }
        hydrateStrings();
        if (!cfg.enabled || typeof originalStart !== 'function') {
            return;
        }
        bind();
        if (!els.bubbles || !els.section) {
            return;
        }
        window.startChat = function (personaId) {
            start(personaId);
        };
    }

    function start(personaId) {
        var persona = cfg && cfg.personas ? cfg.personas[personaId] : null;
        if (!persona) {
            if (typeof originalStart === 'function') {
                originalStart(personaId);
            }
            return;
        }

        var reuseSession = sessionUsable(personaId);
        state.persona = personaId;
        state.busy = true;
        state.fallback = false;
        state.serial += 1;
        var serial = state.serial;

        clearPanel();
        setHeader(personaId, persona);
        setProgress('');
        showSection();
        if (els.composer) {
            els.composer.hidden = false;
            els.composer.style.display = '';
        }
        setStatus('');
        addAiMessage(persona.greeting || '');
        renderOptions(persona.options || [], !reuseSession);
        setComposerEnabled(reuseSession);

        if (reuseSession) {
            renderOptions(persona.options || [], false);
            setComposerEnabled(true);
            state.busy = false;
            return;
        }

        state.session = null;

        post('session', { persona: personaId, consent_version: cfg.consent || '2026-12-01' })
            .then(function (res) {
                return readResponse(res);
            })
            .then(function (data) {
                if (serial !== state.serial) {
                    return;
                }
                if (!data || !data.session_uuid || !data.token) {
                    throw new Error('session');
                }
                state.session = {
                    uuid: data.session_uuid,
                    token: data.token,
                    expiresAt: data.expires_at ? Number(data.expires_at) : Math.floor(Date.now() / 1000) + 1500
                };
                state.sessionStartedAt = Date.now();
                state.sessionPersona = personaId;
                state.busy = false;
                setProgress('');
                renderOptions(data.options || persona.options || [], false);
                setComposerEnabled(true);
            })
            .catch(function (err) {
                if (serial !== state.serial) {
                    return;
                }
                if (err && err.code === 'aborted') {
                    handleCancelled();
                    return;
                }
                fallbackToGuided(personaId, reasonFromError(err));
            });
    }

    function sessionUsable(personaId) {
        if (!state.session || !state.session.uuid || !state.session.token) {
            return false;
        }
        if (state.sessionPersona !== personaId) {
            return false;
        }
        if (!state.sessionStartedAt || Date.now() - state.sessionStartedAt >= SESSION_REUSE_MS) {
            return false;
        }
        if (state.session.expiresAt && state.session.expiresAt <= Math.floor(Date.now() / 1000) + 5) {
            return false;
        }
        return true;
    }

    function forgetSession() {
        state.session = null;
        state.sessionStartedAt = 0;
        state.sessionPersona = null;
    }

    function isSessionEndingCode(code) {
        return code === 'turn_limit' || code === 'budget_exhausted' || code === 'session_expired';
    }

    function restart() {
        if (state.fallback) {
            if (state.persona && typeof originalStart === 'function') {
                originalStart(state.persona);
            }
            return;
        }
        if (state.persona) {
            start(state.persona);
        }
    }

    function sendFromInput() {
        if (!els.input) {
            return;
        }
        sendMessage(els.input.value);
    }

    function sendMessage(raw) {
        var text = String(raw || '').replace(/^\s+|\s+$/g, '');
        if (text === '' || state.busy || !state.session) {
            return;
        }
        if (byteLength(text) > 1000) {
            setStatus((cfg.strings && cfg.strings.long) || 'That message is a little long.');
            return;
        }

        var serial = state.serial;
        state.busy = true;
        addUserMessage(text);
        if (els.input) {
            els.input.value = '';
            autoGrow();
        }
        renderOptions([], false);
        setComposerEnabled(false);
        setStatus('');
        showTyping();

        post('chat', {
            session_uuid: state.session.uuid,
            token: state.session.token,
            request_id: uuid(),
            message: text
        })
            .then(function (res) {
                return readResponse(res, true);
            })
            .then(function (data) {
                if (serial !== state.serial) {
                    return;
                }
                removeTyping();
                if (!data) {
                    throw new Error('empty');
                }
                if (isSessionEndingCode(data.code)) {
                    forgetSession();
                }
                if (data.code === 'session_expired' || data.code === 'rate_limited' || data.code === 'advisor_unavailable') {
                    fallbackToGuided(state.persona, data.code);
                    return;
                }
                if (data.reply) {
                    addAiMessage(data.reply);
                }
                if (Array.isArray(data.products) && data.products.length) {
                    renderProducts(data.products);
                }
                var done = data.done === true || data.rounds_left === 0;
                if (done) {
                    forgetSession();
                }
                renderOptions(data.options || [], false);
                if (done) {
                    disableComposer();
                } else {
                    setComposerEnabled(true);
                }
                state.busy = false;
                setProgressFromLeft(data.rounds_left);
            })
            .catch(function (err) {
                if (serial !== state.serial) {
                    return;
                }
                removeTyping();
                state.busy = false;
                state.controller = null;
                if (err && err.code === 'aborted') {
                    handleCancelled();
                    return;
                }
                fallbackToGuided(state.persona, reasonFromError(err));
            });
    }

    function post(path, body) {
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var timedOut = false;
        var timer = null;
        if (controller) {
            state.controller = controller;
            timer = setTimeout(function () {
                timedOut = true;
                controller.abort();
            }, 30000);
        }

        var options = {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': cfg.nonce
            },
            body: JSON.stringify(body)
        };
        if (controller) {
            options.signal = controller.signal;
        }

        return fetch(cfg.restUrl + path, options).then(function (res) {
            if (timer) {
                clearTimeout(timer);
            }
            if (state.controller === controller) {
                state.controller = null;
            }
            return res;
        }, function (err) {
            if (timer) {
                clearTimeout(timer);
            }
            if (state.controller === controller) {
                state.controller = null;
            }
            if (timedOut) {
                var timeout = new Error('timeout');
                timeout.code = 'timeout';
                throw timeout;
            }
            if (controller && controller.signal.aborted) {
                var aborted = new Error('aborted');
                aborted.code = 'aborted';
                throw aborted;
            }
            throw err;
        });
    }

    function readResponse(res, keepServerReply) {
        return res.json().catch(function () {
            return null;
        }).then(function (data) {
            if (res.status === 403) {
                var forbidden = new Error('forbidden');
                forbidden.code = data && data.code ? data.code : 'forbidden';
                throw forbidden;
            }
            if (res.status === 429) {
                var limited = new Error('rate_limited');
                limited.code = data && data.code ? data.code : 'rate_limited';
                throw limited;
            }
            if (!res.ok) {
                if (keepServerReply && data && data.reply) {
                    return data;
                }
                var failed = new Error('http');
                failed.code = data && data.code ? data.code : 'http';
                throw failed;
            }
            return data;
        });
    }

    function reasonFromError(err) {
        var code = err && err.code ? String(err.code) : '';
        if (code === 'session_expired' || code === 'rate_limited' || code === 'advisor_unavailable' || code === 'timeout') {
            return code;
        }
        return '';
    }

    function fallbackNotice(reason) {
        var offline = cfg && cfg.strings && cfg.strings.offline
            ? cfg.strings.offline
            : 'Live advisor is offline — you\'re now in guided mode.';
        var lines = [];
        if (reason === 'session_expired') {
            lines.push('Session timed out — restarting. Your previous messages stay visible.');
        } else if (reason === 'advisor_unavailable') {
            lines.push((cfg && cfg.strings && cfg.strings.neutral_unavailable) || 'Live advisor is temporarily unavailable.');
        } else if (reason === 'rate_limited') {
            lines.push((cfg && cfg.strings && cfg.strings.rate_limited) || 'Too many attempts, switching to guided mode for now.');
        } else if (reason === 'timeout') {
            lines.push('Still thinking? The live advisor timed out — switching to guided mode.');
        }
        lines.push(offline);
        lines.push('Free typing is available when the live advisor is online.');
        return lines.join('\n');
    }

    function fallbackToGuided(personaId, reason) {
        if (state.fallback) {
            return;
        }
        if (reason === 'session_expired') {
            forgetSession();
        }
        state.fallback = true;
        state.serial += 1;
        state.busy = false;
        state.controller = null;
        if (els.composer) {
            els.composer.hidden = true;
            els.composer.style.display = 'none';
        }
        addSystemMessage(fallbackNotice(reason));
        window.startChat = originalStart;
        window.resetChat = originalReset;
        if (typeof originalStart === 'function') {
            originalStart(personaId, { preserveBubbles: true });
        }
    }

    function handleCancelled() {
        removeTyping();
        state.busy = false;
        state.controller = null;
        setStatus('Cancelled');
        if (state.session) {
            setComposerEnabled(true);
        }
    }

    function clearPanel() {
        if (els.bubbles) {
            els.bubbles.innerHTML = '';
        }
        if (els.options) {
            els.options.innerHTML = '';
        }
        if (els.summaryCard) {
            els.summaryCard.innerHTML = '';
        }
        if (els.summarySection) {
            els.summarySection.style.display = 'none';
        }
    }

    function showSection() {
        if (!els.section) {
            return;
        }
        els.section.style.display = 'block';
        if (els.section.scrollIntoView) {
            els.section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function setHeader(personaId, persona) {
        if (els.name) {
            els.name.textContent = persona.name || 'Advisor';
        }
        if (els.role) {
            els.role.textContent = persona.role || '';
        }
        if (!els.avatar) {
            return;
        }
        els.avatar.innerHTML = '';
        var defaults = readJson('ai-engine-defaults') || {};
        var visual = defaults[personaId] || {};
        if (visual.avatar) {
            var img = document.createElement('img');
            img.src = visual.avatar;
            img.alt = '';
            els.avatar.appendChild(img);
            return;
        }
        var icon = document.createElement('span');
        icon.className = 'material-symbols-outlined';
        icon.textContent = visual.icon || { luna: 'spa', echo: 'auto_awesome', sage: 'business_center' }[personaId] || 'chat';
        els.avatar.appendChild(icon);
    }

    function setProgress(text) {
        if (!els.progress) {
            return;
        }
        els.progress.textContent = text || '';
        els.progress.setAttribute('aria-label', text || '');
    }

    function setProgressFromLeft(left) {
        if (typeof left !== 'number') {
            return;
        }
        if (left <= 0) {
            setProgress('Session complete');
            return;
        }
        var max = cfg && cfg.maxRounds ? cfg.maxRounds : 12;
        var used = Math.max(0, max - left);
        setProgress('Round ' + used + '/' + max);
    }

    function addAiMessage(text) {
        if (!els.bubbles) {
            return;
        }
        var row = document.createElement('div');
        row.className = 'ai-chat-row ai-chat-row-ai';
        var bubble = document.createElement('div');
        bubble.className = 'ai-chat-bubble ai-chat-bubble-ai as-advisor-bubble';
        var body = document.createElement('div');
        body.className = 'ai-chat-bubble-text';
        body.textContent = text;
        bubble.appendChild(body);
        row.appendChild(bubble);
        els.bubbles.appendChild(row);
        scrollBottom();
    }

    function addUserMessage(text) {
        if (!els.bubbles) {
            return;
        }
        var row = document.createElement('div');
        row.className = 'ai-chat-row ai-chat-row-user';
        var bubble = document.createElement('div');
        bubble.className = 'ai-chat-bubble ai-chat-bubble-user';
        bubble.textContent = text;
        row.appendChild(bubble);
        els.bubbles.appendChild(row);
        scrollBottom();
    }

    function addSystemMessage(text) {
        if (!els.bubbles || !text) {
            return;
        }
        var row = document.createElement('div');
        row.className = 'ai-chat-row ai-chat-row-ai';
        var bubble = document.createElement('div');
        bubble.className = 'ai-chat-bubble ai-chat-bubble-ai as-advisor-system';
        bubble.textContent = text;
        row.appendChild(bubble);
        els.bubbles.appendChild(row);
        scrollBottom();
    }

    function renderOptions(options, disabled) {
        if (!els.options) {
            return;
        }
        els.options.innerHTML = '';
        if (!Array.isArray(options) || !options.length) {
            return;
        }
        options.slice(0, 4).forEach(function (option) {
            if (!option || !option.label) {
                return;
            }
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'ai-chat-option';
            button.textContent = option.label;
            button.disabled = !!disabled;
            button.addEventListener('click', function () {
                sendMessage(option.label);
            });
            els.options.appendChild(button);
        });
    }

    function renderProducts(products) {
        if (!els.bubbles || !Array.isArray(products) || !products.length) {
            return;
        }
        var row = document.createElement('div');
        row.className = 'ai-chat-row ai-chat-row-ai';
        var wrap = document.createElement('div');
        wrap.className = 'as-advisor-products';
        products.slice(0, 3).forEach(function (product) {
            if (!product || !product.name) {
                return;
            }
            var href = safeHref(product.link);
            var item = document.createElement(href ? 'a' : 'span');
            item.className = 'as-advisor-product';
            item.textContent = product.name;
            if (href) {
                item.href = href;
                item.target = '_blank';
                item.rel = 'noopener noreferrer';
            }
            wrap.appendChild(item);
        });
        row.appendChild(wrap);
        els.bubbles.appendChild(row);
        scrollBottom();
    }

    function safeHref(value) {
        if (!value || typeof value !== 'string') {
            return '';
        }
        try {
            var url = new URL(value, window.location.origin);
            return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
        } catch (err) {
            return '';
        }
    }

    function showTyping() {
        if (!els.bubbles) {
            return;
        }
        var row = document.createElement('div');
        row.className = 'ai-chat-row ai-chat-row-ai as-advisor-typing-row';
        row.id = 'as-advisor-typing';
        var bubble = document.createElement('div');
        bubble.className = 'ai-chat-bubble ai-chat-bubble-ai as-advisor-typing';
        bubble.setAttribute('aria-label', (cfg.strings && cfg.strings.thinking) || 'Thinking');
        var dots = document.createElement('span');
        dots.className = 'as-advisor-dots';
        dots.setAttribute('aria-hidden', 'true');
        for (var i = 0; i < 3; i++) {
            dots.appendChild(document.createElement('span'));
        }
        bubble.appendChild(dots);
        row.appendChild(bubble);
        els.bubbles.appendChild(row);
        scrollBottom();
    }

    function removeTyping() {
        var row = byId('as-advisor-typing');
        if (row && row.parentNode) {
            row.parentNode.removeChild(row);
        }
    }

    function setComposerEnabled(enabled) {
        var restoreFocus = !!(enabled && els.composer && els.composer.contains(document.activeElement));
        if (els.input) {
            els.input.readOnly = !enabled;
            els.input.setAttribute('aria-disabled', enabled ? 'false' : 'true');
        }
        if (els.send) {
            els.send.disabled = !enabled;
        }
        if (els.composer) {
            els.composer.classList.toggle('is-busy', !enabled);
        }
        if (restoreFocus && els.input && els.input.focus) {
            els.input.focus();
        }
    }

    function disableComposer() {
        setComposerEnabled(false);
        if (els.restart) {
            els.restart.disabled = false;
        }
    }

    function setStatus(text) {
        if (els.status) {
            els.status.textContent = text || '';
        }
    }

    function onKeyDown(event) {
        if (event.key !== 'Enter' || event.shiftKey) {
            return;
        }
        if (els.input && els.input.readOnly) {
            return;
        }
        if (event.isComposing || event.keyCode === 229) {
            return;
        }
        event.preventDefault();
        sendFromInput();
    }

    function onEscape(event) {
        if (event.key !== 'Escape' || !state.controller) {
            return;
        }
        state.controller.abort();
    }

    function autoGrow() {
        if (!els.input) {
            return;
        }
        els.input.style.height = 'auto';
        els.input.style.height = Math.min(els.input.scrollHeight || 42, 120) + 'px';
    }

    function scrollBottom() {
        if (els.bubbles) {
            els.bubbles.scrollTop = els.bubbles.scrollHeight;
        }
    }

    function byteLength(text) {
        try {
            return new TextEncoder().encode(text).length;
        } catch (err) {
            return encodeURIComponent(text).replace(/%[A-F0-9]{2}/g, 'x').length;
        }
    }

    function uuid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        var bytes = new Uint8Array(16);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(bytes);
        } else {
            for (var i = 0; i < 16; i++) {
                bytes[i] = Math.floor(Math.random() * 256);
            }
        }
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        var hex = [];
        for (var j = 0; j < 16; j++) {
            hex.push((bytes[j] + 0x100).toString(16).slice(1));
        }
        return hex.slice(0, 4).join('') + '-' + hex.slice(4, 6).join('') + '-' +
            hex.slice(6, 8).join('') + '-' + hex.slice(8, 10).join('') + '-' +
            hex.slice(10, 16).join('');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', install);
    } else {
        install();
    }
})();
