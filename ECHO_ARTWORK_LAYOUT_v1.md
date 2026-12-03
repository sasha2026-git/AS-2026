# Echo 牌面插画恢复 + 建议选项布局（v1.15.1）

- 基线：`5e6dc7f`（v1.15.0）
- 分支：当前分支本地提交，不 push / 不打 tag / 不建 Release
- 范围：Echo 牌面图字段与前端渲染、小阿卡纳替代牌面、解读气泡缩略图、三角色建议选项网格
- 未改：`content/` 文案口径、追问/收尾交互、`header.php`、`footer.php`、`front-page.php`、`page-the-atelier.php`、`woocommerce/`

## 1. 图字段来源

服务端新增共享媒体函数 `allscented_echo_card_public_media()`（`inc/echo-draw-service.php:266`），两个公共 card 构造器共用同一口径：

- `allscented_echo_card_public()`（`inc/echo-draw-service.php:276`，legacy）
- `allscented_echo_card_public_en()`（`inc/echo-reading-service.php:931`，Echo AJAX 实际出参）

规则：

| 字段 | 大阿卡纳 | 小阿卡纳 |
|---|---|---|
| `image` | `get_stylesheet_directory_uri() . '/assets/tarot/mNN.webp'`（NN = 00–21） | `''` |
| `is_major` | `true` | `false` |
| `suit` | `null` | `Wands` / `Cups` / `Swords` / `Pentacles` |
| `rank` | `null` | `Ace` / `2`–`10` / `Page` / `Knight` / `Queen` / `King` |
| `n` | 0–21 | 1–14 |
| `name` | 英文渲染名 | 英文渲染名 |

说明：CLI/预览环境没有 WordPress 主题 URI，因此输出为根相对路径 `/assets/tarot/mNN.webp`；线上 WordPress 会带 `get_stylesheet_directory_uri()` 前缀（如 `/wp-content/themes/allscented/assets/tarot/mNN.webp`），前端白名单按 pathname 末尾 `assets/tarot/mNN.webp` 匹配，两种形态都接受。

## 2. 22 张大阿卡纳映射校验

逐张从牌库 `allscented_echo_content()` 读取并核对文件存在、尺寸 `300x514` WebP：

| n | 文件 | 牌名 |
|---|---|---|
| 00 | m00.webp | The Fool |
| 01 | m01.webp | The Magician |
| 02 | m02.webp | The High Priestess |
| 03 | m03.webp | The Empress |
| 04 | m04.webp | The Emperor |
| 05 | m05.webp | The Hierophant |
| 06 | m06.webp | The Lovers |
| 07 | m07.webp | The Chariot |
| 08 | m08.webp | Strength |
| 09 | m09.webp | The Hermit |
| 10 | m10.webp | Wheel of Fortune |
| 11 | m11.webp | Justice |
| 12 | m12.webp | The Hanged Man |
| 13 | m13.webp | Death |
| 14 | m14.webp | Temperance |
| 15 | m15.webp | The Devil |
| 16 | m16.webp | The Tower |
| 17 | m17.webp | The Star |
| 18 | m18.webp | The Moon |
| 19 | m19.webp | The Sun |
| 20 | m20.webp | Judgement |
| 21 | m21.webp | The World |

校验断言：

- 大阿卡纳公共 card 的 `image` 必须匹配 `^/assets/tarot/m(00–21)\.webp$`，且文件名与 `n` 一致。
- 22 张大牌恰好各映射一次，`n` 集合等于 `range(0,21)`。
- 每张映射文件真实存在，且 `getimagesize()` 为 `300x514`。
- 小阿卡纳 `image === ''` 且 `suit` / `rank` 非空。
- 78 张公共 card 全部无 CJK。

全部通过（见第 6 节：`RESULT: PASS (93 checks)`）。

## 3. 前端渲染

### 3.1 同源白名单

`EchoRitual.safeEchoCardImage()`（`assets/js/allscented.js:1635`）复用 Advisor 的白名单思路：

- 只接受 `http:` / `https:`；
- 必须与 `window.location.origin` 同源；
- pathname 必须匹配 `assets/tarot/m00–m21.webp`；
- 其它任何 URL 返回空字符串，不渲染 `<img>`。

### 3.2 大阿卡纳插画

`renderCardFace()`（`assets/js/allscented.js:1672`）在 `draw.image` 通过白名单时渲染：

```html
<span class="echo-card-art [is-reversed]">
  <img src="…/assets/tarot/m09.webp" alt="The Hermit"
       width="300" height="514" loading="lazy" decoding="async">
</span>
```

- `width` / `height` 固定为源图比例，预留空间避免 CLS。
- 插画在交互后才翻开，使用 `loading="lazy"`。
- 文字标签 `.echo-card-front-labels` 是 `.echo-card-art` 的兄弟节点，绝对定位在图片下方，使用由透明到深色的渐变底衬，保证可读且不遮住画面主体。
- 逆位时只给 `.echo-card-art` 加 `is-reversed`，CSS `transform: rotate(180deg)` 仅旋转图片；标签不继承旋转。

