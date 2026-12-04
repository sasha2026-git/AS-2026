# AGENTS.md — 项目上下文（Allscented WP Theme）

> 用途：任何 agent / Codex CLI 接手本项目时**必读**。每次重大变更后更新本文件。
> 位置：项目根目录 `AGENTS.md`（Codex CLI 启动时自动读取）。

## 1. 项目概况
- 项目名：Allscented WordPress 子主题（AI 数字人引擎）
- 站点/域名：Allscented（Hello Elementor 子主题；线上域名以站点配置为准）
- 仓库地址 + 分支：`git@github.com:sasha2026-git/AS-2026.git` / `site-allscented`
- 当前版本 / 最近 tag：v1.17.1（移动端整卡直达 + 随时推荐 + 第 10 轮强制推荐）；最近 tag 仍为 v1.10.23；本任务不打 tag
- 归属 agent：Ava（代 Sasha 执行内容与验收）
- 疑难支援：Codex agent（仅标准与疑难，不做日常施工）
- 站点建立日期：既有站，2026-12-03 进行 AI 数字人引擎改造

## 2. 技术栈
| 层 | 选型 | 版本/备注 |
|---|---|---|
| CMS | WordPress + Hello Elementor 子主题 | Allscented v1.16.0 |
| 插件 | ACF / Polylang / ACF Multilingual / WooCommerce | ACF 为可选依赖，全部字段读取均有 fallback |
| 前端 | 原生 PHP 模板 + CSS + vanilla JS（无打包器） | 字体/图标来自现有主题资源 |
| 前端 Baseline 目标 | Baseline 2023 | 不写默认 Widely available，对微信 X5 / 老安卓偏乐观 |
| 构建 | 无构建步骤；`php -l` 语法检查 + 浏览器/Node 静态校验 | 交付前必须全量 `php -l` |
| 部署 | GitHub 推送 → 宝塔/SSH 同步 | **本任务禁止 push / 部署 / 发 Release** |

## 3. 目录约定
```
项目根/
├── functions.php                # 主题 ACF 字段、CPT、AJAX、fallback 数据（大文件，改动需局部精确）
├── page-ai-synthesis.php        # Luná / Echo 数字人前端模板与对话引擎
├── header.php / footer.php      # 全站头尾（本任务不动）
├── front-page.php               # 首页（本任务不动）
├── page-the-atelier.php         # 产品页（本任务不动）
├── woocommerce/                 # WooCommerce 模板覆盖（本任务不动）
├── assets/                      # 主题图片/字体等静态资源（本任务不改现有素材）
├── inc/                         # 本任务新增：内容数据与抽牌服务（内容/代码分离）
│   ├── echo-tarot-data.php      # Echo 结构化内容（由知识库 JSON/MD 逐字生成）
│   ├── echo-draw-service.php    # 服务端随机抽牌 + seed 日志 + 会话牌堆
│   ├── echo-reading-service.php # 位置 × 牌 × 主题动态拼装、关系段、收尾香气卡
│   ├── echo-ajax.php            # Echo start/draw/close + 通用危机探测 AJAX
│   ├── luna-content-data.php    # Luná 选项知识卡/接住情绪/收尾内容
│   ├── luna-service.php         # Luná 内容读取与公共 JSON 配置
│   └── ai-safety.php            # 危机词检测 + 援助卡片 + 脱敏日志
├── tools/                       # 本任务新增：内容构建、离线预览、自检脚本（仅本地）
│   ├── build-echo-content.php   # 从批准 JSON + 小阿卡纳 MD 生成 echo-tarot-data.php
│   ├── build-luna-content.php   # 从批准 MD 生成 luna-content-data.php
│   ├── preview-echo.php         # 仅本地静态预览（不连网、不部署）
│   └── verify-echo.php          # 抽牌/解读/收尾/安全 51 项自检
├── DIGITAL_HUMANS_DELIVERY_v1.md # 本任务交付报告
└── AGENTS.md                    # 本文件
```

**不要动**：`header.php`、`footer.php`、`front-page.php`、`page-the-atelier.php`、`woocommerce/`、`functions.php.orig` 等备份文件、Sage 相关逻辑、现有页面路由/slug。Sage 保持现状。

