---
name: vigling-design
description: Unified UI/UX guidelines for vigling.ru — design tokens, 4/8pt grid, forms, accessibility, design reviews, and Joomla template implementation. Use for any visual design, CSS, profile/LK, list pages, booking flows, or sitewide redesign on this repository.
---

# Vigling design skill

Single source for UI/UX work on **vigling.ru** (Russian beauty-services marketplace). Read this file first, then load only the companion files that match the task.

## Core philosophy

1. **Structure before decoration** — grid, spacing, typography, then color and imagery.
2. **Math first, optical second** — 4/8pt scale; adjust by eye when gravity or irradiation skews perception.
3. **Tokens, not one-offs** — extend `design-tokens.css` (`--vg-*`, `--rd-*`); no random px in new CSS.
4. **User-centric** — reduce cognitive load (Hick's, Miller's); clear affordances; Fitts's Law (44px+ targets).
5. **One primary CTA per view** — secondary and tertiary actions stay visually subordinate.

## File map

| File | Use when |
| --- | --- |
| `foundations.md` | Tokens, grid, breakpoints, color, typography, radius, shadow |
| `layout-navigation.md` | Spacing rhythm, nav, sidebars, breadcrumbs, mobile safe areas |
| `components.md` | Forms, buttons, states, tables, cards, tabs |
| `ux-flows.md` | Errors, loading, empty states, onboarding, notifications, psychology |
| `accessibility.md` | WCAG contrast, focus, keyboard, touch, pre-ship checklist |
| `design-review.md` | Audits and critiques — principles, lenses, report format |
| `craft.md` | Distinctive-but-appropriate aesthetics; copy and anti-patterns |
| `vigling-site.md` | Template paths, brand gold, four sections, deploy notes |

Root **`Design Rules.md`** is a short pointer to this folder (legacy bookmark).

## Workflows

### Build or change UI

1. Load `vigling-site.md` + `foundations.md`.
2. If forms or LK: add `components.md` and `layout-navigation.md`.
3. Before finishing: `accessibility.md` checklist; verify **375px** width and **no horizontal overflow**.
4. List changed CSS paths for manual deploy (see repo `AGENTS.md` §4).

### Design review (screenshot, live URL, or CSS)

1. Load `design-review.md` in full.
2. Add `accessibility.md` for contrast/touch; `components.md` if forms dominate.
3. Deliver the report format from `design-review.md`.

### Sitewide visual direction

1. `craft.md` — avoid generic “AI SaaS” defaults; anchor in beauty/marketplace context.
2. `foundations.md` — token changes flow through `public_html/templates/ryba/css/design-tokens.css` first.
3. Do **not** rename Joomla menu items; user-facing copy stays **Russian**.

## Output requirements (CSS / specs)

When proposing CSS or specs:

- State px values for padding, margin, type, and control heights.
- Every spacing value must be divisible by **4**.
- Apply **proximity**: tighter gaps inside a group than between groups.
- Prefer semantic HTML; `aria-*` where needed; never placeholder-only labels.
- No inline styles in new work — add rules to the appropriate template stylesheet.

## Priority order (from merged skill sets)

When rules conflict, resolve in this order:

1. Repository `AGENTS.md` (security, scope, deploy)
2. `vigling-site.md` (brand and template conventions)
3. `accessibility.md` (non-negotiable)
4. `foundations.md` + `components.md`
5. `craft.md` (expression within the above)