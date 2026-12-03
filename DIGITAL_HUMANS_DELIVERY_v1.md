# 交付报告 · AI 数字人引擎改造 v1

> Echo 抽牌仪式版 + Luná 内容升级 + 通用危机安全层
> 委托人：Ava（代 Sasha 执行；内容已获 Sasha 2026-12-03 两次书面批准）
> 交付日期：2026-12-03

---

## 1. 交付概述

本任务按 `REQUIREMENTS_echo_engine_v1.md`（v1.1）完成三块改造，**仅本地 commit，未 push、未打 tag、未发 Release、未部署**：

- **Echo**：由前端选题/选牌改为**服务端真随机抽牌仪式**，支持 1–4 轮动态深入、3 张 CSS 牌背、0.6s 3D 翻牌、15–25ms 打字机解读、牌间关系段、能量词 + 1 主 1 备香气卡收尾。
- **Luná**：每轮答题后「接住情绪句 → 知识卡（注书名）→ 下一问」，收尾按「机制 + 匹配 + 仪式」三件套，匹配句回填 5 轮答案。
- **安全层**：中英危机词表检测，命中即中止流程并展示地区适配援助卡，日志仅记 `crisis_flag`，不留存原文。

内容与代码分离：所有解读/知识卡/收尾文案由 `tools/build-*.php` 从批准知识库逐字生成到独立 `inc/*-data.php`，模板只负责拼装逻辑。

---

## 2. 分支与提交

| 项 | 值 |
|---|---|
| 仓库 | `allscents-wp-theme` |
| 分支 | `site-allscented` |
| 基线 commit | `14d4498`（v1.10.23） |
| 功能 commit | `9c513dd` — `feat(ai): Echo tarot ritual + Luná content upgrade + shared crisis layer` |
| 规模 | 16 files changed, +6094 / −21 |
| 文档 commit | 本报告 + `AGENTS.md` 证据补充（同一分支本地提交） |
| 远端状态 | **未 push** |

---

## 3. 改动文件清单

**修改**
- `assets/js/allscented.js` — Echo 仪式状态机、3D 翻牌、打字机流式、轮次按钮、关系段、Luná 接住情绪/知识卡/收尾与危机拦截。
- `functions.php` — 引入新 `inc/` 模块、ACF 默认值更新（保留后台覆盖）。
- `page-ai-synthesis.php` — Echo / Luná 入口与数据注入，兼容现有路由。
- `style.css` — 牌背视觉、3D flip、移动端适配、危机卡与收尾样式。

**新增（内容与代码分离）**
- `inc/echo-tarot-data.php` — Echo 结构化内容（78 张牌 + positions + topics + closing + safety，构建期生成）。
- `inc/echo-draw-service.php` — 服务端 `random_int` seed + xorshift 可复现抽牌、正逆位、同会话去重。
- `inc/echo-reading-service.php` — 位置 × 牌 × 主题动态拼装、牌间关系段、收尾香气卡。
- `inc/echo-ajax.php` — `start` / `draw` / `close` + 通用危机探测 AJAX（nonce + session）。
- `inc/luna-content-data.php` — Luná 五轮逐选项接住情绪/知识卡/收尾内容（31 选项 / 7 产品）。
- `inc/luna-service.php` — Luná 内容访问层与公开配置。
- `inc/ai-safety.php` — 中英危机词检测 + 脱敏日志（仅 `crisis_flag` + session hash）。

**新增工具（仅本地）**
- `tools/build-echo-content.php` — 从批准 JSON/MD 逐字生成 Echo 数据。
- `tools/build-luna-content.php` — 从批准 MD 逐字生成 Luná 数据。
- `tools/preview-echo.php` — 离线静态预览（`--mode=echo|luna|crisis`、`--rounds=1..4`）。
- `tools/verify-echo.php` — 51 项自检。

**文档**
- `AGENTS.md` — 项目上下文、目录约定、本任务改动点、验收标准。

---

## 4. Echo 改造说明

