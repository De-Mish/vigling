# Materio Bootstrap 5 (free) — design reference for vigling.ru

**Source:** [themeselection/materio-bootstrap-html-admin-template-free](https://github.com/themeselection/materio-bootstrap-html-admin-template-free)  
**License:** MIT (see `LICENSE` in this folder).  
**Use on vigling:** reference only — patterns are ported into `public_html/templates/ryba/css/` (not served from this directory).

## What we ported

- Neutral palette, card borders/shadows, form control sizing, table and layout rhythm
- **Brand:** vigling gold (`--vg-gold`) stays the primary CTA; Materio purple is not used as brand color

## What not to deploy

- Do not copy demo HTML into `public_html/`
- Do not load Google Fonts or `buttons.github.io` from Materio demos
- Do not run `npm install` on production

## Optional local checkout

```bash
git clone --depth 1 https://github.com/themeselection/materio-bootstrap-html-admin-template-free.git /tmp/materio
```

Keep `node_modules` out of the vigling repo.

## Attribution

ThemeSelection requests a footer link to https://themeselection.com/ when using free items; MIT requires retaining the copyright notice in derivative work (this folder + PR notes).