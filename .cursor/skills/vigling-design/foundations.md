# Foundations — tokens, grid, color, type

## 4/8pt grid

All padding, margin, gap, and control dimensions use **4 or 8px multiples**:
4, 8, 12, 16, 20, 24, 28, 32, 36, 40, 44, 48, 52, 56, 60, 64, 72, 80, 96, 120.

- If a value feels like 15px or 22px, round to **16** or **24**.
- **Soft grid** for organic content; **hard grid** for forms, tables, nav.

### Breakpoints and columns

| Viewport | Columns | Side margin | Gutter |
| --- | --- | --- | --- |
| Desktop ~1440px | 12 | 156px (or fluid max-width + 32px inset in LK) | 24px |
| Tablet 744–1199px | 8 | 24px | 16px |
| Mobile 375–390px | 4 | 16–24px | 16px |

**Mobile safe areas (PWA):** keep critical controls and text out of status-bar (~44px top) and home-indicator (~34px bottom) zones.

**Responsive guardrails (web):** `box-sizing: border-box`; `max-width: 100%` on inputs, buttons, media; `overflow-x: clip` on `html`/`body` when fixing bleed.

## Color

- **60-30-10:** dominant neutrals, secondary surfaces, accent for interaction only.
- **Semantic:** info (blue), success (green), warning (amber), error (red) — pair with icon + text, not color alone.
- **Borders:** low-contrast gray; avoid saturated hues for dividers.
- **Dark UI:** light glyphs on dark backgrounds look heavier — slightly reduce weight or size (irradiation).

## Typography

- **1–2 families** max; vigling uses **Inter** + system stack (see `design-tokens.css`).
- **Body minimum 16px / 24px line-height** on web; 14px only for secondary/meta.
- **Scale (desktop baseline):** H1 32–56 / lh 40–64 wt 600; body 16/24; small 14/20; micro 12/16.
- **Line height** ≈ size × 1.4–1.6.
- **Hierarchy:** headline → subhead → body → CTA.
- **Casing:** sentence case for Russian UI; avoid ALL CAPS paragraphs.

## Radius and shadow

- **Nested radius:** inner = outer − padding (e.g. 24 outer, 8 pad → 16 inner).
- **Vigling defaults:** cards ~12–16px; pills 999px; inputs ~8–16px per token file.
- **Shadow:** soft, multi-layer, low opacity; if elevation is unclear, prefer **1px border** over heavy shadow.

## Token layers (design-system pattern)

```
Primitive  →  Semantic  →  Component
#f7cc53      --vg-gold    --button-primary-bg
```

Edit **primitives and semantics** in `public_html/templates/ryba/css/design-tokens.css`. Component rules in `redesign.css`, `mobile-redesign.css`, `ui-templates.css` should reference tokens, not new hex literals.