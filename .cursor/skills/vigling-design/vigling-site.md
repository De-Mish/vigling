# vigling.ru — implementation map

## Brand (current template)

- **Primary action:** gold `#f7cc53` (tokens: `--vg-gold`, pill buttons)
- **Ink:** `#111111`; cards white; radius ~12px; light shadow
- **User-facing language:** Russian only in UI strings

See live values in `public_html/templates/ryba/css/design-tokens.css`.

## Stylesheet load order (`templates/ryba/index.php`)

1. `design-tokens.css`
2. `style.css` / `style-ext.css`
3. `redesign.css`
4. `materio-vigling.css` (component-level Materio tokens; edit source CSS first, avoid duplicate rules)
5. `vg-materio-shell.css` (layout: sidebar, navbar, hides legacy header chrome)
6. `mobile-redesign.css` (last — mobile-only; must not override shell page background)
7. `ui-templates.css`, `home-feed.css`, `a11y.css`, etc.

Design reference kit (not deployed): `design-reference/materio-bootstrap/upstream/` — SCSS/CSS only; no demo images.

Profile views may inject large inline `<style>` blocks — new global overrides may need tail `<link>` tags in `html/com_users/profile/*.php` **only when** head cascade is insufficient (prefer fixing token layer first).

## Where to edit

| Area | Start path |
| --- | --- |
| Filters / lists | `components/com_poisk/…`, `com_aktsii`, `com_kurs`, `com_modeli` |
| Booking | `components/com_orders/`, `plugins/ajax/lkbooking/` |
| LK / profile UI | `templates/ryba/html/com_users/profile/` |
| Global styling | `templates/ryba/css/redesign.css`, `mobile-redesign.css`, `design-tokens.css` |
| Registration catalog UI | `templates/ryba/html/com_users/registration/default.php` |

## Section color coding (cabinet)

Match existing tints when touching appointment/profile cards:

- Services, promotions, courses, model search — keep section semantics consistent.

## Testing

- Environment may lack PHP CLI; syntax-review PHP by hand.
- Check **375px** mobile (PWA) and desktop LK tab strip.
- Use test accounts only from owner; never commit credentials.

## Deploy reminder

Manual upload to `public_html/`; list every changed file in the PR; clear Joomla cache after CSS/PHP template changes.