### 3.3 小阿卡纳替代牌面

无插画时渲染 `.echo-card-front-fallback`：

- 花色内联 SVG：权杖 / 圣杯 / 宝剑 / 星币（`aria-hidden="true"`，不依赖外部图标字体或 CDN）；
- 等级：Ace–10 用罗马数字 `I`–`X`，宫廷牌用 `Page / Knight / Queen / King`；
- 英文牌名与花色名；
- 深色底：`radial-gradient` + `linear-gradient(#2a2140 → #1a1426 → #120e1c)`，金色细边与内框对齐现有 `--secondary` / `aura-glass` 语汇；
- `data-suit` / `data-rank` / `data-card-id` 供验收 grep 与样式定位；
- 全英文，无中文、无空白卡面；
- 逆位时仅花色符号旋转 180°，等级与牌名保持正向可读。

### 3.4 解读气泡缩略图

`showReading()`（`assets/js/allscented.js:2117`）把同一 `renderCardFace(..., compact=true)` 放进 `.echo-reading-thumb`：

- 桌面宽 `84px`，`max-width:480px` 时 `72px`，按 `300/514` 比例预留；
- 有插画用插画，无插画用同一替代牌面；
- `.echo-reading-layout` 为 `flex`，缩略图 `flex:0 0 auto`，正文 `.echo-reading-main{min-width:0}`，移动端不会挤占正文。

## 4. 建议选项布局

### 4.1 规则

- 全局 `.ai-chat-options` 与 `#ai-chat-composer .ai-chat-options` 都改为 CSS Grid，`repeat(auto-fit,minmax(150px,1fr))`；
- 去掉 `flex-wrap:nowrap`、横向滚动容器与滚动条样式；
- `overflow-x: visible`，触摸端不再需要横向拖动；
- `.ai-chat-option` 允许换行、`text-align:left`、最多 2 行（`-webkit-line-clamp:2`）；
- 显式列数上限：桌面 3 列、`max-width:900px` 2 列、`max-width:380px` 1 列；
- 选择器作用于统一 composer，Luná / Echo / Sage 三角色一致生效。

```css
#ai-chat-composer .ai-chat-options{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(150px,1fr));
  align-items:start;
  gap:8px;
  padding:0;
  border:0;
  background:none;
  overflow-x:visible;
  overflow-y:visible
}
#ai-chat-composer .ai-chat-option{min-width:0;white-space:normal;text-align:left}
@media(max-width:900px){
  #ai-chat-composer .ai-chat-options{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:380px){
  #ai-chat-composer .ai-chat-options{grid-template-columns:1fr}
}
@media(min-width:901px){
  #ai-chat-composer .ai-chat-options{grid-template-columns:repeat(3,minmax(0,1fr))}
}
```

说明：验收要求 768px 不超过 2 列，而 600px 断点单独使用会在 768px 产生 4 列（`auto-fit` + 150px 下限）。因此二列断点取 900px，既覆盖 `max-width:600px` 的场景，也保证 768px 为 2 列；`≤380px` 再降为 1 列。

### 4.2 实测列数（Playwright，真实渲染）

```json
[
  {"viewport":375,"count":1,"tracks":"323px","overflowX":"visible","scroll":true},
  {"viewport":768,"count":2,"tracks":"296px 296px","overflowX":"visible","scroll":true},
  {"viewport":1280,"count":3,"tracks":"365.328px 365.328px 365.344px","overflowX":"visible","scroll":true}
]
```

`scroll:true` 表示 `scrollWidth === clientWidth`，即无横向溢出。

## 5. 大阿卡纳逆位旋转的可读性判断

判断：**可接受，保持旋转**。

- Rider-Waite-Smith 大牌画面以象征图像为主，不依赖正向文字传达含义；180° 旋转是塔罗逆位的标准视觉提示。
- 牌名与正逆位文字标签位于旋转容器之外，始终正向显示；用户不会因为图片倒置而读不到牌名。
- 部分 RWS 牌面内嵌英文标题会随图倒置，但这是公版牌面的固有特征，且外层标签已提供清晰名称；相比取消旋转导致逆位不可辨识，保留旋转更符合占卜语义。
- 逆位只旋转 `.echo-card-art`，不旋转 `.echo-card-front-labels`，实测标签 `transform: none`。

小阿卡纳替代牌面同理：只旋转花色符号，罗马数字/宫廷等级与英文牌名保持正向。

## 6. 验收输出