## 3.5 本任务改动点（2026-12-03）
- Echo：`functions.php` 注册 `/inc` 服务；`page-ai-synthesis.php` 注入 Echo 公共配置；`assets/js/allscented.js` 新增 `EchoRitual`；`style.css` 新增牌背/3D 翻牌/收尾/危机卡样式。
- Echo 后端：`inc/echo-draw-service.php`（`random_int` seed、xorshift 重放、78 张加权抽牌、正逆位、同会话去重）、`inc/echo-ajax.php`（start/draw/close）、`inc/echo-reading-service.php`（位置 × 牌 × 主题解读、牌间关系、能量词、1 主 1 备香气卡）。
- Echo 内容：`inc/echo-tarot-data.php` 由 `tools/build-echo-content.php` 从批准 JSON + 小阿卡纳 MD 逐字生成；模板不写死牌意。
- Luná：`inc/luna-content-data.php` + `inc/luna-service.php`；JS 答题后先出“接住情绪句”，再出选项相关知识卡；推荐理由三件套（机制/匹配/仪式）；匹配句回填五轮答案；ACF 仍可后台覆盖问题/选项/why_lines/closing。
- 安全：`inc/ai-safety.php` 统一危机词检测；命中即中止，返回地区适配援助卡；日志只记 `crisis_flag` + session hash。
- 工具：`tools/build-*.php` 内容重建、`tools/preview-echo.php` 离线预览、`tools/verify-echo.php` 51 项自检；均仅本地使用。

## 4. 部署方式
- 本任务只做本地 commit 到 `site-allscented` 分支，**不 push remote、不打 Release、不部署**。
- 预览：本地 PHP 内置服务器 `php -S 127.0.0.1:<port>`（仅回环地址）或输出静态对比 HTML/截图。
- 上线由 Sasha 书面批准后另行执行；任何 PHP/ACF/模板改动均属人工确认级。

## 4.5 发布分级与闸门（2026-12-02 起强制）
- 发布入口：`/root/.openclaw/skills/网站发布/publish.sh --site <站名> --version vX.Y.Z`
- 本站改动含 PHP/模板/ACF → 必须走 `--require-confirm`，且需 Sasha 书面批准。
- **本任务明确禁止发布**，只交付本地 commit 与报告。

## 5. 已知坑（踩过的写这里，避免重复）
| 现象 | 根因 | 解法 |
|---|---|---|
| ACF 未启用时 AI 页面报错 | 模板直接依赖 ACF 字段 | 所有读取走 `allscented_field()` / fallback 数组 |
| 小阿卡纳 JSON 未展开 | 知识库 JSON 只含大阿卡纳，完整小阿卡纳文案在 MD §三~§七 | 构建期从 MD 逐字展开，禁止自创文风 |
| 前端预筛牌导致结果可预测 | 旧引擎在前端选题/选牌 | 抽牌必须在 PHP 服务端 `random_int`，牌堆存会话 |
| 危机原文入日志 | 直接记录用户输入 | 只记 `crisis_flag` 与时间/角色，绝不落原文 |

## 6. 验收标准
- [x] Echo 抽牌为服务端真随机；seed 可复现；同会话不重复；无前端预筛
  - 证据：`tools/verify-echo.php` 的 78 张牌 / 四轮重放 / 无重复 / 不同 seed 五项 PASS；抽牌只接受服务端 token + round。
- [x] Echo 1 轮收尾 / 2-4 轮深入两条路径完整
  - 证据：`verify-echo.php` 的 one-round / four-round PASS；`/tmp/echo-shots/06-closing-1.png`、`07-closing-4.png`。
- [x] 解读 = 位置 × 牌 × 主题动态拼装，无固定模板句
  - 证据：`allscented_echo_build_interpretation()` 从 positions + cards + topics 拼装；`verify-echo.php` 五个主题维度 PASS。
- [x] 收尾 1 主 1 备香气卡，含“为什么配这次占卜”和“不需要也没关系”
  - 证据：`verify-echo.php` closing 检查 PASS；截图 `06-closing-1.png` / `07-closing-4.png`。
- [x] Luná 每轮接住情绪句 + 选项相关知识卡 + 锚点；收尾三件套（机制/匹配/仪式）
  - 证据：`inc/luna-content-data.php` 五轮逐选项映射；`assets/js/allscented.js` 的 `lunaEntry()` / `getKnowledge()` / `lunaMatchSentence()`；截图 `09-luna-catch-knowledge.png` / `10-luna-closing.png`。
- [x] 危机词触发中止 + 地区适配援助卡片；日志仅 crisis_flag
  - 证据：`verify-echo.php` 中英文危机词 PASS；`inc/ai-safety.php` 只写 `crisis_flag` + session hash，不落原文；截图 `08-crisis.png`。
- [x] 移动端翻牌动画流畅（0.6s 3D flip）
  - 证据：`prefers-reduced-motion` 分支、0.6s CSS flip；Playwright mobile 无 console/page error；截图 `11-mobile-deck.png` / `12-mobile-flip.png` / `13-mobile-reading.png`。
- [x] `php -l` 全绿；前端构建产物/静态检查通过
  - 证据：68/68 `php -l` PASS；`node --check assets/js/allscented.js` PASS；`git diff --check` clean。