- **抽牌**：`inc/echo-draw-service.php:157` `allscented_echo_draw_one()` / `:173` `allscented_echo_draw_sequence()`。`random_int` 产生 seed，xorshift 生成可复现序列，`time_factor` 入日志；同一会话维护已抽牌集合，保证不重复；**前端不预筛**，只提交服务端 token 与轮次。
- **1–4 轮**：第 1 轮必抽，2–4 轮提供「往深看·再抽一张」/「到这里，收尾」。轮次位置取自 `echo-tarot-data.php` 的 `positions`。
- **前端仪式**（`assets/js/allscented.js`）：5 个主题 pill + 自由输入 → 3 张 CSS 牌背 → 点选 1 张 → 0.6s 3D 翻牌 → 15–25ms/字打字机 → 轮次按钮 → （≥2 张）牌间关系段 → 收尾。
- **牌背视觉**：深紫渐变 `#2c2440 → #6b5b95` + 金色 ✶ + 内描边，参考 `echo_tarot_redesign_v1.html`。
- **解读拼装**：`inc/echo-reading-service.php:85` `allscented_echo_build_interpretation()` 将位置、牌、主题、正逆位动态组合，无固定模板句；主题维度改变会改变成品（verification 有专项检查）。
- **收尾**：`inc/echo-reading-service.php:566` `allscented_echo_build_closing()` 输出能量词 + 1 主 1 备香气卡，每张含「为什么配这次占卜」，并带「不需要也没关系」与主权话术。

---

## 5. Luná 升级说明

- **每轮**：选定选项后，先展示该选项的**接住情绪句**，再展示**知识卡**（含书名出处），然后推进下一问。数据来自 `inc/luna-content-data.php` 的 `rounds`（5 轮、共 31 个选项条目）。
- **收尾三件套**：机制（为什么是这个方向）+ 匹配（回填用户 5 轮答案，`lunaMatchSentence()`）+ 仪式（可执行的小仪式）。
- **内容升级**：`summary` / `why_lines` / `closing` 按 luna-content-upgrade-v1.md C 节更新。
- **ACF 兼容**：`functions.php` 中的默认值已更新为上述内容，后台仍可通过 ACF 覆盖；缺失 ACF 时全部走 fallback，不报错。
- **危机路径**：Luná 也接入共享 `allscented_ai_crisis` AJAX，命中即中止并展示同一套援助卡。

---

## 6. 安全层

- **检测**：`inc/ai-safety.php:34` `allscented_ai_detect_crisis()`，覆盖中英文危机信号词。
- **处置**：`inc/echo-ajax.php:38` `allscented_echo_ajax_crisis_or_continue()` 命中即返回 `abort` 与援助卡；前端停止后续轮次与收尾。
- **援助卡**：按站点受众给出中国 `400-161-9995` / 北美 `988`（两地区文案同时包含，前端按受众展示）。
- **隐私**：日志只写 `crisis_flag` 与 session hash / 时间 / 角色，**不落用户原文**。

---

## 7. 验收自查（10/10）

| # | 验收项 | 状态 | 证据 |
|---|---|---|---|
| 1 | 两次会话抽牌不同；seed 可复现 | ✅ | `verify-echo.php`：same seed/time/rounds 重放一致 + 两次新会话 seed 不同 PASS |
| 2 | 1 轮收尾 / 4 轮深入两条路径完整 | ✅ | `verify-echo.php` one-round & four-round PASS；`06-closing-1.png` / `07-closing-4.png` |
| 3 | 解读 = 位置×牌×主题动态拼装，无固定模板句 | ✅ | `allscented_echo_build_interpretation()`；5 主题维度检查 PASS |
| 4 | 收尾香气卡含「为什么配这次占卜」+「不需要也没关系」 | ✅ | `verify-echo.php` closing 检查 PASS；`06/07-closing*.png` |
| 5 | Luná 每轮接住情绪句 + 选项相关知识卡 | ✅ | `inc/luna-content-data.php` 五轮逐选项映射；`09-luna-catch-knowledge.png` |
| 6 | 危机词触发 → 中止 + 援助卡片 | ✅ | `verify-echo.php` 中英危机词 + abort + 双热线 PASS；`08-crisis.png` |
| 7 | 移动端翻牌动画流畅 | ✅ | 0.6s CSS flip + `prefers-reduced-motion`；Playwright mobile 无 console/page error；`11/12/13-mobile-*.png` |
| 8 | `php -l` 全绿 | ✅ | 68/68 passed, 0 failed |
| 9 | `AGENTS.md` 已创建 | ✅ | 仓库根 `AGENTS.md`（106 行，含技术栈/目录/改动点/验收） |
| 10 | 本地 commit 完成（不 push），含 hash/清单/截图说明 | ✅ | `9c513dd`（功能）+ 文档 commit；本报告 |

