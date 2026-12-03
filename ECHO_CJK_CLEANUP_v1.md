# 收尾修复报告 · Echo 残留中文 + 元素权重 bug

> 分支：`fix/echo-ux`（在合并 commit `968b743` 上继续）
> 日期：2026-12-03
> 范围：发布前最后一道渲染层 CJK 清理 + 元素权重静默失效修复
> 状态：**未 push / 未打 tag / 未建 Release / 未部署**

---

## 1. 结论

| 验收项 | 结果 |
|---|---|
| `php -l`（8 个指定文件） | 全部 `No syntax errors` |
| `node --check`（`allscented.js` / `as-advisor.js`） | 通过 |
| `php tools/verify-echo.php` | **PASS (82 checks)**，含新增元素权重断言 |
| `php tools/preview-echo.php --rounds=4` | 退出 0，stderr 空 |
| 预览 HTML CJK 扫描 | **0**（echo / luna / crisis 三种模式均为 0） |
| 源文件 CJK 残留（指定文件） | 0（例外见 §7） |

---

## 2. `inc/echo-draw-service.php`（13 行中文，逐条处理）

### 2.1 牌面正逆位标签（L228 → L236）

牌面正面与解读标题都直接渲染 `orientation_label`（`assets/js/allscented.js:1993`、`:2023`）。

| | 值 |
|---|---|
| 修改前 | `$orientation === 'upright' ? '正位' : '逆位'` |
| 修改后 | `allscented_echo_orientation_label($orientation)` → `Upright` / `Reversed` |

### 2.2 `intro` 兜底默认值（L250–259 → L255–268）

正常情况下由内容层覆盖；但兜底一旦触发就会露中文，现全部改为批准口径的英文：

| key | 修改前 | 修改后 |
|---|---|---|
| `greeting` | 我是 Echo。先选一个主题… | `I'm Echo. Pick a topic, or write your question in your own words. Then you'll draw one of three face-down cards.` |
| `question` | 今天想问哪一块？ | `What would you like to ask about today?` |
| `free_placeholder` | 或者，用一句话写下你的问题 | `Or write your question in one sentence` |
| `free_submit` | 开始抽牌 | `Start the draw` |
| `draw_hint` | 从三张牌背里选一张。 | `Choose one of the three card backs.` |
| `deepen` | 往深看 · 再抽一张 | `Go deeper — draw another` |
| `close` | 到这里，收尾 | `That's enough — close the reading` |
| `relation_label` | 牌间关系 | `How these cards talk to each other` |
| `closing_label` | 收尾 · 香气方向 | `Closing · Scent direction` |
| `progress` | 第 {drawn} 张 / 最多 {max} 张 | `Card {drawn} of up to {max}` |

### 2.3 重复定义统一

`allscented_echo_orientation_label()` 原先在 `inc/echo-reading-service.php:87` 重复定义。现已删除该副本，**唯一定义在 `inc/echo-draw-service.php:133`**，所有 6 个调用点统一：

- `inc/echo-draw-service.php:236`（牌面 public payload）
- `inc/echo-reading-service.php:216`（解读正文）
- `inc/echo-reading-service.php:230`（解读 payload）
- `inc/echo-reading-service.php:944`
- `inc/echo-reading-service.php:1090`
- `inc/echo-reading-service.php:1133`

验证：`grep -rn "function allscented_echo_orientation_label"` 仅剩 1 处。

---

## 3. 元素权重 bug（L106–111）

### 3.1 根因

牌库 `inc/echo-tarot-data.php` 的元素值已是英文 `Fire / Air / Water / Earth`，但权重函数仍用中文键：

```php
$boosted_elements = array('火', '风');   // morning
$boosted_elements = array('水', '土');   // afternoon
```

`in_array($card['element'], $boosted_elements, true)` 永远为 `false`，早晨/下午加权彻底静默失效。

### 3.2 修复

```php
$boosted_elements = array('Fire', 'Air');    // morning
$boosted_elements = array('Water', 'Earth'); // afternoon
```

### 3.3 修复前后数值对比（小阿卡纳，round 1，base 28×1000=28000，命中×1.08）

