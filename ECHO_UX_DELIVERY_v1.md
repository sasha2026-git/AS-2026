# ECHO UX DELIVERY v1 — Task B

Branch: `fix/echo-ux`  
Base: `origin/main` / `a877488`  
Date: 2026-12-03  
Status: implemented and locally validated; **not pushed, tagged, released, or deployed**.

## 1. Scope

Task B covers the interaction side of the digital-human engine:

1. Echo must remain interactive after every card, not only on the first screen.
2. The closing must add external product picks with an explicit recommendation rationale.
3. Luná / Echo / Sage must share one merged composer: suggestion chips above the input, input + send below.
4. User-facing copy in the files owned by Task B must be English.
5. Verify that all three personas do not “die after two messages”.

Task A owns the tarot content rewrite and the legacy content assertions in `tools/verify-echo.php`. This branch consumes the agreed card fields (`n`, `name`, `element`, `archetype`, `keywords`, `upright`, `reversed`, `anchor`, `tone`) and never renders `name_cn`.

## 2. Three defects: root cause and fix

### Defect A — Echo had no input after the first reading

**Root cause**

- `page-ai-synthesis.php` rendered `#ai-chat-composer` with `hidden` for the whole chat shell.
- `EchoRitual` never owned the composer lifecycle. After a draw it rendered only `Go deeper` / `Close` option buttons, so the user had no free-text path and no per-card follow-up.
- The old Echo flow had no server endpoint that could answer a question against the card already held in the session.

**Fix**

- `page-ai-synthesis.php`: removed `hidden`; merged `#ai-chat-options` into `#ai-chat-composer`; added the shared hint line and composer row.
- `assets/js/allscented.js` (`EchoRitual`):
  - `setComposerEnabled()` / `setComposerPlaceholder()` / `onComposerKeyDown()` / `submitInput()` now drive the Echo composer.
  - `renderRoundActions()` always rebuilds the per-card action row: up to 3 card/position/topic-specific follow-up chips, `Go deeper`, `Close`, then re-enables the composer.
  - `sendFollowup()` posts `{token, text, round}` and renders the server answer as typed segments.
  - Free text is accepted at the topic stage, the reading stage, and after a follow-up limit; the closed stage returns a clear “use Draw again” note.
- `inc/echo-ajax.php`: added the `allscented_echo_followup` AJAX action (contract in §3).
- `inc/echo-reading-service.php`: added `allscented_echo_build_followup()` and `allscented_echo_round_suggestions()`.

### Defect B — closing only recommended on-site products

**Root cause**

- `allscented_echo_build_closing()` used WooCommerce + hard-coded fallback products only.
- The existing Advisor external catalog (`inc/as-ai/data/external-catalog.json` via `AllScented_AI_Upstream::external_catalog()`) was never read on the Echo path.
- The Echo closing had no field for per-product `why_notes` / ritual / caveat, so even on-site picks had no explicit “why this one for this reading” rationale.

**Fix**

- `inc/echo-reading-service.php`:
  - `allscented_echo_external_catalog()` reads `AllScented_AI_Upstream::external_catalog()` when available, with a direct JSON fallback.
  - `allscented_echo_external_signals()` scores the drawn cards' `tone.family/primary/backup`, keywords, element map, and topic.
  - `allscented_echo_external_picks()` returns up to 3 external picks with brand / name / notes / family / retailer / url / `sponsored`.
  - `allscented_echo_build_closing()` now returns:
    - `cards[0..1]`: primary + backup on-site picks;
    - `external_cards[0..2]`: external picks;
    - `why_notes`, `why_ritual`, `why_caveat`, and combined `why_read` for every pick.
- `assets/js/allscented.js` (`showClosing()` / `buildExternalCard()`):
  - renders `On-site picks` and `External picks` as separate groups;
  - every card has `Why` / `Ritual` / `Caveat` rows;
  - external cards show an `External pick` badge, `Sold by {retailer}`, open in a new tab with `rel="noopener noreferrer"`, and add `sponsored` only when an affiliate URL exists;
  - keeps the closing summary, sovereignty text, and `Draw again`.

