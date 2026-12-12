# Five design directions: ЛК (`/lk`) and поиск специалистов (`/poisk-spetsialistov`)

Reviewed live on **11 Dec 2026** (master cabinet, public catalog). Screenshots are in [`screenshots/`](./screenshots/).

**Current baseline (shared):** warm off-white page (`~#F7F5EF`), ink text, gold accent (`#f7cc53` / gradients), 12px rounded cards, pill CTAs, GothamPro + Inter mix, mobile PWA bottom bar vs desktop top nav.

### List-page visualizations (mobile concepts)

Concept mockups for **поиск специалистов** — not implemented in production:

| Option | Mockup |
|--------|--------|
| 1 Token polish | ![](./mockups/option-01-token-polish-list.png) |
| 2 Discovery marketplace | ![](./mockups/option-02-discovery-list.png) |
| 3 App shell (PWA) | ![](./mockups/option-03-app-shell-list.png) |
| 4 Premium editorial | ![](./mockups/option-04-editorial-list.png) |
| 5 Pro efficiency (compact list) | ![](./mockups/option-05-pro-list.png) |

Source HTML (regenerate PNGs): `mockups/option-0N-*.html`

---

## Option 1 — **Token polish (evolution, lowest risk)**

Keep the existing Vigling look; fix inconsistency and friction without a new visual language.

| Area | `/poisk-spetsialistov` | `/lk` |
|------|------------------------|--------|
| Layout | Collapse map on mobile by default (or 120px teaser + «Показать на карте»); sticky row of **active filter chips** under title when filters applied; equal-height card grid (fixed image ratio, 2-line address clamp). | Unify **Профиль / Кабинет** naming; add spacing between name block and `#jsn-profile-tabs`; scroll hint (fade + chevron) on tab strip; defer push modal until after first interaction or second visit. |
| Components | One font stack (Inter only for UI); enlarge filter checkboxes to 44px tap targets; `#city_chosen` and sidebar fields share one filled control style from `design-tokens.css`. | Appointments: grey launcher (`#eef0f3`) stays secondary; gold only for **confirm** actions; reviews card full-width on desktop. |
| Accent | Single flat `--vg-gold` everywhere (no gradient on tabs). | Same gold pill as header «Профиль». |

**Best for:** shipping soon, brand recognition unchanged.  
**Trade-off:** Still feels like «Joomla + custom template», not a full product redesign.

---

## Option 2 — **Discovery marketplace (catalog-led growth)**

Optimize the list for **finding and booking**; cabinet supports retention after click-through.

| Area | `/poisk-spetsialistov` | `/lk` |
|------|------------------------|--------|
| Layout | **Mobile:** filters as bottom sheet with summary bar («Город · Услуга · 3 фильтра»); list above fold. **Desktop:** sidebar becomes collapsible; main column 3-card row on wide screens. | Master home = **today strip** (next appointment, free slots count) above tabs; tabs reduced to 4 visible + «Ещё» menu on mobile. |
| Cards | Photo-led 4:5 portrait, name + ★ rating + «от N ₽» + distance; «Записаться» full-width on mobile card footer. | Appointment cards reuse same card shell as catalog for visual continuity. |
| Map | Map as **tab** (Список | Карта) instead of block above list. | Optional «Как видят клиенты» preview link to public profile. |

**Best for:** more conversions from search, clearer mobile funnel.  
**Trade-off:** Larger template/JS changes (`com_poisk` list + map toggle).

---

## Option 3 — **App shell (PWA-first)**

Treat phone users as the primary product; desktop is a wider app layout.

| Area | `/poisk-spetsialistov` | `/lk` |
|------|------------------------|--------|
| Chrome | Hide redundant header on mobile when bottom tab bar is visible; compact top bar with logo + filter icon only. | Cabinet sections as **stacked screens** (Settings → subpages) with back chevron instead of 8+ horizontal tabs. |
| Navigation | Filter FAB + sort in top bar; categories as **horizontal chips** always visible (scroll). | Bottom nav: add badge counts (appointments, inbox); «Записи» opens default **week** view. |
| Motion | Sheet transitions for filters/booking; skeleton loaders on cards. | Pull-to-refresh on appointments list. |

