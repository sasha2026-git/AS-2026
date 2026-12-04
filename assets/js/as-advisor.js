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
    var REQUEST_TIMEOUT_MS = 60000;
    var EARLY_LABEL = 'Just show me scents';
    var els = {};
    var state = {
        persona: null,
        session: null,
        sessionStartedAt: 0,
        sessionPersona: null,
        busy: false,
        fallback: false,
        serial: 0,
        controller: null,
        tarotTimer: 0,
        tarotRenderedId: '',
        tarotDialog: null,
        round: 0,
        postReco: false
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

    function genericReply() {
        return (cfg && cfg.strings && cfg.strings.generic_error) ||
            'I lost the thread for a moment. Could you send that once more?';
    }

    function safeWarn(code, detail) {
        try {
            console.warn('[allscented-advisor] ' + code, detail || '');
        } catch (err) {
            return;
        }
    }

    function looksLikeJsonEnvelope(value) {
        if (typeof value !== 'string') {
            return false;
        }
        var text = value.replace(/^\s+/, '');
        if (!text) {
            return false;
        }
        var first = text.charAt(0);
        if (first === '{' || first === '[') {
            return true;
        }
        if (text.slice(0, 3) === '```') {
            return true;
        }
        return /"reply"\s*:/.test(value);
    }

    function extractJsonContainer(text, open, close) {
        var start = text.indexOf(open);
        if (start < 0) {
            return '';
        }
        var depth = 0;
        var inString = false;
        var escaped = false;
        for (var i = start; i < text.length; i++) {
            var ch = text.charAt(i);
            if (inString) {
                if (escaped) {
                    escaped = false;
                } else if (ch === '\\') {
                    escaped = true;
                } else if (ch === '"') {
                    inString = false;
                }
                continue;
            }
            if (ch === '"') {
                inString = true;
            } else if (ch === open) {
                depth += 1;
            } else if (ch === close) {
                depth -= 1;
                if (depth === 0) {
                    return text.slice(start, i + 1);
                }
            }
        }
        return text.slice(start);
    }

    function escapeJsonControlChars(text) {
        var out = '';
        var inString = false;
        var escaped = false;
        for (var i = 0; i < text.length; i++) {
            var ch = text.charAt(i);
            if (!inString) {
                out += ch;
                if (ch === '"') {
                    inString = true;
                }
                continue;
            }
            if (escaped) {
                if (ch === '\n') {
                    out += 'n';
                } else if (ch === '\r') {
                    out += 'r';
                } else if (ch === '\t') {
                    out += 't';
                } else {
                    out += ch;
                }
                escaped = false;
                continue;
            }
            if (ch === '\\') {
                out += ch;
                escaped = true;
            } else if (ch === '"') {
                out += ch;
                inString = false;
            } else if (ch === '\n') {
                out += '\\n';
            } else if (ch === '\r') {
                out += '\\r';
            } else if (ch === '\t') {
                out += '\\t';
            } else if (ch.charCodeAt(0) < 32) {
                out += '\\u' + ('0000' + ch.charCodeAt(0).toString(16)).slice(-4);
            } else {
                out += ch;
            }
        }
        return out;
    }

    function parseLooseJson(text) {
        if (typeof text !== 'string') {
            return null;
        }
        var trimmed = text.replace(/^\uFEFF/, '').replace(/^\s+|\s+$/g, '');
        if (!trimmed) {
            return null;
        }
        var candidates = [trimmed];
        var unfenced = trimmed.replace(/^```(?:json)?\s*/i, '').replace(/\s*```$/, '');
        if (unfenced !== trimmed) {
            candidates.push(unfenced);
        }
        var objectText = extractJsonContainer(trimmed, '{', '}');
        if (objectText && candidates.indexOf(objectText) === -1) {
            candidates.push(objectText);
        }
        for (var i = 0; i < candidates.length; i++) {
            var candidate = candidates[i];
            var parsed = tryJson(candidate);
            if (parsed !== null && parsed !== undefined) {
                return parsed;
            }
            var repaired = escapeJsonControlChars(candidate);
            if (repaired !== candidate) {
                parsed = tryJson(repaired);
                if (parsed !== null && parsed !== undefined) {
                    return parsed;
                }
            }
        }
        return null;
    }

    function tryJson(text) {
        try {
            return JSON.parse(text);
        } catch (err) {
            return null;
        }
    }

    function hydrateProductsFromCatalog(data) {
        if (!data || (Array.isArray(data.products) && data.products.length)) {
            return;
        }
        var catalog = readJson('ai-wc-products');
        if (!Array.isArray(catalog) || !catalog.length) {
            return;
        }
        var wanted = [];
        if (Array.isArray(data.product_ids)) {
            wanted = wanted.concat(data.product_ids);
        }
        if (Array.isArray(data.product_slugs)) {
            wanted = wanted.concat(data.product_slugs);
        }
        if (!wanted.length) {
            return;
        }
        var out = [];
        var seen = {};
        for (var i = 0; i < wanted.length && out.length < 3; i++) {
            var value = wanted[i];
            if (value && typeof value === 'object') {
                value = value.id || value.slug || value.name || '';
            }
            var numeric = typeof value === 'number' || /^\d+$/.test(String(value));
            for (var j = 0; j < catalog.length; j++) {
                var product = catalog[j];
                if (!product || (!numeric && product.slug !== value)) {
                    continue;
                }
                if (numeric && Number(product.id) !== Number(value)) {
                    continue;
                }
                if (seen[product.id]) {
                    break;
                }
                seen[product.id] = true;
                out.push({
                    id: product.id,
                    type: 'internal',
                    source: 'internal',
                    brand: 'AllScented',
                    name: product.name,
                    link: product.link,
                    image: product.img || product.image || '',
                    price: product.price || '',
                    reason: product.reason || '',
                    quote: product.quote || '',
                    notes: Array.isArray(product.notes) ? product.notes : (product.categories || []),
                    category: product.categories || []
                });
                break;
            }
        }
        if (out.length) {
            data.products = out;
        }
    }

    function normalizeAdvisorPayload(data, depth) {
        depth = depth || 0;
        if (typeof data === 'string') {
            var parsedText = parseLooseJson(data);
            return parsedText ? normalizeAdvisorPayload(parsedText, depth + 1) : null;
        }
        if (!data || typeof data !== 'object' || depth > 2) {
            return data;
        }
        if (data.reply && typeof data.reply === 'object') {
            data.reply = typeof data.reply.reply === 'string' ? data.reply.reply : '';
        }
        if (typeof data.reply !== 'string' && typeof data.message === 'string') {
            data.reply = data.message;
        }
        if (typeof data.reply === 'string' && looksLikeJsonEnvelope(data.reply)) {
            var inner = parseLooseJson(data.reply);
            if (inner && typeof inner === 'object' && typeof inner.reply === 'string') {
                if (!Array.isArray(data.options) || !data.options.length) {
                    data.options = inner.options || data.options;
                }
                if (!Array.isArray(data.products) || !data.products.length) {
                    data.products = inner.products || data.products;
                }
                if (!Array.isArray(data.product_ids) || !data.product_ids.length) {
                    data.product_ids = inner.product_ids || data.product_ids;
                }
                if (!Array.isArray(data.product_slugs) || !data.product_slugs.length) {
                    data.product_slugs = inner.product_slugs || data.product_slugs;
                }
                if (!Array.isArray(data.external_products) || !data.external_products.length) {
                    data.external_products = inner.external_products || data.external_products;
                }
                if (data.done !== true && inner.done === true) {
                    data.done = true;
                }
                data.reply = inner.reply;
            } else {
                safeWarn('reply_json_unrecoverable', { length: data.reply.length });
                data.reply = genericReply();
                data.options = [];
            }
        }
        hydrateProductsFromCatalog(data);
        return data;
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
        els.tarot = byId('as-tarot');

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
        window.startChat = function (personaId, options) {
            start(personaId, options);
        };
    }

    function start(personaId, options) {
        if (personaId === 'echo' && window.EchoRitual && typeof originalStart === 'function') {
            originalStart(personaId, options);
            return;
        }
        if (window.EchoRitual && typeof window.EchoRitual.isActive === 'function' && window.EchoRitual.isActive()) {
            window.EchoRitual.leave();
        }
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
        if (!reuseSession) {
            state.round = 0;
        }
        state.postReco = false;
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
        renderOptions(persona.options || [], !reuseSession, false);
        setComposerEnabled(reuseSession);
        setComposerHint('You can type freely, or pick one of our suggestions.');

        if (reuseSession) {
            renderOptions(persona.options || [], false, true);
            if (personaId === 'echo' && state.session && state.session.tarot) {
                renderTarot(state.session.tarot);
            } else {
                clearTarot();
            }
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
                    expiresAt: data.expires_at ? Number(data.expires_at) : Math.floor(Date.now() / 1000) + 1500,
                    tarot: data.tarot && typeof data.tarot === 'object' ? data.tarot : null
                };
                state.sessionStartedAt = Date.now();
                state.sessionPersona = personaId;
                state.busy = false;
                setProgress('');
                renderOptions(data.options || persona.options || [], false, true);
                if (personaId === 'echo' && state.session.tarot) {
                    renderTarot(state.session.tarot);
                } else {
                    clearTarot();
                }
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
                if (data.token && state.session) {
                    state.session.token = data.token;
                }
                if (data.tarot && typeof data.tarot === 'object') {
                    if (state.session) {
                        state.session.tarot = data.tarot;
                    }
                    renderTarot(data.tarot);
                }
                if (data.reply) {
                    addAiMessage(data.reply);
                }
                state.round += 1;
                var internalProducts = Array.isArray(data.products) ? data.products : [];
                var externalProducts = Array.isArray(data.external_products) ? data.external_products : [];
                if (internalProducts.length || externalProducts.length) {
                    renderProducts(internalProducts, externalProducts);
                }
                var done = data.done === true || data.rounds_left === 0;
                var followupsLeft = typeof data.followups_left === 'number' ? data.followups_left : null;
                if (state.postReco) {
                    renderOptions([], false, false);
                    setStatus('');
                    if (followupsLeft === 0 || data.rounds_left === 0) {
                        forgetSession();
                        disableComposer();
                        setComposerHint('Those two follow-ups are used. Use "Start over" to run another intake.');
                    } else {
                        setComposerEnabled(true);
                        setComposerHint('You can ask about these picks, or start over.');
                    }
                } else if (done) {
                    state.postReco = true;
                    renderOptions([], false, false);
                    setComposerEnabled(true);
                    setComposerHint('You can ask about these picks, or start over.');
                } else {
                    renderOptions(data.options || [], false, true);
                    setComposerEnabled(true);
                    setComposerHint('You can type freely, or pick one of our suggestions.');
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
            }, REQUEST_TIMEOUT_MS);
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
        return res.text().catch(function () {
            return '';
        }).then(function (text) {
            var data = parseLooseJson(text);
            if (data && typeof data === 'object') {
                data = normalizeAdvisorPayload(data);
            } else if (res.ok) {
                safeWarn('response_json_unrecoverable', { length: text ? text.length : 0 });
                data = {
                    fallback: false,
                    code: 'ok',
                    reply: genericReply(),
                    options: [],
                    products: []
                };
            }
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
        lines.push('You can keep typing freely — guided mode will match your words to the closest options.');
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
        renderOptions([], false, false);
        if (els.composer) {
            els.composer.hidden = false;
            els.composer.style.display = '';
        }
        clearTarot();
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
        clearTarot();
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

    function clearTarot() {
        if (state.tarotTimer) {
            clearTimeout(state.tarotTimer);
            state.tarotTimer = 0;
        }
        if (els.tarot) {
            els.tarot.hidden = true;
            els.tarot.classList.remove('is-flipped');
            els.tarot.innerHTML = '';
        }
        state.tarotRenderedId = '';
        if (state.tarotDialog && state.tarotDialog.open) {
            try {
                state.tarotDialog.close();
            } catch (err) {
                state.tarotDialog.removeAttribute('open');
            }
        }
    }

    function safeProductImageSrc(value) {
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

    function safeImageSrc(value) {
        if (!value || typeof value !== 'string') {
            return '';
        }
        try {
            var url = new URL(value, window.location.origin);
            if (url.protocol !== 'http:' && url.protocol !== 'https:') {
                return '';
            }
            return url.origin === window.location.origin ? url.href : '';
        } catch (err) {
            return '';
        }
    }

    function tarotKeywordText(card) {
        if (!card || !Array.isArray(card.keywords)) {
            return '';
        }
        var words = [];
        for (var i = 0; i < card.keywords.length; i++) {
            var word = String(card.keywords[i] || '').replace(/^\s+|\s+$/g, '');
            if (word) {
                words.push(word);
            }
        }
        return words.join(' · ');
    }

    function renderTarot(card) {
        if (!els.tarot || state.persona !== 'echo' || !card || !card.id || !card.name) {
            clearTarot();
            return;
        }
        if (state.tarotRenderedId === String(card.id) && !els.tarot.hidden) {
            return;
        }

        clearTarot();

        var figure = document.createElement('div');
        figure.className = 'as-tarot-figure';

        var cardButton = document.createElement('button');
        cardButton.type = 'button';
        cardButton.className = 'as-tarot-card';
        cardButton.setAttribute('aria-label', 'Reveal the card: ' + card.name);

        var inner = document.createElement('span');
        inner.className = 'as-tarot-inner';

        var back = document.createElement('span');
        back.className = 'as-tarot-face as-tarot-back';
        back.setAttribute('aria-hidden', 'true');
        var mark = document.createElement('span');
        mark.className = 'as-tarot-back-mark';
        mark.textContent = '✦';
        back.appendChild(mark);

        var front = document.createElement('span');
        front.className = 'as-tarot-face as-tarot-front';
        var src = safeImageSrc(card.image);
        if (src) {
            var img = document.createElement('img');
            img.src = src;
            img.alt = card.name;
            img.loading = 'lazy';
            img.decoding = 'async';
            img.width = 300;
            img.height = 514;
            front.appendChild(img);
        } else {
            front.textContent = card.name;
        }

        inner.appendChild(back);
        inner.appendChild(front);
        cardButton.appendChild(inner);

        cardButton.addEventListener('click', function () {
            if (els.tarot && els.tarot.classList.contains('is-flipped')) {
                openTarotDialog(card);
                return;
            }
            if (state.tarotTimer) {
                clearTimeout(state.tarotTimer);
                state.tarotTimer = 0;
            }
            if (els.tarot) {
                els.tarot.classList.add('is-flipped');
            }
        });
        figure.appendChild(cardButton);

        var meta = document.createElement('div');
        meta.className = 'as-tarot-meta';

        var eyebrow = document.createElement('span');
        eyebrow.className = 'as-tarot-eyebrow';
        eyebrow.textContent = 'Your card';
        meta.appendChild(eyebrow);

        var name = document.createElement('p');
        name.className = 'as-tarot-name';
        name.textContent = card.name;
        meta.appendChild(name);

        var keywords = tarotKeywordText(card);
        if (keywords) {
            var keywordLine = document.createElement('span');
            keywordLine.className = 'as-tarot-keywords';
            keywordLine.textContent = keywords;
            meta.appendChild(keywordLine);
        }

        var zoom = document.createElement('button');
        zoom.type = 'button';
        zoom.className = 'as-tarot-zoom';
        zoom.textContent = 'View card';
        zoom.addEventListener('click', function () {
            openTarotDialog(card);
        });
        meta.appendChild(zoom);

        els.tarot.appendChild(figure);
        els.tarot.appendChild(meta);
        els.tarot.hidden = false;
        state.tarotRenderedId = String(card.id);

        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce) {
            els.tarot.classList.add('is-flipped');
        } else {
            state.tarotTimer = setTimeout(function () {
                state.tarotTimer = 0;
                if (els.tarot && state.tarotRenderedId === String(card.id)) {
                    els.tarot.classList.add('is-flipped');
                }
            }, 350);
        }
    }

    function ensureTarotDialog() {
        if (state.tarotDialog && state.tarotDialog.parentNode) {
            return state.tarotDialog;
        }
        var dialog = document.createElement('dialog');
        dialog.className = 'as-tarot-dialog';
        dialog.setAttribute('aria-label', 'Tarot card');
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog && typeof dialog.close === 'function') {
                dialog.close();
            }
        });
        document.body.appendChild(dialog);
        state.tarotDialog = dialog;
        return dialog;
    }

    function openTarotDialog(card) {
        if (!card || !card.name) {
            return;
        }
        var dialog = ensureTarotDialog();
        dialog.innerHTML = '';

        var inner = document.createElement('div');
        inner.className = 'as-tarot-dialog-inner';

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'as-tarot-dialog-close';
        close.setAttribute('aria-label', 'Close card');
        close.textContent = '×';
        close.addEventListener('click', function () {
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        });
        inner.appendChild(close);

        var media = document.createElement('div');
        media.className = 'as-tarot-dialog-media';
        var src = safeImageSrc(card.image);
        if (src) {
            var img = document.createElement('img');
            img.src = src;
            img.alt = card.name;
            img.loading = 'lazy';
            img.decoding = 'async';
            img.width = 300;
            img.height = 514;
            media.appendChild(img);
        }
        inner.appendChild(media);

        var body = document.createElement('div');
        body.className = 'as-tarot-dialog-body';

        var eyebrow = document.createElement('span');
        eyebrow.className = 'as-tarot-dialog-eyebrow';
        eyebrow.textContent = 'Your card';
        body.appendChild(eyebrow);

        var name = document.createElement('h2');
        name.className = 'as-tarot-dialog-name';
        name.textContent = card.name;
        body.appendChild(name);

        var keywords = tarotKeywordText(card);
        if (keywords) {
            var keywordLine = document.createElement('span');
            keywordLine.className = 'as-tarot-dialog-keywords';
            keywordLine.textContent = keywords;
            body.appendChild(keywordLine);
        }

        if (card.upright) {
            var upright = document.createElement('p');
            upright.className = 'as-tarot-dialog-upright';
            upright.textContent = card.upright;
            body.appendChild(upright);
        }

        if (card.scent_family || card.scent_hint) {
            var scent = document.createElement('p');
            scent.className = 'as-tarot-dialog-scent';
            var scentLabel = document.createElement('strong');
            scentLabel.textContent = 'Scent direction';
            scent.appendChild(scentLabel);
            if (card.scent_family) {
                scent.appendChild(document.createTextNode(' · ' + card.scent_family));
            }
            if (card.scent_hint) {
                scent.appendChild(document.createTextNode(' — ' + card.scent_hint));
            }
            body.appendChild(scent);
        }

        inner.appendChild(body);
        dialog.appendChild(inner);

        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) {
                dialog.showModal();
            }
        } else {
            dialog.setAttribute('open', '');
        }
        close.focus();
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

    function renderOptions(options, disabled, showEarly) {
        if (!els.options) {
            return;
        }
        els.options.innerHTML = '';
        var list = Array.isArray(options) ? options.slice(0, 4) : [];
        var hasEarly = false;
        list.forEach(function (option) {
            if (!option || !option.label) {
                return;
            }
            if (option.label === EARLY_LABEL) {
                hasEarly = true;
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
        if (showEarly && !disabled && !hasEarly) {
            var early = document.createElement('button');
            early.type = 'button';
            early.className = 'ai-chat-option as-advisor-early-option';
            early.textContent = EARLY_LABEL;
            early.addEventListener('click', function () {
                sendMessage(early.textContent);
            });
            els.options.appendChild(early);
        }
    }

    function buildProductCards(products, externalProducts) {
        var internal = Array.isArray(products) ? products : [];
        var external = Array.isArray(externalProducts) ? externalProducts : [];
        if (!internal.length && !external.length) {
            return null;
        }

        var wrap = document.createElement('div');
        wrap.className = 'as-advisor-products';

        if (internal.length) {
            wrap.appendChild(cardsHeading('From AllScented'));
            var internalGrid = document.createElement('div');
            internalGrid.className = 'as-advisor-card-grid';
            internal.slice(0, 3).forEach(function (product) {
                if (product && product.name) {
                    internalGrid.appendChild(internalCard(product));
                }
            });
            wrap.appendChild(internalGrid);
        }

        if (external.length) {
            wrap.appendChild(cardsHeading('External picks'));
            var externalGrid = document.createElement('div');
            externalGrid.className = 'as-advisor-card-grid as-advisor-card-grid-external';
            external.slice(0, 5).forEach(function (product) {
                if (product && product.name) {
                    externalGrid.appendChild(externalCard(product));
                }
            });
            wrap.appendChild(externalGrid);
        }

        return wrap;
    }

    function renderProducts(products, externalProducts) {
        if (!els.bubbles) {
            return;
        }
        var wrap = buildProductCards(products, externalProducts);
        if (!wrap) {
            return;
        }
        var row = document.createElement('div');
        row.className = 'ai-chat-row ai-chat-row-ai';
        row.appendChild(wrap);
        els.bubbles.appendChild(row);
        scrollBottom();
    }

    function cardsHeading(text) {
        var heading = document.createElement('span');
        heading.className = 'as-advisor-cards-label';
        heading.textContent = text;
        return heading;
    }

    function internalCard(product) {
        var href = safeHref(product.link);
        var card = document.createElement(href ? 'a' : 'article');
        card.className = 'as-advisor-card as-advisor-card-internal';
        if (href) {
            card.href = href;
            card.target = '_blank';
            card.rel = 'noopener noreferrer';
        }

        var media = document.createElement('div');
        media.className = 'as-advisor-card-media';
        var src = safeProductImageSrc(product.image || product.img);
        if (src) {
            var img = document.createElement('img');
            img.src = src;
            img.alt = String(product.name || '');
            img.loading = 'lazy';
            img.decoding = 'async';
            img.width = 320;
            img.height = 320;
            img.addEventListener('error', function () {
                if (img.parentNode === media) {
                    media.innerHTML = '';
                    media.appendChild(cardPlaceholder(product.name));
                }
            });
            media.appendChild(img);
        } else {
            media.appendChild(cardPlaceholder(product.name));
        }
        card.appendChild(media);

        var body = document.createElement('div');
        body.className = 'as-advisor-card-body';

        var eyebrow = document.createElement('span');
        eyebrow.className = 'as-advisor-card-eyebrow';
        eyebrow.textContent = 'AllScented';
        body.appendChild(eyebrow);

        var name = document.createElement('h3');
        name.className = 'as-advisor-card-name';
        name.textContent = String(product.name);
        body.appendChild(name);

        var price = stringValue(product.price);
        if (price) {
            var priceLine = document.createElement('p');
            priceLine.className = 'as-advisor-card-price';
            priceLine.textContent = price;
            body.appendChild(priceLine);
        }

        appendReason(body, product);
        appendNotes(body, product);

        if (href) {
            var cta = document.createElement('span');
            cta.className = 'as-advisor-card-cta';
            cta.textContent = 'View product →';
            body.appendChild(cta);
        }
        card.appendChild(body);
        return card;
    }

    function externalCard(product) {
        var affiliate = safeHref(product.affiliate_url);
        var href = affiliate || safeHref(product.link) || safeHref(product.url);
        var card = document.createElement(href ? 'a' : 'article');
        card.className = 'as-advisor-card as-advisor-card-external';
        if (href) {
            card.href = href;
            card.target = '_blank';
            card.rel = affiliate ? 'sponsored noopener noreferrer nofollow' : 'noopener noreferrer';
        }

        var brand = stringValue(product.brand) || 'Partner';
        var color = brandColor(product.brand_color);
        var header = document.createElement('div');
        header.className = 'as-advisor-external-brand' + (isLightColor(color) ? ' is-light' : '');
        header.style.backgroundColor = color;
        var wordmark = document.createElement('span');
        wordmark.className = 'as-advisor-external-wordmark';
        wordmark.textContent = brand;
        header.appendChild(wordmark);
        card.appendChild(header);

        var body = document.createElement('div');
        body.className = 'as-advisor-card-body';

        var name = document.createElement('h3');
        name.className = 'as-advisor-card-name';
        name.textContent = String(product.name);
        body.appendChild(name);

        var priceLabel = stringValue(product.price_label) || stringValue(product.price);
        var tier = stringValue(product.tier).toLowerCase();
        if (priceLabel || tier) {
            var meta = document.createElement('div');
            meta.className = 'as-advisor-card-meta';
            if (priceLabel) {
                var priceLine = document.createElement('span');
                priceLine.className = 'as-advisor-card-price';
                priceLine.textContent = priceLabel;
                meta.appendChild(priceLine);
            }
            if (tier === 'low' || tier === 'mid' || tier === 'high') {
                var tierChip = document.createElement('span');
                tierChip.className = 'as-advisor-tier-chip as-advisor-tier-' + tier;
                tierChip.textContent = tier.charAt(0).toUpperCase() + tier.slice(1);
                meta.appendChild(tierChip);
            }
            body.appendChild(meta);
        }

        appendExternalReason(body, product);
        appendNotes(body, product);

        var charity = product.charity;
        if (charity && stringValue(charity.program)) {
            var charityLine = document.createElement('p');
            charityLine.className = 'as-advisor-card-charity';
            charityLine.textContent = 'Supports: ' + stringValue(charity.program);
            body.appendChild(charityLine);
        }

        var footer = document.createElement('div');
        footer.className = 'as-advisor-card-footer';
        var badge = document.createElement('span');
        badge.className = 'as-advisor-retailer-badge';
        badge.textContent = product.retailer ? 'External pick · ' + product.retailer : 'External pick';
        footer.appendChild(badge);
        body.appendChild(footer);

        card.appendChild(body);
        return card;
    }

    function appendExternalReason(container, product) {
        var segments = [
            ['Why', stringValue(product.why_notes)],
            ['Ritual', stringValue(product.why_ritual)],
            ['Caveat', stringValue(product.why_caveat)]
        ];
        var rendered = false;
        for (var i = 0; i < segments.length; i++) {
            if (!segments[i][1]) {
                continue;
            }
            var line = document.createElement('p');
            line.className = 'as-advisor-card-reason';
            line.appendChild(document.createTextNode(segments[i][0] + ': ' + segments[i][1]));
            container.appendChild(line);
            rendered = true;
        }
        if (rendered) {
            return;
        }
        appendReason(container, product);
    }

    function appendReason(container, product) {
        var reason = stringValue(product.reason);
        var quote = stringValue(product.quote);
        if (!reason && !quote) {
            return;
        }
        var line = document.createElement('p');
        line.className = 'as-advisor-card-reason';
        if (quote) {
            line.appendChild(document.createTextNode('Because you said "' + quote + '"'));
        }
        if (reason) {
            if (quote) {
                line.appendChild(document.createTextNode(' — '));
            }
            line.appendChild(document.createTextNode(reason));
        }
        container.appendChild(line);
    }

    function appendNotes(container, product) {
        var source = Array.isArray(product.notes) && product.notes.length
            ? product.notes
            : (Array.isArray(product.tags) ? product.tags : product.category);
        if (!Array.isArray(source) || !source.length) {
            return;
        }
        var list = document.createElement('div');
        list.className = 'as-advisor-card-notes';
        var seen = {};
        var count = 0;
        for (var i = 0; i < source.length && count < 5; i++) {
            var note = stringValue(source[i]);
            var key = note.toLowerCase();
            if (!note || seen[key]) {
                continue;
            }
            seen[key] = true;
            var chip = document.createElement('span');
            chip.className = 'as-advisor-note-chip';
            chip.textContent = note;
            list.appendChild(chip);
            count += 1;
        }
        if (count) {
            container.appendChild(list);
        }
    }

    function stringValue(value) {
        return typeof value === 'string' ? value.replace(/^\s+|\s+$/g, '') : '';
    }

    function cardPlaceholder(name) {
        var placeholder = document.createElement('span');
        placeholder.className = 'as-advisor-card-placeholder';
        placeholder.setAttribute('aria-hidden', 'true');
        placeholder.textContent = productInitial(name);
        return placeholder;
    }

    function productInitial(name) {
        var text = stringValue(name);
        return text ? text.charAt(0).toUpperCase() : 'A';
    }

    function brandColor(value) {
        var text = stringValue(value);
        return /^#[0-9a-f]{6}$/i.test(text) ? text : '#1c1c1c';
    }

    function isLightColor(hex) {
        var value = hex.replace('#', '');
        var r = parseInt(value.slice(0, 2), 16);
        var g = parseInt(value.slice(2, 4), 16);
        var b = parseInt(value.slice(4, 6), 16);
        return (r * 299 + g * 587 + b * 114) / 1000 > 150;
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

    function setComposerHint(text) {
        var hint = byId('ai-chat-composer-hint');
        if (hint) {
            hint.textContent = text || '';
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

    window.AllScentedAdvisorCards = {
        build: buildProductCards,
        render: renderProducts,
        earlyLabel: EARLY_LABEL
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', install);
    } else {
        install();
    }
})();