- [x] WooCommerce/ACF fallback 不破坏；Sage 与现有路由不变
  - 证据：`verify-echo.php` 在 ACF/WooCommerce 缺失下 PASS；Sage 代码与入口未改；页面仍由现有 `page-ai-synthesis.php` 路由承载。
- [x] 本地 commit 完成（不 push），交付报告含 hash/文件清单/自测截图说明
  - 证据：功能 commit `9c513dd`（基线 `14d4498`）；详见 `DIGITAL_HUMANS_DELIVERY_v1.md`；仅本地 `site-allscented` 分支 commit，未 push / 未打 tag / 未发 Release。

## 7. 变更记录
| 日期 | 变更 | 执行者 |
|---|---|---|
| 2026-12-03 | 初始化本文件；记录 Echo 抽牌仪式版 + Luná 内容升级任务上下文 | Codex |
| 2026-12-03 | Echo 改为服务端真随机抽牌仪式（1-4 轮、3D 翻牌、打字机解读、牌间关系、1 主 1 备香气卡）；Luná 接入逐选项接住情绪 + 知识卡 + 收尾三件套；新增通用危机中止与脱敏日志；内容构建/离线预览/51 项自检工具；验收 10/10 通过，仅本地 commit | Codex |
| 2026-12-03 | 发布前收尾：清除渲染层 CJK（正逆位标签、intro 兜底、prompts/knowledge、预览/页面 JSON 转义）；修复元素权重英文键（Fire/Air/Water/Earth），早晨/下午加成恢复；统一 `allscented_echo_orientation_label()` 单一定义；verify 82 项 PASS，预览 CJK=0；详见 `ECHO_CJK_CLEANUP_v1.md`；仅本地 commit | Codex |
| 2026-12-03 | v1.15.1：Echo 公共 card 补 `image`/`suit`/`rank`/`is_major`，大阿卡纳接回仓库 22 张 WebP，小阿卡纳用内联 SVG + 罗马等级替代牌面，解读气泡加缩略图；建议选项改网格（桌面 3 列 / ≤900px 2 列 / ≤380px 1 列，去横向滚动）；verify 93 项 PASS，预览 CJK=0；详见 `ECHO_ARTWORK_LAYOUT_v1.md`；仅本地 commit | Codex |
| 2026-12-04 | v1.15.2：Luná 38 条内容及 `page-ai-synthesis.php`/`functions.php` fallback 清除全部书名/作者括号引用，改为第一人称观察；三个角色 prompt 加入统一「不引用」规则；删除 Luná 的 healing-library 来源署名；knowledge frontmatter 在拼 prompt 前剥离；verify 新增 denylist 门禁，94 项 PASS，预览 CJK=0；详见 `PERSONA_CITATION_REMOVAL_v1.md`；仅本地 commit | Codex |
| 2026-12-05 | v1.16.0：`/ai-synthesis/` 落地页 SEO + GEO；H1 改为 `AI Scent Consultation — Meet Your Three Scent Guides`；聊天区下方新增三段服务端说明、三顾问语义化对比表与可核实引语；新增 6 问 FAQ、FAQPage 与 WebApplication JSON-LD；`tools/verify-echo.php` 新增 8 项渲染断言，102 项 PASS；可见词数 463→943，渲染 CJK=0；375px 页面无横向溢出，对比表在容器内横向滚动；详见 `SEO_AI_SYNTHESIS_v1.md`；改动在工作区，因 `.git` 只读未创建 commit | Codex |
| 2026-12-05 | v1.17.0：站外商品目录升级为 26 条调研款（25 条可推荐，low 9 / mid 8 / high 8），读取层过滤 unverified/空 URL；`match_external()` 重写为上下文打分 + 三角色偏置 + 档位覆盖 + 三段理由；Echo 收尾复用同一 matcher；前端卡片新增 price_label / tier / charity；verify 新增 9 项，111 项 PASS；详见 `EXTERNAL_RECO_V2.md`；改动在工作区，因 `.git` 只读未创建 commit | Codex |
| 2026-12-05 | v1.17.1：首页三张角色卡改为整卡 `<a>` 直达 `?persona=`，内部 CTA 改 `<span>`，44px 触控目标 + 去 tap highlight；进入带参数页面后隐藏角色选择区并滚动到聊天区；三个角色从第一轮起可随时要推荐；服务端 `recommendation_turn_limit()` 默认 10（`ALLSCENTED_AI_RECO_TURN` 可覆盖），第 10 轮强制推荐后保留 2 轮追问；Echo 支持无抽牌 topic-only 收尾；verify 新增 21 项，132 项 PASS；详见 `RECO_FLOW_V2.md`；改动在工作区，因 `.git` 只读未能创建 commit | Codex |
