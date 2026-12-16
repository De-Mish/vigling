# vigling.ru — implementation map

## Brand (current template)

- **Primary action:** RightJoy blue `#007AFF` (legacy token `--vg-gold`); accent yellow `#FBCE50` (`--vg-yellow`)
- **Ink:** `#1F1F1F`; body **Poppins**, headings **Archivo Black**; cards 16px radius; kit shadow
- **User-facing language:** Russian only in UI strings

See live values in `public_html/templates/ryba/css/design-tokens.css`.

## Stylesheet load order (`templates/ryba/index.php`)

1. `design-tokens.css`
2. `style.css` / `style-ext.css`
3. `redesign.css`
4. `mobile-redesign.css`
5. `ui-templates.css`, `home-feed.css`, `a11y.css`, etc.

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