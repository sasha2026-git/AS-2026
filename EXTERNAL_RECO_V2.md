# 站外商品目录 v2 接入报告（v1.17.0）

日期：2026-12-05
分支：`site-allscented`
范围：Luná / Echo / Sage 共用站外商品目录、上下文推荐、档位覆盖、慈善标注与前端卡片。

## 1. 目录落库

`inc/as-ai/data/external-catalog.json` 由 v2 调研文件生成，保留 `_meta` / `_note`。

| 项目 | 结果 |
|---|---|
| 文件内商品 | 26 条 |
| 参与推荐 | 25 条（`confidence: verified`） |
| 排除条目 | `ext-108`（Aveda 限量 Pink Ribbon 护手霜，季节性 SKU，`confidence: unverified`） |
| 可推荐档位 | low 9 / mid 8 / high 8 |
| 慈善款（可推荐） | `ext-106`、`ext-116`、`ext-126` |

`ext-108` 保留在文件中供参考，并写入 `excluded_reason`；读取层 `external_catalog()` 会过滤所有 `confidence === 'unverified'` 与空 `url` 的条目，因此不会进入模型目录文本或推荐结果。

### 字段映射

| v2 来源 | 目标 schema | 处理 |
|---|---|---|
| `id/brand/name/retailer/url` | 同名 | 原样保留 |
| `affiliate_url` | `affiliate_url` | 无则空字符串 |
| `category[]` | `category[]` | 原样 |
| `notes[]` | `notes[]` | 原样 |
| `mood[] + occasion[] + scent_family + format` | `tags[]` | 合并、小写、去重 |
| `price_usd` | `price_usd` | float |
| `price_label` | `price_label` | 原文保留，不换算 |
| `tier` | `tier` | 仅 `low/mid/high` |
| `format` | `format` | 小写 |
| `scent_family` | `scent_family` | 小写 |
| `mood[] / occasion[]` | 同名 | 原样 |
| `why_hint` | `why_hint` | 原文保留 |
| `charity` | `charity` | `{program, beneficiary, url, claim}` 校验；`claim` 原文不改写 |
| `confidence` | `confidence` | 读取时只放行 verified |
| 品牌色 | `brand_color` | 同品牌稳定映射到品牌色板，不统一填 `#1c1c1c` |

`_note` 已注明：价格为 2026-12-03 的典型美国零售价，发布前必须复核；`confidence=verified` 只表示商品页/ASIN 当时可访问，不代表价格永久有效。

## 2. 目录解析与模型文本

`inc/as-ai/class-upstream.php::external_catalog()`

- 兼容旧扁平数组与新 `{items:[...]}` 两种格式。
- `price_usd` 归一为 float；非法 `tier` 按价格回退；`charity` 缺字段或非 http(s) URL 时归一为 `null`。
- 过滤空 `url` 与 `confidence === 'unverified'`。
- 最终条目的 `confidence` 固定为 `verified`（因为未验证条目已被过滤）。

`external_block()` 字段顺序：

```text
id | brand | name | tier | price_label | scent_family | notes | mood | occasion | why_hint | charity?
```

并明确写入模型规则：回复中不得输出商品 URL；价格只能逐字引用 `price_label`，不得换算、合计、打折或编造库存/可得性。

## 3. 打分公式

`match_external(persona, history, message, recommendations, quote, min, max, seed)` 统一服务三个角色与 Echo 收尾。

### 3.1 上下文信号

| 信号 | 识别词（示例） | 影响 |
|---|---|---|
| 睡眠/夜间 | `sleep`, `night`, `unwind`, `wind down`, `can't switch off`, `insomnia`, `before bed` | 家族加权 resinous / soft woody / powdery；citrus 与 bright/awake/energized mood 罚分 |
| 专注/工作 | `focus`, `work`, `desk`, `morning`, `deadline`, `study` | 家族加权 citrus / herbal |
| 空间/客流 | `lobby`, `hotel`, `store`, `open space`, `traffic`, `office`, `reception`, `showroom`, `restaurant` | 大规格（3-wick / 18oz+ / large jar / large bottle）+4 |
| 无火 | `no candle`, `candle-free`, `no flame`, `flameless` | candle 格式 −8 |

