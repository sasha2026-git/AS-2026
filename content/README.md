# English content sources

These JSON files are the build-time sources for the English Echo / Luná
content. They are the files an editor should change; the generated PHP files
must not be hand-edited.

| Source | Generated target | Upstream approved source |
|---|---|---|
| `echo-tarot-data-en.json` | `inc/echo-tarot-data.php` | `echo-tarot-data-v1.1.json` + `minor-arcana-v1.1.md` |
| `luna-content-en.json` | `inc/luna-content-data.php` | `luna-content-upgrade-v1.md` |

## Rules

- every user-facing string is English; CJK is rejected by `tools/verify-echo.php`;
- `name` is the only renderable card name (`The Fool`, `Three of Cups`, ...);
- a comparison-only `name_cn` key may exist, but it is internal and
  **NEVER RENDERED**; the CJK gate has no exemption for it by default;
- keep the card-object contract: `n`, `name`, `element`, `archetype`,
  `keywords`, `upright{general,work,love,self}`, `reversed`, `anchor`,
  `tone{family,primary,backup}`;
- do not add a build dependency or a CDN; the builders are plain PHP.

## Regenerate

```bash
php tools/build-echo-content.php --json=content/echo-tarot-data-en.json --out=inc/echo-tarot-data.php
php tools/build-luna-content.php --json=content/luna-content-en.json --out=inc/luna-content-data.php
php tools/verify-echo.php
```

The only non-deterministic field in the generated files is
`meta.compiled_at`; everything else is derived from the JSON above.