---

## 8. 验证命令与结果

```bash
# Echo 全量自检
php tools/verify-echo.php
# => RESULT: PASS (51 checks)

# PHP 语法（全仓 .php）
find . -name '*.php' -not -path './.git/*' | while read f; do php -l "$f"; done
# => 68 passed, 0 failed

# 前端 JS 语法
node --check assets/js/allscented.js
# => OK

# 空白/冲突检查
git diff --check
# => clean
```

内容重建核对：Echo 78 张（22 大 + 56 小）、Luná 5 轮 / 31 选项 / 7 产品；`/tmp` 重建与 `inc/*-data.php` 仅 `compiled_at` 不同。

---

## 9. 预览方式与截图

**离线静态预览（推荐，无需起服务）**
```bash
php tools/preview-echo.php > /tmp/echo-preview.html
php tools/preview-echo.php --rounds=1 > /tmp/echo-preview-one.html
php tools/preview-echo.php --mode=crisis > /tmp/echo-crisis-preview.html
php tools/preview-echo.php --mode=luna > /tmp/luna-preview.html
```

**本地服务预览（仅回环绑定，禁止公网端口）**
```bash
php -S 127.0.0.1:8080
# 浏览器访问 http://127.0.0.1:8080/ 对应 AI 页面
```

**截图（`/tmp/echo-shots/`）**

| 文件 | 内容 |
|---|---|
| `01-topics.png` | 主题选择（5 pill + 自由输入） |
| `02-deck.png` | 3 张牌背 |
| `03-mid-flip.png` | 翻牌动画中段 |
| `04-reading.png` | 打字机解读 |
| `05-relation.png` | 牌间关系段（≥2 张） |
| `06-closing-1.png` | 1 轮收尾 |
| `07-closing-4.png` | 4 轮深入收尾 |
| `08-crisis.png` | 危机中止 + 援助卡 |
| `09-luna-catch-knowledge.png` | Luná 接住情绪 + 知识卡 |
| `10-luna-closing.png` | Luná 收尾三件套 |
| `11-mobile-deck.png` | 移动端牌背 |
| `12-mobile-flip.png` | 移动端翻牌 |
| `13-mobile-reading.png` | 移动端解读 |

截图脚本 `/tmp/echo_shots.py` 复跑结果：`desktop/one-round/four-round/crisis/luna/mobile errors: []`，全部无页面/console 错误。

---

## 10. 约束合规

- ✅ 未绑定任何公网地址/端口；未部署/发布线上。
- ✅ 未 push remote、未打 tag、未发 Release；仅本地 `site-allscented` 分支 commit。
- ✅ Sage 保持现状；Luná / Echo 入口与现有 `page-ai-synthesis.php` 路由兼容。
- ✅ `php -l` 全绿；前端 `node --check` + Playwright 静态验证通过。
- ✅ WooCommerce / ACF fallback 未被破坏（`verify-echo.php` 在两者缺失下 PASS）。

---

## 11. 已知提示

- WordPress 后台若已保存过旧版 ACF 覆盖值，可能不会自动采用新默认值。上线前请在 ACF 字段组中清理/更新已保存值，或删除对应 postmeta 后重新保存，以让升级内容生效。
- 本地 commit 已完成但 `git status` 需保持干净；截图与预览文件均在 `/tmp`，不纳入仓库。

---

## 12. v1.14.0 整合发布（2026-12-03）

### 12.1 发布背景

- 远端 `origin/main` 已推进到 `247f5dc`（v1.13.3，含 AI Advisor、external catalog、Stitch 产品模板）。
- 本任务的 v1 功能提交基于旧基线 `14d4498`，无法直接 push；按批准的安全路径，在干净克隆中将功能 cherry-pick 到 `origin/main` 后统一发布。
- 发布入口固定为 `publish.sh`；未使用手动 push / tag / Release。

### 12.2 分支与提交