### 3.2 基础分

```text
score = 家族匹配 ×3
      + mood 命中 ×2
      + occasion 命中 ×2
      + format 文本命中 ×1
      + 空间上下文大规格 ×4
      + 模型点名（recommendations / 对话中出现品牌或商品名）×2
      − 睡眠 citrus/bright 冲突 ×6
      − 无火场景 candle 冲突 ×8
      + 角色偏置
```

### 3.3 角色偏置

| 角色 | 偏置 |
|---|---|
| `luna` | 慈善款 +3；resinous / soft woody / green floral +2；≤$120 +1.5；low/mid +0.5。选择阶段强制：至少 1 条慈善款、至少 2 条 ≤$120（候选足够时） |
| `sage` | mid/high +1.5；大规格 +3；soft woody/smoky +2.5；amber notes +1.5（resinous + amber 再 +2）。选择阶段强制：至少 2 条 mid/high，空间场景至少 1 条大规格 |
| `echo` | 按牌面元素：Fire → smoky/amber/resin；Water → aquatic/green floral；Air → citrus/powdery；Earth → woody/resinous。匹配家族 +4，匹配具体 note 再 +1；选择阶段强制至少 1 条元素命中 |

### 3.4 选择与档位

- 目标 4 条（`min=3`, `max=4/5`）。
- 单档最多 2 条；候选足够时 low / mid / high 各至少 1 条。
- 先放角色必选项，再补齐缺失档位，最后按分数补足到目标条数。
- 候选不足时才降级，但仍尽量跨档。

### 3.5 理由生成

每条固定输出：

```text
why_notes  = 目录 why_hint 改写 + 当前上下文 + 具体 note + 牌面（Echo）
why_ritual = ≤20 词的可执行动作（空间 + 时长）
why_caveat = 不适合的场景/人群
why_read   = "Why this pairing: … Ritual: … Caveat: …"
```

`why_hint` 只作为起点，必须拼接当前场景（夜间/桌面/大堂）与具体 note；同一句不会跨场景复用。

## 4. 三角色差异证据（真实输出）

上下文：
- `sleep`: “I can't switch off at night”
- `focus`: “I need to focus at my desk in the morning”
- `lobby`: “We are scenting a hotel lobby with constant traffic”

### Luná

- **sleep** — `ext-116` Hope Fragrances Hope Scented Candle · MID · $75 · powdery
  - why_notes: Bedroom candle for low evenings; white florals and musk slow the room down, and the profit goes to depression research. For the wind-down you described at night, the white florals note is the part that fits, and your The Star card points its Water element toward powdery.
  - why_ritual: Light it 20 minutes before bed in the bedroom, then blow it out.
  - why_caveat: Not ideal in a small room with pets or around anyone scent-sensitive.
- **focus** — `ext-106` Plant Therapy Sweet Orange Essential Oil 10 mL · LOW · $8.99 · citrus
  - why_notes: Three drops in a diffuser by the front door; orange peel brightens a dim entry and children stop noticing the rain. For the focused desk stretch you described, the sweet orange peel note is the part that fits, and your The Magician card points its Air element toward citrus.
  - why_ritual: Add three drops to the diffuser for a 30-minute morning block.
  - why_caveat: Avoid it if you want a quiet, low-scent room or dislike bright citrus.
- **lobby** — `ext-109` Yankee Candle Balsam & Cedar 3-Wick Tumbler 14.5 oz · LOW · $32 · resinous
  - why_notes: Fill the living room for a tree-trimming afternoon; balsam, cedar and juniper warm the room like a fireplace. For the larger, busier room you described, the balsam note is the part that fits, and your The Emperor card points its Earth element toward resinous.
  - why_ritual: Light it in the lobby for the first hour of arrivals.
  - why_caveat: Not ideal in a small room with pets or around anyone scent-sensitive.