```text
$ php -l inc/echo-reading-service.php && php -l inc/echo-draw-service.php
No syntax errors detected in inc/echo-reading-service.php
No syntax errors detected in inc/echo-draw-service.php

$ node --check assets/js/allscented.js && node --check assets/js/as-advisor.js
node --check assets/js/allscented.js: OK
node --check assets/js/as-advisor.js: OK

$ php tools/verify-echo.php
...
PASS  CJK scan: 0 hits across all Echo + Luná renderable fields
========================
RESULT: PASS (93 checks)

$ php tools/preview-echo.php --rounds=4
preview written: 3146502 bytes

$ git diff --check
git diff --check: clean
```

补充全量语法检查：

```text
PHP files: 79, failures: 0
```

新增断言（`tools/verify-echo.php`）：

- 大阿卡纳公共 card 的 `image` 形如 `/assets/tarot/m00.webp`…`m21.webp`，且与 `n` 对齐；
- legacy 与 en 两个构造器对同一张牌的 `image` / `suit` / `rank` 完全一致；
- 小阿卡纳 `image === ''`，且 `suit` / `rank` 为英文合法值；
- 22 张大牌各映射一次，映射文件存在且为 `300x514`；
- 78 张公共 card 的 CJK 扫描 0 命中。

## 7. 预览证据

预览文件：`/tmp/echo-preview-v1.15.1.html`（由 `tools/preview-echo.php --rounds=4` 生成；预览 CJK 计数为 `0`）。

大阿卡纳 `<img>`（`.echo-card-front` 内）：

```html
<span class="echo-card-face echo-card-front echo-card-face-art">
  <span class="echo-card-art">
    <img src="/assets/tarot/m09.webp" alt="The Hermit" width="300" height="514" loading="lazy" decoding="async">
  </span>
  <span class="echo-card-front-labels">
    <span class="echo-card-front-star">✶</span>
    <span class="echo-card-front-position">What sits in the middle</span>
    <span class="echo-card-front-name">The Hermit</span>
    <span class="echo-card-front-orientation">Upright</span>
  </span>
</span>
```

小阿卡纳替代牌面（`data-suit` 结构）：

```html
<span class="echo-card-face echo-card-front echo-card-face-fallback">
  <span class="echo-card-front-fallback" data-suit="cups" data-rank="7" data-card-id="minor-cups-7">
    <span class="echo-card-fallback-rank">VII</span>
    <span class="echo-card-suit-icon"><svg … aria-hidden="true" focusable="false">…</svg></span>
    <span class="echo-card-fallback-name">Seven of Cups</span>
    <span class="echo-card-fallback-suit">Cups</span>
  </span>
</span>
```

解读气泡缩略图：

```html
<span class="echo-reading-thumb echo-card-face-art">
  <span class="echo-card-art">
    <img src="/assets/tarot/m16.webp" alt="The Tower" width="300" height="514" loading="lazy" decoding="async">
  </span>
</span>
```

真实浏览器（本地 HTTP，非 `file://`）实测：

```json
{
  "major": {
    "src": "http://127.0.0.1:8766/assets/tarot/m09.webp",
    "naturalWidth": 300,
    "naturalHeight": 514,
    "alt": "The Hermit",
    "loading": "lazy",
    "decoding": "async"
  },
  "label": {"transform": "none", "text": "✶ / WHAT SITS IN THE MIDDLE / The Hermit / Upright"},
  "thumb": [
    {"viewport": 1280, "thumb": 84, "main": 217.89},
    {"viewport": 375, "thumb": 72, "main": 179.31}
  ],
  "bad": []
}
```

截图（本地验收留档）：

- `/tmp/echo-art-shots/live-round1-minor.png`
- `/tmp/echo-art-shots/live-round2-major-front.png`

## 8. 资产与依赖

- 仅使用仓库内 `assets/tarot/m00.webp`–`m21.webp`（Rider-Waite-Smith 公版，300×514 WebP）。
- 未引入外网图片、CDN、图标字体或新依赖；小牌符号为内联 SVG。
- 布局与图片加载策略参考 Modern Web Guidance（CSS Grid、显式尺寸防 CLS、交互后 `loading="lazy"`）。

## 9. 本地提交状态

代码、报告与验收均已完成，但本次执行环境将仓库 `.git` 以只读方式挂载（`/dev/sda1 ... /tmp/codex-projects/allscents-theme/.git ... ro`），`git add/commit` 无法创建 `.git/index.lock`，因此**未能生成 commit**。工作区改动保持完整，可写环境执行：

```bash
git add AGENTS.md assets/js/allscented.js inc/echo-draw-service.php inc/echo-reading-service.php \
  style.css tools/preview-echo.php tools/verify-echo.php ECHO_ARTWORK_LAYOUT_v1.md
git commit -m "fix(echo): restore card artwork and cap suggestion columns"
```

同一改动的可应用补丁已留档：`/tmp/echo-v1.15.1.patch`（`git apply --stat` 校验通过，8 个文件）。未 push、未打 tag、未建 Release。