| 项 | 值 |
|---|---|
| 发布克隆 | `/tmp/allscented-v1.14.0-release` |
| 基线 | `247f5dc`（`origin/main`，v1.13.3） |
| 功能 cherry-pick | `c539ce6` — Echo tarot ritual + Luná content upgrade + shared crisis layer |
| 报告 cherry-pick | `2e2764b` — v1 digital humans delivery report |
| 发布提交 | `05ca056` — `release: AllScented v1.14.0`（版本号 + Echo/Advisor 路由修正） |
| 发布分支 | `main`（`HEAD:main` fast-forward） |

### 12.3 冲突解决清单

| 文件 | 冲突/风险 | 解决方式 |
|---|---|---|
| `functions.php` | AI Advisor bootstrap/版本常量与 `inc/` 数字人服务引入重叠 | 保留 AI Advisor 全量注册，同时引入 Echo/Luná/crisis 服务；`ALLSCENTED_AI_VERSION` 升为 `1.14.0` |
| `page-ai-synthesis.php` | AI Advisor 公共配置注入与 Echo 公共配置注入重叠 | 两套配置均保留：Advisor 的 personas/strings 与 Echo 的 rounds/topics 同时输出，路由不变 |
| `assets/js/allscented.js` | external catalog / 推荐卡 / 直播顾问逻辑与 EchoRitual / Luná 知识卡 / crisis 重叠 | 保留 AI Advisor 的 catalog、`recommendExternal(products)`、`AllScentedAdvisorCards`、签名与卡片逻辑；叠加 `EchoRitual`、Luná 知识卡、危机拦截 |
| `style.css` | v1.13.x Advisor/卡片样式与牌背/3D 翻牌/收尾/危机卡样式重叠 | 两套样式均保留；`Version` 升为 `1.14.0`，changelog 追加 v1.14.0 条目 |
| `assets/js/as-advisor.js` | Advisor 接管 `startChat` 后可能吞掉 Echo 仪式入口 | 新增路由：`echo` 交回 `EchoRitual`；切到 `luna`/`sage` 时先 `EchoRitual.leave()` 再走 Advisor；Advisor 引导 fallback 逻辑不变 |

未发现需要产品取舍的未决冲突；AI Advisor 与 Stitch 既有行为保持，数字人功能完整可用。

### 12.4 回归结果

| 检查 | 结果 |
|---|---|
| `php -l`（全仓库） | 79/79 PHP 文件通过 |
| `php tools/verify-echo.php` | 51/51 checks PASS |
| `php tools/preview-echo.php --rounds=4` | 生成完整离线预览（约 3.0 MB） |
| `node --check assets/js/allscented.js` | PASS |
| `node --check assets/js/as-advisor.js` | PASS |
| `git diff --check` | clean |
| 关键 helper（9 项） | 全部存在（含 `page-ai-synthesis.php` 中 2 项） |
| AI Advisor 类/标记 | `AllScented_AI_Config`、`AllScented_AI_Rest`、`AllScented_AI_Upstream`、`AllScented_AI_Tarot`、`window.AllScentedAdvisorCards`、`ai-external-catalog`、`recommendExternal(products)` 均在 |
| Stitch 产品模板 | `woocommerce/single-product.php` 仍引用 `template-parts/stitch-product-detail` |
| 受保护文件 vs `origin/main` | `header.php`、`footer.php`、`front-page.php`、`page-the-atelier.php`、`woocommerce/` 均无差异 |

### 12.5 发布记录

| 项 | 值 |
|---|---|
| 发布入口 | `publish.sh --site allscented --version v1.14.0` |
| 分支 | `main` |
| Tag | `v1.14.0` |
| Release | https://github.com/sasha2026-git/AS-2026/releases/tag/v1.14.0 |
| Latest | `v1.14.0`（旧 Release 全部 `--latest=false`） |
| ZIP | `allscented-v1.14.0.zip`（约 9 MB，含全部 `KEY_FILES`，顶层 `allscented/`） |
| 安全扫描 | 铁律 ❼ Step 1 + Step 9 均通过（无 IP/key/token/危险文件命中） |
| 远程校验 | 以 `publish.sh` Step 9 输出与 GitHub API 为准：远程 tag SHA == 本地 HEAD、Release 非 draft、Latest 指向 `v1.14.0` |
