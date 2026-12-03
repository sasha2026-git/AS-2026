# AllScented 全站内容英文化 — 交付报告 v1

- 日期：2026-12-03
- 分支：`content/en-all`（基点 `origin/main` = `a877488`）
- 范围：Echo 塔罗 78 张牌 + UI / closing / safety + Luná 五轮内容与 7 个 SKU + 生成链 + CJK 硬校验
- 状态：**内容层完成，验收全绿；仅本地 commit，未 push / 未打 tag / 未部署**

## 1. 结论

内容层已经全部英文化，`php tools/verify-echo.php` 58 项 PASS，其中 CJK 扫描 **0 命中**。生成物完全由仓库内 `content/*.json` 重建，除 `meta.compiled_at` 外可逐字节复现。任务 B 仍持有渲染层文件（`inc/echo-reading-service.php`、`page-ai-synthesis.php`、`assets/js/allscented.js` 等），这些文件里的中文外壳尚未处理；**本分支不能单独上线**，需与任务 B 合并后再做整页验收。

提交：`content/en-all` 分支上的单个 commit（父 `a877488`，9 个文件；hash 见交付说明与 bundle）。

## 2. 覆盖率（逐项）

### Echo 塔罗

| 项目 | 应有 | 已完成 | 状态 |
|---|---:|---:|---|
| 大阿卡纳牌 | 22 | 22 | ✅ |
| 大阿卡纳 upright 主题变体（general / work / love / self） | 88 | 88 | ✅ |
| 大阿卡纳 reversed | 22 | 22 | ✅ |
| 大阿卡纳 anchor | 22 | 22 | ✅ |
| 大阿卡纳 tone（family / primary / backup） | 22 | 22 | ✅ |
| 小阿卡纳牌 | 56 | 56 | ✅ |
| 数字牌（Ace–Ten） | 40 | 40 | ✅ |
| 宫廷牌（Page / Knight / Queen / King） | 16 | 16 | ✅ |
| 小阿卡纳 upright / reversed | 56 / 56 | 56 / 56 | ✅ |
| 小阿卡纳 anchor | 56 | 56 | ✅ |
| 小阿卡纳 tone / domain / intensity / intensity_mode | 56 × 4 | 56 × 4 | ✅ |
| `minor_rules.suits` | 4 | 4 | ✅ |
| `minor_rules.numbers` | 10（A、2–10） | 10 | ✅ |
| `minor_rules.court`（name / role / temp / reversed） | 4 × 4 | 16 | ✅ |
| `minor_rules.reversed_rule` / `intensity_rule` / `court_rule` | 3 | 3 | ✅ |
| topics | 5 | 5 | ✅ |
| positions | 4 | 4 | ✅ |
| `ui` 字段（greeting / topics / positions / labels / buttons / hints 等） | 14 | 14 | ✅ |
| `free_input` | 2 | 2 | ✅ |
| `closing` 字段（scent_intro / why_format / sovereignty / no_thanks / energy_words_examples / sovereignty_line / caveat / why_read_prefix） | 8 | 8 | ✅ |
| `safety` 字段（crisis_keywords_trigger / crisis_card / action / note） | 4 | 4 | ✅ |

### Luná

| 项目 | 应有 | 已完成 | 状态 |
|---|---:|---:|---|
| 轮次 | 5 | 5 | ✅ |
| 选项组（6 / 6 / 7 / 6 / 6） | 31 | 31 | ✅ |
| `catch` 接住情绪句 | 31 | 31 | ✅ |
| `knowledge` 知识卡 | 31 | 31 | ✅ |
| SKU | 7 | 7 | ✅ |
| SKU 字段（name / price / mechanism / match / ritual / family / notes） | 49 | 49 | ✅ |
| `closing_suffix` | 1 | 1 | ✅ |
| `crisis_copy` | 1 | 1 | ✅ |
| `summary_rule` / `why_rule` | 2 | 2 | ✅ |

**关于「37 组」**：任务书写的是 37 组，但已批准的源文件 `luna-content-upgrade-v1.md` §A 实际是 6 + 6 + 7 + 6 + 6 = **31 组**（逐行核对表格行数）。本次按源文件 100% 覆盖 31 组，没有自行补写 6 组，也没有删减。若 37 来自另一个版本，需要提供该版本源文件后再补译。

## 3. 结构契约核对

