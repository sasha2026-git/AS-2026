# 移动端角色卡直达 + 随时推荐 + 第 10 轮强制推荐（v1.17.1）

日期：2026-12-05
分支：`site-allscented`
范围：首页三张角色卡整卡可点、带 `?persona=` 直达对话；Luná / Sage / Echo 从第一轮起可随时要推荐；服务端第 10 轮强制推荐并保留 2 轮追问。

## 1. 改点清单

| 文件 | 改动 |
|---|---|
| `front-page.php` | `.char-card` 由 `div` 改为 `<a>`，`href` 使用 `?persona=luna|echo|sage`；内部 `guide-cta` 改为 `<span>`，消除嵌套 `<a>`；卡片加 `aria-label`。 |
| `style.css` | 锚点卡片重置颜色/下划线，`min-height:44px`、`touch-action:manipulation`、`-webkit-tap-highlight-color:transparent`、`:focus-visible` 轮廓；新增次要按钮 `.as-advisor-early-option`。 |
| `page-ai-synthesis.php` | 角色选择区加 `id="persona-picker" data-persona-picker`；`?persona=` 自动启动后隐藏选择区，并双 rAF 后 `scrollIntoView({block:'start'})` + `window.scrollTo({top: offset-16})` 兜底，兼容 iOS Safari / Android Chrome。 |
| `assets/js/allscented.js` | `EARLY_LABEL = 'Just show me scents'`；`AIChatEngine` 在 `!state.busy` 时渲染（含 round 0）；done 后允许 2 轮追问并显示 `You can ask about these picks, or start over.`；`EchoRitual` 在选主题页和每轮解读后加 `Show me scents now`，支持无 token 的 topic-only 收尾；reset 恢复角色选择区。 |
| `assets/js/as-advisor.js` | 服务端对话引擎从首轮渲染 early 选项；接收 `followups_left`；done 后保持输入框 2 轮，用完仅保留 `Start over`；统一英文提示。 |
| `inc/as-ai/class-upstream.php` | `recommendation_turn_limit()` 默认 10，可由 `ALLSCENTED_AI_RECO_TURN` 覆盖；`build_messages()` 在第 10 轮起输出 `FINAL_TURN`，`turn >= max_rounds` 无论如何收尾；post-reco 第 12 轮输出 `FOLLOWUP_CLOSING`；推荐请求正则覆盖 “show me scents”。 |
| `inc/as-ai/class-rest.php` | 记录 `reco:` 标记；推荐后统计追问次数；`followups_left` 返回前端；post-reco 不再重算产品，只复用上一轮已展示的推荐上下文；第 12 轮或追问用尽返回收尾。 |
| `inc/echo-ajax.php` | `allscented_echo_close` 接受无 token 的 topic-only 请求；无抽牌也能用同一 `allscented_echo_build_closing()` 返回非空主推/备选；日志记 `topic-only` 哈希，不落原文。 |
| `tools/verify-echo.php` | 新增 21 项 v1.17.1 断言，覆盖第 10 轮、常量覆盖、worst path、Echo topic-only、首页锚点、early 渲染、CJK。 |
| `functions.php` / `inc/as-ai/bootstrap.php` / `style.css` | 版本号统一到 `1.17.1`，样式 changelog 追加本版摘要。 |
| `AGENTS.md` | 变更记录追加 v1.17.1。 |

## 2. 移动端触控目标

- 整张 `.char-card` 现在就是 `<a>`，不是只有底部小字 CTA 可点；手指落在头像、描述、标签或留白都触发同一链接。
- `.char-card` 设 `min-height:44px`，实际卡片高度远大于 44px；`display:flex` 保持原布局与 hover 位移。
- `-webkit-tap-highlight-color:transparent` 去掉 iOS/Android 点击灰块；`touch-action:manipulation` 避免双击缩放延迟。
- `:focus-visible` 提供键盘焦点轮廓；卡片本身有 `aria-label`，内部 CTA 已改为 `<span>`，不会出现嵌套链接或重复焦点。
- 带 `?persona=` 进入后：隐藏 `#persona-picker`（`display:none` + `aria-hidden`），双 `requestAnimationFrame` 后滚动到 `#ai-chat-section`；`scrollIntoView` 失败时用 `offsetTop - 16` 的 `scrollTo` 兜底。

## 3. 第 10 轮流程时序（文字版）

