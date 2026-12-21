# Materio Bootstrap 5 (free) — design reference for vigling.ru

**Source:** [themeselection/materio-bootstrap-html-admin-template-free](https://github.com/themeselection/materio-bootstrap-html-admin-template-free)  
**License:** MIT (see `LICENSE` in this folder and `upstream/LICENSE`).  
**Use on vigling:** reference only — patterns are ported into `public_html/templates/ryba/css/` (nothing here is served from production).

## What is vendored (design rules only)

| Path | Purpose |
| --- | --- |
| `upstream/scss/` | SCSS variables, Bootstrap extended components, layout/menu — primary reference |
| `upstream/assets/vendor/css/`, `upstream/assets/css/` | Compiled CSS shipped with the template |
| `upstream/fonts/` | Font assets referenced by the kit (if present) |
| `upstream/package.json` | Upstream version pin |

**Not included:** demo **images** (`assets/img/` omitted intentionally). Demo HTML may reference missing images; use SCSS/CSS for visual rules.

No `node_modules/` in git.

## What we ported into the live site

- Neutral palette, card borders/shadows, form control sizing, table and layout rhythm
- **Brand:** vigling gold (`--vg-gold`) stays the primary CTA; Materio purple is not used as brand color

## What not to deploy

- Do not copy demo HTML from `upstream/` into `public_html/`
- Do not load Google Fonts or third-party demo scripts from Materio pages on vigling.ru
- Do not run `npm install` / Gulp on production hosting

## Optional local rebuild (full upstream demo)

Clone ThemeSelection’s repo or run in `upstream/` after `npm install` if you need images and live demos:

```bash
cd design-reference/materio-bootstrap/upstream
npm install
npm run serve
```

That pulls/builds assets locally; keep `node_modules/` out of vigling git.

## Attribution

ThemeSelection requests a footer link to https://themeselection.com/ when using free items; MIT requires retaining the copyright notice (`LICENSE` + this folder).