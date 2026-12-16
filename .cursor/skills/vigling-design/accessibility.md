# Accessibility and pre-ship checklist

## WCAG baselines

| Element | Minimum contrast |
| --- | --- |
| Body text | 4.5:1 |
| Large text (≥18px or 14px bold) | 3:1 |
| UI components / icons | 3:1 |

- **Keyboard:** logical tab order; visible `:focus-visible` on all interactives.
- **Screen readers:** `aria-label` on icon-only controls; decorative icons `aria-hidden`.
- **Motion:** respect `prefers-reduced-motion`; do not rely on animation alone for meaning.
- **Icons:** consistent stroke/style; ambiguous icons get text labels.

## Priority checks (merged from UI/UX Pro Max)

1. **Accessibility** — contrast, labels, keyboard, no focus-ring removal.
2. **Touch** — 44px targets, spacing, loading feedback.
3. **Performance** — reserve space for images/embeds (CLS); lazy-load below fold where template already does.
4. **Responsive** — mobile-first; **no horizontal scroll** at 375px.
5. **Typography/color** — 16px body base; semantic tokens, not scattered hex in components.
6. **Forms** — visible labels, errors at field, progressive disclosure.

## Pre-ship checklist (vigling)

- [ ] 375×812 and 1440×900: LK tabs, forms, list cards align; nothing clips off-screen.
- [ ] Primary button count ≤1 per logical screen region.
- [ ] Focus states visible on links, tabs, `.dale` / `.btn`, Chosen selects.
- [ ] Russian copy proofread; `htmlspecialchars` / `Text::_` on output.
- [ ] State-changing actions still use Joomla CSRF + server-side permission checks (not UI-only).
- [ ] After CSS deploy: **clear Joomla cache**; verify `filemtime` cache-bust in `index.php`.

## Review severity

- **Critical:** contrast failure, keyboard trap, missing name on icon-only control, touch target &lt;44px on primary action.
- **High:** horizontal overflow, placeholder-only label, two competing primary buttons.
- **Medium:** inconsistent spacing off 4pt grid, weak hierarchy.
- **Low:** craft polish, non-blocking alignment nits.