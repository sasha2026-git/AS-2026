# Persona Citation Removal v1 (v1.15.2)

日期：2026-12-04
分支：`main`（当前分支，本地提交）
范围：Luná / Echo / Sage 三角色「不引用书名、作者、研究」规则落地；Luná 内容引用内化。

## 1. 改动总览

| 文件 | 改写 / 处理条数 | 说明 |
|---|---:|---|
| `content/luna-content-en.json` | 38 条正文 + 1 条 meta 规则 | 31 张选项知识卡 + 7 条产品 mechanism；删除全部括号出处 |
| `inc/luna-content-data.php` | 38 条 | 由 `php tools/build-luna-content.php` 重新生成，不手改 |
| `page-ai-synthesis.php` | 4 条 | 清除 ACF 缺失时的 Luná fallback 书名与括号标签 |
| `functions.php` | 4 条 | 清除 ACF 默认字段中的同类 fallback 书名与括号标签 |
| `inc/as-ai/prompts/luna.md` | 1 个段落 + 2 处规则 | 删除「healing library」来源署名；加入不引用硬规则；去掉卡片标题引用要求 |
| `inc/as-ai/prompts/echo.md` | 1 条 | `## Forbidden` 加入统一「不引用」规则 |
| `inc/as-ai/prompts/sage.md` | 1 条 + 1 处规则 | 加入统一「不引用」规则；框架改为内部消化后转述 |
| `inc/as-ai/knowledge/*.md` | 0 条正文引用 | 现有正文无书名/作者；frontmatter 仅内部 `source: internal-draft`，已在拼 prompt 前剥离 |
| `content/echo-tarot-data-en.json` | 0 条 | 扫描未发现书名/作者/研究引用，无改动 |

说明：`content/luna-content-en.json` 中原有 38 处可识别出处（含 `What the Nose Knows`、`Clinical Aromatherapy`、`The Body Keeps the Score`、`The Fragrant Mind`、`The Complete Book of Essential Oils and Aromatherapy`），全部改为第一人称观察式表述；没有保留“研究显示/研究表明/依据某书”的替代表达。

## 2. 三组改写前后对照

### 对照 1：嗅觉适应（保留「间歇使用」的可执行信息）

原文：
> Olfactory adaptation means the same scent seems to disappear after a while; using it in intervals is what keeps a steady state smelling steady. (What the Nose Knows)

改写后：
> A scent you stop noticing is still there — your nose just stopped reporting it. Use it in short visits rather than all evening, and the room keeps its edge.

信息量保留：保留「适应后闻不到」的机制，也保留「间歇使用维持存在感」的具体做法；删掉书名，改为她自己的鼻子观察。

### 对照 2：睡前气味线索（保留「重复形成条件反射」的信息）

原文：
> A bedtime scent ritual works because a repeated smell becomes a conditioned sleep cue — the body learns to relax when it recognises it. (The Body Keeps the Score)

改写后：
> A bedtime smell becomes a cue if you use the same one at the same hour. The body starts to recognise it and loosens before the mind does. Keep it low, and let repetition do the work.

信息量保留：保留「同一气味 + 同一时间 + 重复」形成线索的机制，并补充「低强度」这一可执行边界；不再引用作者或书名。

### 对照 3：蜡烛仪式（保留「气味 + 动作」双重作用）

原文：
> Light it, watch the flame, take a breath: that three-step action engages the parasympathetic system — half the value of a candle is the scent, half is the gesture. (The Body Keeps the Score)

改写后：
> Light it, watch the flame, take a breath. Half the value of a candle is the scent; the other half is the gesture. The three-step action is what tells the body the day is closing.

信息量保留：保留三步动作、气味与手势各占一半价值、身体收到「收工」信号；去掉生理学名词与书名，改成可感知的收尾动作。

## 3. Prompt 改动

- `luna.md`：删除 `## Voice calibration (v2 — grounded in the healing library)` 下的三本书来源说明，改为三条行为准则：body before words / arrival is not analysis / name the state plainly。
- `luna.md`、`echo.md`、`sage.md`：`## Forbidden` 各加入同一条英文硬规则：
  `Citing sources: never name books, authors, studies, journals, page numbers, or frameworks. Speak from lived observation, not from a bibliography. If a concept matters, say it in your own words, concretely, as something you have noticed about scent and people.`