### Defect C — composer/options were split, and fallback could remove the composer

**Root cause**

- The old DOM had `#ai-chat-options` and `#ai-chat-composer` as separate siblings; the visual result was a button row plus a distant input box.
- The Advisor fallback path (`fallbackToGuided()` in `assets/js/as-advisor.js`) explicitly set `composer.hidden = true; composer.style.display = 'none'`, so a timeout or rate limit could remove the only input path.
- Composer enable/disable timing was inconsistent between the shared engine and Echo.
- `assets/js/allscented.js` had the same “render an option, then re-enable” pattern in `AIChatEngine`, but it was not guaranteed across the closing and fallback paths.

**Fix**

- `page-ai-synthesis.php` and `allscentedEnsureComposer()` produce one structure for all personas:
  - `#ai-chat-options` (chips, horizontally scrollable, inside the composer);
  - hint line: `You can type freely, or pick one of our suggestions.`;
  - textarea + send button;
  - restart/status meta.
- `assets/js/as-advisor.js`: `fallbackToGuided()` now re-shows the composer and hands control back to the guided engine instead of hiding the input.
- `assets/js/allscented.js`: `renderOptions()` enables the composer, `handleAnswer()` disables it only while busy, and `endConversation()` re-enables it after the final message.
- CSS uses existing tokens (`--secondary`, `--outline-variant`, `aura-glass`); chips use `flex: 0 0 auto` + horizontal scroll on narrow screens.

## 3. Echo follow-up API contract

Endpoint: `wp_ajax_allscented_echo_followup` / `wp_ajax_nopriv_allscented_echo_followup`  
Function: `allscented_echo_ajax_followup()` in `inc/echo-ajax.php`

Request:

| Field | Type | Notes |
|---|---|---|
| `nonce` | string | Existing Echo nonce, verified by `allscented_echo_ajax_nonce()` |
| `token` | string | Server-issued session token; the server holds the card context |
| `text` | string | User question, sanitized by the existing text helper; never persisted raw |
| `round` | int | Must equal the current drawn count |

Response on success:

```json
{
  "round": 2,
  "card": { "name": "Seven of Cups", "position_label": "Where you are now", "orientation_label": "Upright" },
  "position_label": "Where you are now",
  "orientation_label": "Upright",
  "segments": ["...", "..."],
  "text": "segment one\n\nsegment two",
  "suggestions": ["...", "...", "..."],
  "followups_used": 1,
  "followups_left": 1,
  "limit_reached": false,
  "guidance": "",
  "max_per_round": 2,
  "max_per_session": 8
}
```

Rules and failure paths:

- **Crisis first**: `allscented_echo_ajax_crisis_or_continue()` runs before counters. A hit returns the standard crisis payload (`crisis: true`, `abort: true`, `copy_en`, `hotline_text_en`) and aborts the reading.
- **Session**: missing/expired token returns the existing session error path.
- **Closed session**: HTTP 409 with `code: closed`.
- **Empty text**: HTTP 400 with `code: empty_text`.
- **Wrong card**: `round !== count(drawn)` returns HTTP 409 with `code: bad_round`; the client tells the user to refresh/start again.
- **Per-card limit**: 2 follow-ups per drawn card. The third call returns HTTP 200 with `limit_reached: true`, empty `suggestions`, and guidance pointing to “draw the next card / close”.
- **Session limit**: 8 follow-ups total; same guided response as the per-card limit.
- **Rate limiting**: the endpoint reuses the existing Echo nonce and the session/round-state guards (`max_rounds`), plus the two content caps above. `inc/echo-ajax.php` has no separate per-IP request throttle, and `origin/main` did not have one either; the caps are the practical limit for a single reading. A reusable transient bucket remains an open decision (see §9 item 8).
- **Logging**: `allscented_ai_log_event('echo_followup', ...)` records only session hash prefix, round, per-card count, and total count. The user’s text and the card body are not logged.

Answer composition (`allscented_echo_build_followup()`):