### Sage

- **sleep** — `ext-122` Byredo Gypsy Water Eau de Parfum 50 mL · HIGH · $220 · soft woody
  - why_notes: Weekend morning scent; pine, lemon and amber smell like a cabin porch and stay close under a sweater. For the wind-down you described at night, the pine needle note is the part that fits, and your The Star card points its Water element toward soft woody.
  - why_ritual: Apply one spray at the wrist before you leave, then check it at midday.
  - why_caveat: Skip it in scent-free offices or around people who dislike perfume.
- **focus** — `ext-112` NEST New York Grapefruit 3-Wick Candle 21.2 oz · MID · $72 · citrus
  - why_notes: Open-plan living room, first cool evening: three wicks push grapefruit to the hallway within twenty minutes. For the focused desk stretch you described, the pink pomelo grapefruit note is the part that fits, and your The Magician card points its Air element toward citrus.
  - why_ritual: Light it at the desk for one 25-minute work block, then pause.
  - why_caveat: Avoid it if you want a quiet, low-scent room or dislike bright citrus.
- **lobby** — `ext-112` NEST New York Grapefruit 3-Wick Candle 21.2 oz · MID · $72 · citrus
  - why_notes: Open-plan living room, first cool evening: three wicks push grapefruit to the hallway within twenty minutes. For the larger, busier room you described, the pink pomelo grapefruit note is the part that fits, and your The Emperor card points its Earth element toward citrus.
  - why_ritual: Light it in the lobby for the first hour of arrivals.
  - why_caveat: Avoid it if you want a quiet, low-scent room or dislike bright citrus.

### Echo

- **sleep** — `ext-113` Diptyque Baies Candle 6.5 oz · MID · $74 · green floral
  - why_notes: Dinner-party candle: blackcurrant leaf and rose settle over the table, then soften to jam as the plates clear. For the wind-down you described at night, the blackcurrant leaf note is the part that fits, and your The Star card points its Water element toward green floral.
  - why_ritual: Light it 20 minutes before bed in the bedroom, then blow it out.
  - why_caveat: Not ideal in a small room with pets or around anyone scent-sensitive.
- **focus** — `ext-105` NEST New York Grapefruit Votive Candle 2 oz · LOW · $20 · citrus
  - why_notes: Small desk-side burn for gray afternoons; pink grapefruit lifts the air and sharpens the room without sweetness. For the focused desk stretch you described, the pink pomelo grapefruit note is the part that fits, and your The Magician card points its Air element toward citrus.
  - why_ritual: Light it at the desk for one 25-minute work block, then pause.
  - why_caveat: Avoid it if you want a quiet, low-scent room or dislike bright citrus.
- **lobby** — `ext-109` Yankee Candle Balsam & Cedar 3-Wick Tumbler 14.5 oz · LOW · $32 · resinous
  - why_notes: Fill the living room for a tree-trimming afternoon; balsam, cedar and juniper warm the room like a fireplace. For the larger, busier room you described, the balsam note is the part that fits, and your The Emperor card points its Earth element toward resinous.
  - why_ritual: Light it in the lobby for the first hour of arrivals.
  - why_caveat: Not ideal in a small room with pets or around anyone scent-sensitive.

## 5. 慈善标注示例

Luná 在同一 `hotel lobby` 场景中的完整集合包含 `ext-106` 与 `ext-126`（慈善款），满足“至少 1 条慈善”。卡片前端只显示：

```text
Supports: Hope for Depression Research Foundation
```

`claim` 在服务端原文照录，不做改写或夸大：

```text
100% of net profits donated to depression research (brand-stated on hopefragrances.com, checked 2026-12-03)
```