| element | morning 前 | morning 后 | afternoon 前 | afternoon 后 | night |
|---|---|---|---|---|---|
| Fire  | 28000 | **30240** | 28000 | 28000 | 28000 |
| Air   | 28000 | **30240** | 28000 | 28000 | 28000 |
| Water | 28000 | 28000 | 28000 | **30240** | 28000 |
| Earth | 28000 | 28000 | 28000 | **30240** | 28000 |

修复前四种元素在 morning/afternoon 全部为 28000（无任何加成），修复后仅有目标元素被加权。

### 3.4 回归断言

`tools/verify-echo.php` 新增（不是字符串检查，而是实际权重比较）：

- `deck exposes minor cards for all four English element keys`
- `morning weights Fire above afternoon`
- `morning weights Air above afternoon`
- `afternoon weights Water above morning`
- `afternoon weights Earth above morning`

另新增渲染层 CJK 回归：`CJK scan: base Echo config and card payload are English`。

---

## 4. 模型输入层（prompts / knowledge）

### 4.1 `inc/as-ai/prompts/luna.md`

- L50 第 9 条：删除中文示例与双语规则，改为
  `**Language purity.** Reply in English only. Never output CJK characters, Chinese scent terms, or bilingual glosses.`
- L22 Tone rule：`Mirror the user's language (English or Chinese)…` → `Reply in English only, even if the user writes in another language. Do not switch languages.`

### 4.2 `inc/as-ai/knowledge/*.md`

三个知识库 frontmatter 同步修正（echo/sage 也存在同一问题）：

- `source: internal-draft (待核实)` → `source: internal-draft (unverified)`

扫描结果：`inc/as-ai/prompts/*.md` 与 `inc/as-ai/knowledge/*.md` 的 CJK 计数均为 **0**。

---

## 5. `inc/as-ai/class-redact.php` / `class-upstream.php` 逐行判断

原则：**代码注释可保留中文；进入模型输入或用户输出的字符串必须英文**。这两个文件没有中文注释，CJK 全部是**用户输入侧的检测词表**，不进入输出。

### 5.1 `class-redact.php`（CJK 20 字符，3 行）

| 行 | 内容 | 性质 | 处理 |
|---|---|---|---|
| L34 | `订单号?\|order no…` | 识别中文订单号并替换为 `[ORDER]` | 保留 |
| L35 | `我叫\|我的名字是\|my name is…` | 识别中文姓名并替换为 `[NAME]` | 保留 |
| L53 | `省\|市\|区\|县\|路…` | 识别中文地址并整行替换为 `[ADDRESS]` | 保留 |

这些正则**必须含 CJK 才能脱敏 CJK 输入**；替换结果固定为 `[ORDER]/[NAME]/[ADDRESS]`（ASCII），不会把中文写回模型或页面。删除反而会造成 PII 泄漏，故作为合理例外保留。

### 5.2 `class-upstream.php`（CJK 101 字符，11 行）

| 行 | 内容 | 性质 | 处理 |
|---|---|---|---|
| L597 | `直接给\|推荐什么\|…` | `is_recommendation_request()` 判断用户是否要求直接推荐 | 保留 |
| L944–954 | `keyword_groups()` 各分类的中文同义词 | 对用户文本做 `text_has_any()` 布尔匹配，用于商品打分 | 保留 |

`keyword_groups()` 只被 `text_has_any()` 消费，命中结果仅影响排序权重；匹配到的中文词不会被拼接进 chosen products / prompt / 输出。见 `class-upstream.php:798`、`:859`：`if (self::text_has_any(...))` 后面只做布尔分支。故保留为功能匹配词表。

---

## 6. `functions.php` 与 `style.css`

### 6.1 `functions.php`：中文只在注释，不进前台

用户预估约 526 行中文，实际 token 扫描结果（`token_get_all`）：

```
CJK chars by token type:
  T_COMMENT        49
  T_DOC_COMMENT    231
Non-comment CJK tokens: 0
```

即 **280 个 CJK 字符全部位于 `//` 与 `/** */` 注释中，没有任何中文出现在字符串字面量、HTML 片段或其他 token 里**。因此不存在中文 ACF 字段标签；更不可能进入前台 HTML/JS/CSS。

代表性行号（均为注释）：

- L2 `// 防御 WooCommerce 后台设置页 PHP memory_limit…`
- L21 `// Push to GitHub → tag → Release → WP 后台一键更新`
- L243–245 `/** 清洗 Shopify 导入的产品长描述… */`
- L4686 `// WooCommerce 产品详情页模板切换 (?tpl=stitch)`
- L4696 / L4700 `// 页眉 / 页脚 可视化编辑…`
- L5198–5210、L5391–5393 同上，均为说明性注释