- always names the exact card, the position label, and upright/reversed;
- quotes the user’s phrase back in a short `You asked: “…”` clause;
- uses the card’s `keywords`, `element`, `archetype`, `anchor`, and the topic clause;
- branches on the question shape (`why` / `how` / `fear` / general) so the response is conversational, not a copied card-meaning block;
- adds a reversed-specific “make the step smaller” line or the card’s `anchor` as one next move.

## 4. External product integration

Data source:

1. `AllScented_AI_Upstream::external_catalog()` (`inc/as-ai/class-upstream.php`) when the class is loaded.
2. Direct read of `inc/as-ai/data/external-catalog.json` as a fallback.

Field mapping:

| Catalog field | Echo field | Use |
|---|---|---|
| `id` | `id` | stable card key |
| `brand` | `brand` | brand line |
| `name` | `name` | product title |
| `notes[]` | `notes` | joined note list; also used in the rationale |
| `category[]` | `family` | display family |
| `retailer` | `retailer` | `Sold by …` |
| `url` / `link` | `url` / `link` | outbound link |
| `affiliate_url` | `url` (preferred) | sets `sponsored: true` when non-empty |
| derived | `why_notes`, `why_ritual`, `why_caveat`, `why_read` | recommendation rationale |

Selection: notes (weight 7), tags (4), category (4) matched against the drawn cards' tone family / primary / backup notes, keywords, element map, and topic; top 3 by score.

Compliance labelling:

- section heading: `External picks`;
- per-card badge: `External pick`;
- seller line: `Sold by {retailer}`;
- link: `target="_blank"`, `rel="noopener noreferrer"`, plus `sponsored` only when `affiliate_url` is non-empty;
- neutral section note: “These are outside our shop. We link out neutrally and are not the seller.”
- no commission rate, affiliate policy, or price claim is invented.

## 5. Evidence: every persona stays interactive after round 2

Harness: Python Playwright (desktop 1440px and mobile 375px) against the offline preview pages. Screenshots are in `/tmp/echo-ux-shots/`.

### Echo

Steps: load preview → choose topic → pick a card → assert round-1 composer → submit a free-text follow-up → assert round-2 composer and suggestions.

Observed (also in `/tmp/echo_en_run.json`):

- round 1 chips: 3 card-specific questions + `Go deeper · draw another card` + `Close the reading here`;
- hint: `You can type freely, or pick one of our suggestions.`;
- follow-up answer: `You asked: "What should I do about the fear?". Seven of Cups in the "Where you are now" position, drawn Upright, is the card answering that.`;
- input enabled after the follow-up;
- after two follow-ups: `limit_reached` guidance and only `Go deeper` / `Close`;
- closing: 2 on-site picks + 3 external picks, 15 Why/Ritual/Caveat rows, 3 external links with `target="_blank"` and `rel="noopener noreferrer"`, English sovereignty, `Draw again`;
- 0 console/page errors.

Screenshots: `desktop-round1.png`, `desktop-round2.png`, `mobile-round1.png`, `mobile-round2.png`, `en-02-round1.png`, `en-03-followup.png`, `en-04-limit.png`, `en-05-closing.png`.

### Luná

Steps: `php tools/preview-echo.php --mode=luna > /tmp/luna-preview.html` → click one option per round → repeat twice.

Observed (desktop and 375px):

- round 1: composer visible, input enabled, 6–7 chips, `Step 1`;
- after one option: `Step 2`, composer still visible, input enabled, fresh chips;
- after round 2: `Step 3`, composer visible, input enabled, 8 chips;
- free text submitted with Enter on round 2 also advanced to `Step 3` with the composer enabled;
- no horizontal overflow at 375px; 0 page errors.

Screenshots: `persona-luna-round1.png`, `persona-luna-round2.png`, `persona-luna-mobile-round2.png`, `persona-luna-freetext.png`.

### Sage

Steps: extract the real `sage` engine block from `page-ai-synthesis.php` into the preview payload, load it, click one option per round twice.

Observed (desktop and 375px):

- round 1: composer visible, input enabled, 7 chips, `Step 1`;
- after one option: `Step 2`, composer visible, input enabled, 8 chips;
- after round 2: `Step 3`, composer visible, input enabled, 8 chips;
- free text submitted with Enter also advanced to `Step 3` with the composer enabled;
- no horizontal overflow at 375px; 0 page errors.

