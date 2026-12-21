# Materio Bootstrap 5 (free) — design reference for vigling.ru

**Source:** [themeselection/materio-bootstrap-html-admin-template-free](https://github.com/themeselection/materio-bootstrap-html-admin-template-free)  
**License:** MIT (see `LICENSE` in this folder and `upstream/LICENSE`).  
**Use on vigling:** reference only — patterns are ported into `public_html/templates/ryba/css/` (nothing here is served from production).

## Layout

| Path | Contents |
| --- | --- |
| `upstream/` | Full upstream template snapshot (HTML, SCSS, JS, assets). No `node_modules`. |
| `LICENSE` | MIT notice retained for derivatives |
| This file | Vigling-specific notes |

Pinned upstream version is recorded in `upstream/package.json` (currently 3.x).

## What we ported into the live site

- Neutral palette, card borders/shadows, form control sizing, table and layout rhythm
- **Brand:** vigling gold (`--vg-gold`) stays the primary CTA; Materio purple is not used as brand color

## What not to deploy

- Do not copy demo HTML from `upstream/` into `public_html/`
- Do not load Google Fonts or third-party demo scripts from Materio pages on vigling.ru
- Do not run `npm install` / Gulp on production hosting

## Optional local preview of the reference kit

```bash
cd design-reference/materio-bootstrap/upstream
npm install   # or yarn
npm run serve
```

Open the URL printed by BrowserSync. Keep `node_modules/` local only (git-ignored).

## Attribution

ThemeSelection requests a footer link to https://themeselection.com/ when using free items; MIT requires retaining the copyright notice (`LICENSE` + this folder).