- 22 张大阿卡纳均保留：`n`、`name`、`element`、`archetype`、`keywords`、`upright{general,work,love,self}`、`reversed`、`anchor`、`tone{family,primary,backup}`。
- 56 张小阿卡纳均保留：`n`、`name`、`element`、`archetype`、`keywords`、`upright`、`reversed`、`anchor`、`tone`，另带 `suit`、`rank`、`domain`、`intensity`、`intensity_mode`、`court_note` 供组合矩阵使用。
- `name` 是唯一可渲染牌名，全部为英文字面牌名（`The Fool`、`Three of Cups`、`King of Pentacles` 等）；78 个牌名唯一、无 CJK。
- 本版**没有**输出 `name_cn` / `name_en` 对照键；生成文件头已写明：`name` 是唯一可渲染牌名，任何 comparison-only Chinese-name 字段都是 internal 且 **NEVER RENDERED**。
- 生成器额外输出的 `id` / `is_major` / `suit` / `rank` 是原有运行时字段（抽牌、去重、关系段依赖），未改动契约字段名。
- 构建器对 `minor_rules` 做了结构门禁：4 个宫廷 rank 必须有 `name/role/temp/reversed`，数字牌 A–10 必须有 `upright/reversed/intensity`；任一为空即构建失败。

## 4. 翻译取舍（中英对照，5 条）

以下改写不是「逐字直译」，目的是让英文读起来像母语香氛品牌文案，而不是翻译稿。

1. **The Fool / work**
   - 中：`把'先试三个月'说出口，别把一辈子押上去。`
   - 英：`say 'let's try it for three months' out loud instead of betting everything.`
   - 取舍：直译 "say out 'try three months first'" 不像英文里会说的话；改成带引号的口语 `let's try it for three months`。`别把一辈子押上去` 直译 "bet a lifetime" 过于 melodrama，用 `betting everything` 保留赌注感但不夸张。

2. **The Devil / general**
   - 中：`那条链子是虚的——你低头看一眼就会发现它拴不住你。`
   - 英：`That chain is fake. Look down once and you'll see it can't actually hold you.`
   - 取舍：`虚的` 不是 "empty"，这里指心理上的假束缚，用 `fake` 更准；拆成两个短句，保留「低头看一眼」的动作感。

3. **The Moon / anchor**
   - 中：`把最担心的写下来，逐条标注'事实/想象'，只处理事实项。`
   - 英：`Write down the biggest worry. Tag each line 'fact' or 'imagination.' Act only on facts.`
   - 取舍：`逐条` 用 `each line` 承接「写下来」；`只处理事实项` 从名词短语改成动作句 `Act only on facts`，更像可执行指令。

4. **Luná / Racing catch**
   - 中：`racing 的感觉像脑子关不掉——不是你不想停，是神经系统还踩在油门上。`
   - 英：`Racing feels like a mind you can't switch off. It isn't that you won't stop — your nervous system still has its foot on the gas.`
   - 取舍：`脑子关不掉` 用英文固定搭配 `a mind you can't switch off`；`踩在油门上` 用同义习语 `foot on the gas`，避免直译 "stepping on the accelerator" 的机翻感。

5. **Luná / Leopard Glass Candle ritual**
   - 中：`这 3 口气是给神经系统的'下班打卡'。`
   - 英：`Those three breaths are the nervous system's clock-out.`
   - 取舍：`打卡` 在英文里没有一一对应词；`clock-out` 两个词就保留了「工作结束 / 切换状态」的隐喻，比 `check-in` 更贴合「下班」。

## 5. CJK 硬校验

校验器：`tools/verify-echo.php` 中的 `verify_cjk_scan()`。

- 扫描范围：`inc/echo-tarot-data.php` 全字段、`inc/luna-content-data.php` 全字段，以及两份 `content/*.json` 源文件。
- 字符集：`\p{Han}`、平假名、片假名、Hangul、CJK 标点 `U+3000–U+303F`（含 `，。「」（）` 等）、全角形式 `U+FF00–U+FFEF`。
- 失败行为：打印 `文件[字段路径] [命中字符] 片段`，退出码 1。
- 白名单：本版**零豁免**。没有 `*_cn` 对照键，因此不需要、也没有为 `*_cn` 开白名单；代码注释不在数据文件中，不参与扫描。若后续有人加入 `*_cn`，会被直接判 FAIL，除非同时提交「该键不进渲染路径」的证明。
- 构建期同样 fail-closed：`tools/build-echo-content.php` 与 `tools/build-luna-content.php` 都会递归扫描输入 JSON，命中 CJK 即拒绝生成，避免校验脚本被绕过。

实测输出：

```text
$ grep -cP '[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}\x{3000}-\x{303f}\x{ff00}-\x{ffef}]' content/echo-tarot-data-en.json content/luna-content-en.json inc/echo-tarot-data.php inc/luna-content-data.php
content/echo-tarot-data-en.json:0
content/luna-content-en.json:0
inc/echo-tarot-data.php:0
inc/luna-content-data.php:0

$ php tools/verify-echo.php | grep -i 'CJK scan'
PASS  CJK scan: 0 hits across all Echo + Luná renderable fields
```

## 6. 生成命令与可复现步骤

