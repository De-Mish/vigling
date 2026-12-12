# List-page mockups (поиск специалистов)

Mobile-width (**390px**) concept screens for each of the five design directions. **Not** production UI — static HTML for review and PNG export.

| File | Option |
|------|--------|
| `option-01-token-polish-list.png` | Polished current Vigling (chips, small map teaser, equal cards) |
| `option-02-discovery-list.png` | Discovery marketplace (filter summary, List \| Map, rating/price) |
| `option-03-app-shell-list.png` | PWA app shell (category chips, FAB search, skeleton) |
| `option-04-editorial-list.png` | Premium editorial (serif title, outline CTA, featured strip) |
| `option-05-pro-list.png` | Compact list rows + presets + List \| Cards toggle |

Regenerate PNGs (requires Node + Playwright):

```bash
cd mockups && npx playwright install chromium
# then run project script or open HTML in browser and screenshot
```

Open `option-0N-*.html` in a browser to tweak layout.