```
Turn 1-9   intake
   user 回答 / 自由输入
   assistant 继续追问，options 正常渲染
   每轮操作区都有 “Just show me scents”（Luná/Sage）
   Echo 选主题页与每轮解读后都有 “Show me scents now”

Turn 10    forced recommendation
   build_messages(): FINAL_TURN
   done=true
   product_ids: 2-3 个站内 id
   recommendations: 3-5 个 ext-xxx
   REST 调 recommendations_for_done()，products / external_products 非空
   前端展示香气卡，输入框仍可用
   提示：You can ask about these picks, or start over.

Turn 11-12 post-recommendation follow-ups
   复用上一轮推荐上下文回答“适合我吗 / 还有别的吗”
   不重新计算产品，不重复卡片
   followups_left: 2 → 1 → 0
   Turn 12（max_rounds）或第 2 次追问后：done=true
   输入框关闭，仅保留 Start over

任意时刻 early exit
   点击 “Just show me scents” / “Show me scents now”
   → 直接进入同一收尾推荐
   Echo 无抽牌时走 topic-only，仍返回非空主推/备选
```

## 4. 验收输出

### PHP 语法

```
$ php -l inc/as-ai/class-upstream.php inc/as-ai/class-config.php inc/echo-reading-service.php page-ai-synthesis.php front-page.php
No syntax errors detected in inc/as-ai/class-upstream.php
No syntax errors detected in inc/as-ai/class-config.php
No syntax errors detected in inc/echo-reading-service.php
No syntax errors detected in inc/echo-ajax.php
No syntax errors detected in page-ai-synthesis.php
No syntax errors detected in front-page.php
```

### JS 语法

```
$ node --check assets/js/allscented.js && node --check assets/js/as-advisor.js
node OK
```

### 自检

```
$ php tools/verify-echo.php
...
RESULT: PASS (132 checks)
```

新增断言逐条证据：

```
PASS  recommendation_turn_limit() defaults to 10
PASS  ALLSCENTED_AI_RECO_TURN overrides the reco turn
PASS  turn 9 does not force a FINAL_TURN prompt
PASS  turn 10 forces FINAL_TURN with 2-3 internal and 3-5 external ids
PASS  a post-reco turn at max_rounds closes without new products
PASS  the no-LLM worst path still returns non-empty recommendations
PASS  worst path fills 2+ internal and 3+ external picks
PASS  Echo topic-only closing returns non-empty scent recommendations
PASS  topic-only closing reports zero draws but still recommends
PASS  Echo close endpoint accepts a token-less topic-only request
PASS  homepage renders three whole-card anchors
PASS  each homepage card href carries the persona param
PASS  homepage cards contain no nested anchors
PASS  the inner guide CTA is a span, not a second anchor
PASS  rendered homepage HTML contains zero CJK characters
PASS  early-reco label is the shared English copy
PASS  EARLY_LABEL renders on round 0 in allscented.js
PASS  as-advisor.js requests the early option from the first render
PASS  Echo offers Show me scents now on the topic screen and every reading turn
PASS  Echo early close falls back to a topic-only request when no card was drawn
PASS  rendered AI synthesis HTML contains zero CJK characters
```

### 离线预览

```
$ php tools/preview-echo.php --rounds=4
exit=0
bytes=3163169
```

预览包含四轮抽牌、Echo 操作区与 early close 按钮；未连接外网、未写生产数据。

### Diff 清洁度

```
$ git diff --check
diff-check clean
```

## 5. 红线核对

- `match_external()` 未改动；本次只改推荐触发时机、选项渲染与角色卡链接。
- `page-ai-synthesis.php` 的 SEO/FAQ/schema 区块未改；只加角色选择区标记与自动启动后的隐藏/滚动逻辑。
- 前台渲染零 CJK：首页与 AI Synthesis 页均有断言覆盖。
- `header.php` / `footer.php` / `woocommerce/` 未改。
- 未 push、未打 tag、未建 Release。

## 6. Commit 状态

`git add` / `git commit` 被环境阻止，`.git` 为只读挂载：

```
fatal: Unable to create '/tmp/codex-projects/allscents-theme/.git/index.lock': Read-only file system
```

所有改动与报告保留在工作区；未 push、未打 tag、未建 Release。目标 commit message：

```
fix(ux): whole-card persona links on mobile + always-available early recommendations + round-10 reco
```