```bash
cd /root/.openclaw/workspace-business/codex/as-2026-content

php tools/build-echo-content.php \
  --json=content/echo-tarot-data-en.json \
  --out=inc/echo-tarot-data.php

php tools/build-luna-content.php \
  --json=content/luna-content-en.json \
  --out=inc/luna-content-data.php

php -l inc/echo-tarot-data.php
php -l inc/luna-content-data.php
php tools/verify-echo.php
php tools/preview-echo.php --rounds=4 > /tmp/echo-preview-en.html
```

实测：

```text
Wrote inc/echo-tarot-data.php
cards=78 majors=22 minors=56
Wrote inc/luna-content-data.php
rounds=5 options=31 products=7
No syntax errors detected in inc/echo-tarot-data.php
No syntax errors detected in inc/luna-content-data.php
RESULT: PASS (58 checks)
```

复现性：连续两次重建，忽略 `meta.compiled_at` 后 `diff` 为空（`IDENTICAL`）。`compiled_at` 是唯一的非确定字段。

## 7. 离线预览片段

`php tools/preview-echo.php --rounds=4` 退出码 0，生成约 3.1 MB 的 `/tmp/echo-preview-en.html`。内容层片段：

```json
"topic_label":"Work / a decision"
"position_label":"Where you're standing"
"body":"Too many options to focus. All seven are daydreams until you turn one into a plan."
"sovereignty_line":"The cards show the energy of this moment — your choices can always change where it goes. And it's completely fine if this scent isn't for you; the reading has already done its work."
```

说明：预览中的 `lead`、`notes`、`orientation_label`、卡片标题等**外壳**仍由任务 B 的 `inc/echo-reading-service.php` / `page-ai-synthesis.php` 拼接，当前会混入中文；内容层 `body` 本身已经是英文。任务 B 合并后应变为整页英文。

## 8. 待 Sasha 人工审（10 条，附中英对照）

1. **The High Priestess / general** — 可能被读成巴纳姆。
   - 中：`你其实已经知道答案了，只是还没允许自己承认。`
   - 英：`You already know the answer. You just haven't let yourself admit it yet.`
   - 备选：改成更具体的「你已经在同一个选择上绕开同一句话三次」。

2. **The Devil / general** — `fake` 很直白。
   - 中：`那条链子是虚的——你低头看一眼就会发现它拴不住你。`
   - 英：`That chain is fake. Look down once and you'll see it can't actually hold you.`

3. **The Tower / reversed** — `demolishing` 画面偏重。
   - 中：`崩塌被延迟而非取消，你在勉强撑一个该拆的结构，主动拆比等它塌伤害小。`
   - 英：`The collapse is delayed, not canceled. You're propping up a structure that should come down — demolishing it yourself hurts less than waiting for it.`
   - 备选：`taking it down yourself` 比 `demolishing` 柔。

4. **Death / work** — `let it rot` 很重。
   - 中：`一条业务线/一段合作/一种做法该关了，主动关比被动烂掉体面。`
   - 英：`A product line, a partnership, a way of working should be closed. Closing it yourself is more dignified than letting it rot.`

5. **The Star / general** — 结尾太「漂亮」。
   - 中：`最难的一段已经过去了，光已经有了，只是你还没抬头看。`
   - 英：`The hardest part is already behind you. The light is on — you just haven't looked up.`

6. **The World / work** — `empty hands` 可能被读成负面。
   - 中：`把这个项目正式收尾（复盘/归档/庆祝），空出的手才好接新事。`
   - 英：`Close the project formally: retro, archive, celebrate. Only empty hands can take new work.`
   - 备选：`Clear hands can take new work.`

7. **Luná / crisis_copy** — 危机场景的品牌化比喻与热线措辞需合规确认。
   - 中：`刚才你说的这些很重要，重要到不适合由一支香来接。……你不需要独自撑着。`
   - 英：`What you've just said matters — too much to hand to a candle. ... You don't have to carry this alone.`

8. **Luná / closing_suffix** — `intake` 略临床。
   - 中：`想让它成为你的日常仪式，它就在站内；不需要也没关系——问诊本身已经完成它的事了。`
   - 英：`If you want it to become part of your daily ritual, it's right here on the site. And it's completely fine if not — the intake has already done its work.`
   - 备选：`the consultation` / `the reading`。

9. **Leopard Glass Candle / ritual** — `clock-out` 是职场比喻。
   - 中：`这 3 口气是给神经系统的'下班打卡'。`
   - 英：`Those three breaths are the nervous system's clock-out.`

10. **Luná / Energy knowledge** — 功效表述需 Sasha 确认。
    - 中：`提神靠唤醒而非刺激：冷冽香调（薄荷/桉叶/柑橘皮）提升唤醒度而不透支——甜腻的'活力感'反而会疲劳。`
    - 英：`Stimulation through arousal, not force: cool notes (mint, eucalyptus, citrus peel) raise alertness without borrowing against tomorrow — a sugary 'energising' note tends to end in fatigue.`