结论：保留不动；证明为「PHP token 层面 0 个非注释 CJK」。

### 6.2 `style.css`

L32 版本注释翻译为英文：
`v1.10.12 - migration fix: replace legacy IP-based ACF/body links with the site domain`
`style.css` CJK 计数现为 **0**。

---

## 7. 渲染层 CJK = 0 证据

`tools/preview-echo.php` 使用 `allscented_echo_public_config_en()`，并将 `preview_json()` 的 `JSON_UNESCAPED_UNICODE` 去掉，使危机检测词以 `\uXXXX` 形式进入 JS（功能等价，但源码字节不含 CJK）。

```
echo mode:   0
luna mode:   0
crisis mode: 0
```

`page-ai-synthesis.php` 同步去掉 Luná payload 的 `JSON_UNESCAPED_UNICODE`：

```php
// Non-ASCII stays JSON-escaped: crisis-detection keywords must reach the browser
// without putting CJK characters into the rendered HTML source.
$luna_content_json = wp_json_encode(allscented_luna_public_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
```

说明：`allscented_luna_public_config()` 含 46 个 CJK 字符（危机关键词），转义后浏览器 `JSON.parse` 得到相同字符串，检测逻辑不变，但 HTML 源码不再出现 CJK。`inc/ai-safety.php` 与 `inc/luna-content-data.php` 的关键词本身已用 `\u{...}` 转义存储，grep 计数为 0，无需改动。

---

## 8. 验收输出（原样）

```
=== php -l ===
No syntax errors detected in inc/echo-draw-service.php
No syntax errors detected in inc/echo-reading-service.php
No syntax errors detected in inc/echo-ajax.php
No syntax errors detected in inc/ai-safety.php
No syntax errors detected in page-ai-synthesis.php
No syntax errors detected in functions.php
No syntax errors detected in inc/as-ai/class-redact.php
No syntax errors detected in inc/as-ai/class-upstream.php

=== node --check ===
node checks OK

=== verify-echo ===
...
PASS  deck exposes minor cards for all four English element keys
PASS  morning weights Fire above afternoon
PASS  morning weights Air above afternoon
PASS  afternoon weights Water above morning
PASS  afternoon weights Earth above morning
...
PASS  CJK scan: base Echo config and card payload are English
PASS  CJK scan: 0 hits across all Echo + Luná renderable fields
========================
RESULT: PASS (82 checks)

=== preview-echo --rounds=4 ===
preview exit=0 bytes=3133705
--- preview stderr ---

=== preview CJK scan ===
echo mode: 0
luna mode: 0
crisis mode: 0
```

### 源文件 CJK 计数

```
inc/echo-draw-service.php              0
inc/echo-reading-service.php           0
inc/echo-ajax.php                      0
inc/ai-safety.php                      0
assets/js/allscented.js                0
assets/js/as-advisor.js                0
page-ai-synthesis.php                  0
inc/as-ai/class-redact.php             20   ← 例外：输入侧 PII 检测正则
inc/as-ai/class-upstream.php          101   ← 例外：输入侧关键词匹配
style.css                              0
inc/as-ai/prompts/*.md: 0
inc/as-ai/knowledge/*.md: 0
```

---

## 9. 仍存在的例外与理由

| 文件 | CJK 字符 | 位置 | 理由 |
|---|---|---|---|
| `inc/as-ai/class-redact.php` | 20 | L34/L35/L53 | 用户输入侧 PII 检测正则，必须含中文才能脱敏；输出固定为 ASCII 占位符 |
| `inc/as-ai/class-upstream.php` | 101 | L597、L944–954 | 用户输入侧推荐意图/商品分类关键词匹配，仅产生布尔值，不进入 prompt/输出 |

除此之外，所有会进入前台 HTML/JS/CSS 或模型输入的字符串均为英文。

---

## 10. 红线遵守

- 未修改 `header.php` / `footer.php` / `front-page.php` / `page-the-atelier.php` / `woocommerce/`
- 未修改 `content/` 已批准英文内容源
- 未引入新依赖
- 仅本地 commit，未 push / 未打 tag / 未建 Release