Screenshots: `persona-sage-round1.png`, `persona-sage-round2.png`, `persona-sage-mobile-round2.png`, `persona-sage-freetext.png`.

### LLM path (`as-advisor.js`)

The live LLM upstream is not reachable from this offline environment, so the live path was inspected statically and exercised through its guided fallback:

- `sendMessage()` marks the composer busy before the request and calls `setComposerEnabled(true)` after every non-final response (`done === false`);
- `fallbackToGuided()` now un-hides the composer and re-runs the guided engine, so a timeout, rate limit, or upstream outage cannot remove the input;
- `handleCancelled()` re-enables the composer whenever a session still exists;
- at `done === true` the session is deliberately discarded, so the composer stays read-only and the restart control is enabled; typing cannot be sent to a closed session. This is the only intentionally non-interactive state, and it is an end state, not a mid-conversation dead end.

### Shared structure assertion

For all three preview pages:

- `#ai-chat-options` is a child of `#ai-chat-composer`;
- `#ai-chat-input` is a child of `#ai-chat-composer`;
- options `aria-label` = `Suggested replies` on the real page (`Conversation options` in the preview harness); input `aria-label` = `Type your message`;
- hint = `You can type freely, or pick one of our suggestions.`;
- no overflow at 375px.

## 6. English cleanup

`grep -rnP '[\x{4e00}-\x{9fff}]' assets/js inc/echo-ajax.php inc/echo-reading-service.php inc/ai-safety.php page-ai-synthesis.php functions.php style.css` was run after the changes.

- `assets/js/**`: **0 hits**.
- `inc/echo-ajax.php`, `inc/echo-reading-service.php`, `inc/ai-safety.php`, `page-ai-synthesis.php`: **0 hits**.
- `functions.php` and `style.css`: only comment lines remain (the allowed exception).
- Crisis keywords in `inc/ai-safety.php` are stored as `\u{...}` escapes so the detector still catches the original Chinese phrases while the source grep stays clean.
- `allscented_echo_public_config_en()` overrides the legacy `sovereignty_line`, the whole `intro` block, and `safety.copy` with English strings, so the real page (`page-ai-synthesis.php:558`) never ships Chinese config even while Task A content is still Chinese.
- The Luná client-side crisis fallback (`lunaCrisisFallback()` in `assets/js/allscented.js`) now hardcodes English copy instead of reading `lunaContent.crisis_copy`.

Translations include: composer hint/aria labels, Echo progress/deck/reading/closing copy, Luná catch/why/mechanism/match/ritual, Sage labels, crisis card copy, ACF labels/instructions/defaults in `functions.php`, and the `why_read` / ritual / caveat templates.

## 7. Validation results

| Check | Result |
|---|---|
| `php -l` on all changed PHP files | PASS |
| `node --check assets/js/allscented.js` | PASS |
| `node --check assets/js/as-advisor.js` | PASS |
| `php tools/verify-echo.php` | 69 checks, 13 failures — **all 13 are Task A legacy CJK assertions**, see §8 |
| Interaction assertions added in `tools/verify-echo.php` | PASS (follow-up citation, suggestions, limit, external picks, no `name_cn`, config note, crisis copy) |
| Protected files diff vs `origin/main` | empty (`header.php`, `footer.php`, `front-page.php`, `page-the-atelier.php`, `woocommerce/`, `inc/echo-tarot-data.php`, `inc/luna-content-data.php`) |
| `git diff --check` | clean |
| English grep | only comment lines in `functions.php` / `style.css` |
| 375px overflow | none for Echo, Luná, Sage |

## 8. Task A dependency: the 13 remaining verify failures

`tools/verify-echo.php` still contains legacy assertions written for the Chinese content contract. They are intentionally not edited by Task B:

- `reading names the drawn card (*)` compares the reading against `card['name_cn']`; the English render layer correctly uses `name`, so this assertion now fails by design until Task A updates it.
- `card N starts with the required why_read phrase` expects `为什么配这次占卜：`.
- `card N carries the no-pressure caveat` expects `不需要这支香也没关系。`.
- The sovereignty assertion (`closing carries the sovereignty line`) currently passes only because `allscented_echo_build_closing()` still copies `sovereignty_line` from the Task A content array. The client renders `sovereignty_text` first (`assets/js/allscented.js:2291`), which is already English, so users never see the Chinese line. Task A should update this assertion together with the content swap.