## 9. 遗留风险与跨任务依赖

1. **任务 B 的渲染层仍含中文（阻塞上线）**。以下文件不在本任务所有权内，我未修改：
   - `inc/echo-reading-service.php`：`你自己的问题`、`逆位在这里读作「还没顺过来」`、`主题是「...」`、`不需要这支香也没关系。` 等（约 34、51–56、98、100、589 行）。
   - `inc/echo-ajax.php`：custom topic 的 `你自己的问题`（约 68 行）。
   - `page-ai-synthesis.php`：Luná `summary_template` / `why_lines` / `closing` 仍混中文（约 112–118 行）。
   - `assets/js/allscented.js`：Luná `why_scent` 拼接、危机 UI、`编辑封面` 等（约 263、300、503、551–592、892–893、1135 行）。
   - `inc/ai-safety.php`：中文危机关键词是**输入检测用**，不渲染，属于有意保留；但同一文件的用户可见文案需与任务 B 对齐。

2. **`name_cn` / `name_en` 运行时警告（阻塞上线）**。任务 B 的 `inc/echo-draw-service.php` 与 `inc/echo-reading-service.php` 仍读取这两个键；本内容版只输出 `name`，因此预览会打印 `Undefined array key "name_cn" / "name_en"`，卡片标题为空。任务 B 必须改为读取 `name`。`tools/verify-echo.php` 只对这条已知过渡警告做了抑制，其他 warning 仍会显示。

3. **离线预览不是整页英文**。预览 HTML 由 `page-ai-synthesis.php` 的模板与内联 JS 生成，外层仍是中文；本报告第 7 节只证明了内容层字段为英文。整页验收要等任务 B 合并后跑浏览器截图。

4. **Luná 31 vs 37**。见第 2 节说明；如果 Sasha 的 37 组来自另一版源文件，请提供源文件，我再补译，不在本版凭空生成 6 组。

5. **`compiled_at` 非确定**。每次重建会更新该时间戳；这是生成物的元数据，不影响内容。若 CI 需要字节级 reproducible build，可后续加 `SOURCE_DATE_EPOCH`。

6. **书名与健康表述**。Luná 知识卡保留了批准源文件中的书名（`What the Nose Knows`、`Clinical Aromatherapy`、`The Fragrant Mind`、`The Complete Book of Essential Oils and Aromatherapy`、`The Body Keeps the Score`），没有编造页码或研究结论；但英文版功效措辞仍建议 Sasha / 合规做一次终审。

7. **尚无英语母语终审**。本版按母语香氛品牌口径改写并做了机翻痕迹扫描（无双空格、无重复词、无中文标点），但最终语气仍建议一位英语母语编辑过一遍，尤其是第 8 节的 10 条。

8. **CJK 门禁只覆盖内容层**。它不会扫描任务 B 的 PHP/JS 外壳，因此不能替代整页渲染后的 CJK 扫描；建议任务 B 合并后增加一次「抓取渲染 HTML → CJK 扫描」的验收。

## 10. 文件清单与红线

本分支改动（全部在任务 A 所有权内）：

- 新增 `content/echo-tarot-data-en.json`（78 张牌 + UI / closing / safety + minor_rules）
- 新增 `content/luna-content-en.json`（5 轮 × 31 组 + 7 SKU + closing / crisis / rules）
- 新增 `content/README.md`（源文件规则与重建命令）
- 重新生成 `inc/echo-tarot-data.php`、`inc/luna-content-data.php`
- 更新 `tools/build-echo-content.php`、`tools/build-luna-content.php`（`--json=` / `--out=`、结构校验、英文源、去尾随空格）
- 更新 `tools/verify-echo.php`（CJK 硬门禁 + Luná 覆盖）
- 新增本报告 `EN_CONTENT_DELIVERY_v1.md`

未改动：`assets/js/**`、`style.css`、`inc/echo-ajax.php`、`inc/echo-reading-service.php`、`inc/ai-safety.php`、`page-ai-synthesis.php`、`functions.php`、`header.php`、`footer.php`、`front-page.php`、`page-the-atelier.php`、`woocommerce/`。

红线确认：仅本地提交到 `content/en-all`（单个 commit，父 `a877488`）；**未 push、未打 tag、未建 Release、未访问 WP 后台、未引入新依赖**。

提交方式说明：本沙箱将仓库 `.git` 挂载为只读，无法直接写 ref/index。该 commit 在一个与工作区逐字节一致的镜像 clone 中创建，并导出为 `git bundle` / `format-patch`，可无损导入本仓库：

```bash
git fetch /tmp/AS-2026-content-en-all.bundle content/en-all
git merge --ff-only FETCH_HEAD
# 或
git am /tmp/AS-2026-content-en-all.patch
```