**Best for:** installed PWA users, salon masters on the go.  
**Trade-off:** Big IA change in profile tabs; needs careful regression on desktop.

---

## Option 4 — **Premium editorial (beauty-magazine)**

Higher-end emotional positioning; photography and typography carry the brand.

| Area | `/poisk-spetsialistov` | `/lk` |
|------|------------------------|--------|
| Visual | Larger whitespace, serif **display** for headings only; cards with soft border instead of heavy shadow; muted gold + black CTAs. | Profile hero: wide cover + circular avatar overlap; **underline** active tab. |
| Content | Specialty tags as small caps; «Записаться» → outlined button, gold fill on hover only. | Reviews and portfolio get masonry grid; schedule shown as minimal timeline. |
| Catalog | Featured masters carousel at top. | Master badge «Мастер» → subtle line label. |

**Best for:** differentiation from classifieds-style listings.  
**Trade-off:** Conflicts with current gold-pill brand unless whole site moves together.

---

## Option 5 — **Pro efficiency (master power-user)**

Dense tools for masters; catalog optimized for **scanning** many profiles quickly.

| Area | `/poisk-spetsialistov` | `/lk` |
|------|------------------------|--------|
| Layout | **Compact list mode** on desktop; optional «Карточки» toggle. | Split view: calendar left, detail right; vertical nav. |
| Data | Next available slot on card; filter presets. | KPI row; journal block time always visible. |
| Color | Neutral UI chrome (`#eef0f3`); gold only on primary booking CTA. | Stronger appointment type tints. |

**Best for:** active masters; power users comparing specialists.  
**Trade-off:** Busier UI for first-time clients.

---

## Comparison matrix

| Option | Visual change | Mobile impact | Dev scope | Brand risk |
|--------|---------------|---------------|-----------|------------|
| 1 Token polish | Low | High | Small | Low |
| 2 Discovery marketplace | Medium | High | Medium | Low |
| 3 App shell | Medium | Very high | Large | Medium |
| 4 Premium editorial | High | Medium | Medium–large | Medium–high |
| 5 Pro efficiency | Medium | Medium | Medium–large | Low |

---

## Recommendation

- **Quick wins:** Option **1**, then map-as-tab and filter summary bar from **2**.
- **Mobile booking growth:** **2** or **3**.
- **4** only with site-wide brand refresh.
- **5** if master retention matters more than catalog aesthetics.

---

## Observed pain points

1. Push-notification modal on first `/lk` load obscures the cabinet.  
2. Mobile catalog: map consumes first screen; filters are easy to miss.  
3. Desktop: sticky header vs category chips overlap when scrolling.  
4. Mixed typography and gradient vs flat gold on active states.  
5. Desktop LK: empty right column and half-width reviews block.  
6. Test-looking master name and placeholder avatars in captures.

---

## Current UI screenshots (11 Dec 2026)

### Поиск специалистов — mobile

![Mobile search — top](./screenshots/1-search-mobile-top.png)

![Mobile search — filters sheet](./screenshots/1d-search-mobile-filters-open.png)

### Поиск специалистов — desktop

![Desktop search — sidebar and cards](./screenshots/2b-search-desktop-sidebar-list.png)

### ЛК мастера — mobile

![LK mobile — tabs and appointments](./screenshots/4-lk-mobile-header-tabs-appointments.png)

![LK mobile — push modal on first load](./screenshots/4a-lk-mobile-with-push-modal.png)

### ЛК мастера — desktop

![LK desktop — header and tabs](./screenshots/5-lk-desktop-header-tabs.png)

**All files in** [`screenshots/`](./screenshots/):  
`1-search-mobile-top.png`, `1b-search-mobile-full.png`, `1c-search-mobile-scrolled-cards.png`, `1d-search-mobile-filters-open.png`, `2-search-desktop.png`, `2b-search-desktop-sidebar-list.png`, `4-lk-mobile-header-tabs-appointments.png`, `4a-lk-mobile-with-push-modal.png`, `4b-lk-mobile-full.png`, `5-lk-desktop-header-tabs.png`, `5a-lk-desktop-with-push-modal.png`, `5b-lk-desktop-full.png`.