其他慈善条目：
- `ext-106` — `Planting Kindness`：`$5 from every bottle of the monthly featured oil is donated; this SKU's inclusion rotates monthly - verify before publishing`
- `ext-126` — `Florence Nightingale White Rose Appeal`：`A share of White Rose sales supports the Florence Nightingale Foundation appeal; confirm current-year terms before publishing`

## 6. Echo 收尾同步

`inc/echo-reading-service.php` 不再维护第二套评分循环：

- `allscented_echo_external_catalog()` 直接委托 `AllScented_AI_Upstream::external_catalog()`。
- `allscented_echo_external_picks()` 调用 `match_external('echo', …, $seed)`，`$seed` 由牌面 tone、关键词、牌名、元素与主题组成。
- 收尾 `external_cards` 使用同一套档位覆盖、元素加成、三段理由与慈善字段。

## 7. 前端展示

- `assets/js/as-advisor.js`：外部卡片显示 `price_label`、`Low/Mid/High` 档位标签、`Supports: <program>`；`why_notes/why_ritual/why_caveat` 分三段使用现有 reason 样式；保留 quote。
- `assets/js/allscented.js`：`catalogToExternalCard()` 透传 v2 字段；`buildExternalCard()` 显示价格、档位、慈善行与三段理由。
- `assets/css/as-advisor.css` 与 `style.css`：新增 meta/tier/charity 样式，`min-width:0`、`overflow-wrap:anywhere`，375px 不溢出。
- 前端不拼商品内容；除链接 URL 外只展示服务端字段。

375px 静态卡片实测（Chromium headless，344px 内容容器等价宽度）：

```text
as-advisor card: 375x375
echo card:       375x375
```

## 8. 验收输出

```text
$ php -l inc/as-ai/class-upstream.php && php -l inc/echo-reading-service.php
No syntax errors detected in inc/as-ai/class-upstream.php
No syntax errors detected in inc/echo-reading-service.php

$ node --check assets/js/as-advisor.js && node --check assets/js/allscented.js
（无输出，退出码 0）
```

`php tools/verify-echo.php` 新增断言全部 PASS：

```text
PASS  external catalog loads at least 20 eligible picks with 6+ per tier
PASS  same context produces different pick sets for luna, sage and echo
PASS  every recommendation set spans at least two price tiers
PASS  sleep context recommends no citrus-family product
PASS  space context recommends at least one large-format product
PASS  luna recommends at least one charity-linked product when available
PASS  every pick has why_notes/why_ritual/why_caveat and names a catalog note
PASS  every pick has a real URL and no unverified entry survives filtering
PASS  external catalog and recommendations contain zero CJK
...
RESULT: PASS (111 checks)
```

原有 102 项未回退，新增 9 项后共 111 项。

```text
$ php tools/preview-echo.php --rounds=4
（生成完整 HTML，退出码 0）
```

## 9. 价格与发布复核

**价格必须在上线前逐条复核。** 本次只搬运调研文件中的 `price_usd` / `price_label`，没有新增商品、没有编造价格，也未把价格写入任何前端硬编码。`_note` 与慈善 `claim` 中已保留“发布前复核/确认当前年度条款”的提醒。季节性 SKU `ext-108` 因 `confidence: unverified` 被排除；若日后复核通过，改回 `verified` 即可参与推荐。

本任务未 push、未打 tag、未创建 Release，也未部署。

**Commit 状态**：工作区 `.git` 以只读方式挂载，`git add` 返回 `fatal: Unable to create '.git/index.lock': Read-only file system`，因此工作区内无法直接生成 commit，也未留下 `index.lock`。

为便于后续合入，已在临时克隆中用同一补丁创建提交（父提交 `d758ce1`），并导出 `/tmp/allscents-v1.17.0.bundle`。工作区文件与该提交树逐文件一致；待 `.git` 可写后可直接应用 `/tmp/allscents-v1.17.0.patch`，或从 bundle fetch 后快进。