- `luna.md`：原「Cite knowledge by its card title」改为「用自己的话转述，不引用卡片标题或来源」，避免与不引用规则冲突。
- `sage.md`：原「When a framework is used, name it」改为「把框架翻译成平实商业语言，不作为具名外部来源」，避免与不引用规则冲突。
- `sage.md`：V1 knowledge snapshot 中具名框架列表改为「先场合、再受众、再强度/敏感度」的行为描述，不再输出框架名称。

## 4. Frontmatter 剥离

`inc/as-ai/class-upstream.php` 的 `build_messages()` 读取 `knowledge/*.md` 后先调用 `strip_frontmatter()`：匹配文件开头的 `--- ... ---` YAML 块并移除，只把正文拼进 `KNOWLEDGE_CARD`。已用反射单独验证：

```
$ php -r '... strip_frontmatter(luna.md) ...'
frontmatter stripped
# Calming Rituals
```

因此 `source:` 等内部溯源字段不会进入 system prompt；`knowledge/_provenance/` 目录仍可作为内部溯源例外，不参与门禁扫描。

## 5. Denylist 门禁

`tools/verify-echo.php` 新增 `verify_denylist_rules()`、`verify_denylist_scan_text()`、`verify_denylist_scan_value()` 和 `verify_strip_frontmatter()`。覆盖：

- `content/*.json`：解码后扫描全部字符串字段；
- `inc/echo-tarot-data.php`、`inc/luna-content-data.php`：扫描运行时数组并按字段路径定位；
- `inc/as-ai/prompts/*.md`：整文件扫描；
- `inc/as-ai/knowledge/*.md`：剥离 frontmatter 后扫描正文；`_provenance` 目录例外；
- `page-ai-synthesis.php`、`functions.php`：扫描 ACF/WooCommerce 缺失时的用户可见 fallback。

Denylist 至少包含任务指定项，并补充了实际出现的书名/作者：

```
《 》
The Body Keeps the Score / Body Keeps the Score / van der Kolk
What the Nose Knows / Avery Gilbert / Gilbert
Clinical Aromatherapy / Buckle
Mindfulness in Plain English / Gunaratana
Feeling Good / David Burns
Chemistry of Essential Oils
The Fragrant Mind / Worwood
Complete Book of Essential Oils / The Complete Book of Essential Oils and Aromatherapy
Proust
studies show / research shows / research says / according to (a|the) study|studies|research / experimental support
```

命中时打印 `文件 + 规则 + 命中词 + 100 字符上下文`，最终断言命中数为 0；任何命中都会使 `verify-echo.php` 返回非零。

## 6. 验收输出

```
$ php -l inc/echo-reading-service.php inc/as-ai/class-upstream.php
No syntax errors detected in inc/echo-reading-service.php
No syntax errors detected in inc/as-ai/class-upstream.php

$ node --check assets/js/allscented.js
(exit 0)

$ php tools/verify-echo.php
...
PASS  CJK scan: 0 hits across all Echo + Luná renderable fields
PASS  Denylist scan: no book/author/research citations in rendered content or prompts
========================
RESULT: PASS (94 checks)

$ php tools/preview-echo.php --rounds=4 > /tmp/echo-preview-v1152.html
preview_bytes=3146858
preview_CJK=0
preview_denylist_hits=0

$ grep -rnE "What the Nose Knows|Clinical Aromatherapy|Body Keeps|van der Kolk|Gilbert" content inc/as-ai/prompts inc/as-ai/knowledge | grep -v _provenance
(no output; exit 1)
```

补充：全量 `php -l` 79 个 PHP 文件 PASS；`git diff --check` clean。

## 7. 边界

- 未改推荐逻辑、交互流程、页面路由或 WooCommerce 模板。
- 未引入新依赖。
- 未改 `header.php`、`footer.php`、`front-page.php`、`page-the-atelier.php`、`woocommerce/`。
- 未 push、未打 tag、未建 Release；仅本地 commit。