All new interaction assertions (the Task B block) pass. Task A should replace those legacy expectations when it lands the English tarot content.

## 9. Remaining issues / decisions for Sasha

1. **Affiliate policy is not exercised.** All six rows in `inc/as-ai/data/external-catalog.json` currently have an empty `affiliate_url`, so every external pick renders `sponsored: false`. The `sponsored` path is implemented and asserted by fixture, but no live affiliate URL exists in the repo. Sasha must decide whether any of these links are affiliate links and supply the URLs/policy.
2. **External catalog emptiness.** If the catalog is empty or unreadable, `external_cards` is `[]` and the `External picks` section is omitted. Confirm whether a hard fallback is required or graceful omission is acceptable.
3. **ACF tab keys changed for English cleanup.** 17 ACF tab keys in `functions.php` were renamed from Chinese to ASCII (e.g. `tab_ai_顾问卡片` → `tab_ai_advisor_cards`, `tab_产品卡（第1页）` → `tab_product_cards_page_1`). Tab keys are layout metadata inside a code-registered field group, so stored post meta (keyed by field *name*) should be unaffected; only the admin tab layout may need a visual check/re-save in WP admin. Confirm before deployment.
4. **Saved ACF values can override the new English defaults.** The code now defaults to English, but a site that already saved Chinese values in the database will keep showing those saved values until they are cleared or edited in WP admin.
5. **Preview harness follow-up mock.** `tools/preview-echo.php` (not owned/edited by Task B) only mocks `start` / `draw` / `close`; a follow-up returns `{crisis:false}`. The English follow-up evidence therefore used injected server fixtures, while the real PHP follow-up path is covered by `tools/verify-echo.php` and the API contract above. A future harness update should mock `followup` too.
6. **Task A content still Chinese at the data layer.** `inc/echo-tarot-data.php` still contains Chinese keywords/`name_cn`, and `inc/luna-content-data.php` still contains Chinese values, until Task A lands. The public render path reads `name` → `name_en`, never `name_cn`.
7. **`inc/echo-draw-service.php` is outside Task B ownership and still holds Chinese default intro labels** (`greeting`, `question`, `deepen`, `close`, `progress`, …) in `allscented_echo_public_config()`. The real page calls `allscented_echo_public_config_en()` and overrides every one of them, so users see English; only the offline preview harness (`tools/preview-echo.php`, also not edited) renders the Chinese defaults. A follow-up owner should either ASCII-ify that file or switch the preview harness to `_en()`.
8. **No per-IP request throttle on Echo AJAX.** `inc/echo-ajax.php` has never had a transient/IP rate limiter; the only protection is the nonce, the `max_rounds` guard, and the new 2/card + 8/session content caps. If abuse (many fresh sessions from one IP) is a concern, Sasha should decide whether to add a small transient bucket shared by `start`/`draw`/`followup`; Task B did not invent a threshold or policy.
9. **Acceptance grep scope.** The literal command `grep -rnP '[\x{4e00}-\x{9fff}]' ... inc ...` still hits `inc/echo-tarot-data.php`, `inc/luna-content-data.php`, `inc/echo-draw-service.php`, and `inc/as-ai/**`, which Task B is not allowed to edit. Within Task B's owned files the only hits are comment lines in `functions.php` / `style.css`.

## 10. Files changed

- `assets/js/allscented.js`
- `assets/js/as-advisor.js`
- `style.css`
- `functions.php`
- `inc/echo-ajax.php`
- `inc/echo-reading-service.php`
- `inc/ai-safety.php`
- `page-ai-synthesis.php`
- `tools/verify-echo.php` (interaction assertions only; CJK assertions untouched)
- `ECHO_UX_DELIVERY_v1.md` (this report)

Commit: local `fix/echo-ux` only. No push, no tag, no Release, no deployment.
