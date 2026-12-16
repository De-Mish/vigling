# vigling-design — agent notes

This folder replaced the former `.cursor/skills` vendor trees (Anthropic Skills, UI/UX Pro Max, apple-design). It is **curated for vigling.ru**, not a full copy of Apple HIG or third-party datasets.

## When to load

| Task | Minimum reads |
| --- | --- |
| CSS tweak on one screen | `SKILL.md`, `vigling-site.md` |
| Form or LK profile | + `components.md`, `layout-navigation.md`, `accessibility.md` |
| Sitewide token/theme change | + `foundations.md`, `craft.md`; run mobile 375px check |
| User asks for design review | `design-review.md`, then topic files |

## Do not

- Re-vendor multi-megabyte skill packs into this repo.
- Hard-code Joomla table prefix (`joomla_`); use `#__` in PHP.
- Push to `main`; use `cursor/<topic>-0878` branches and open a PR.

## Maintainer

When updating rules, edit the relevant companion `.md` file and keep `SKILL.md` under ~200 lines. Sync the one-line pointer in repo-root `Design Rules.md` if the skill entry path changes.