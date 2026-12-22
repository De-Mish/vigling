# Design review

Use when auditing screenshots, live pages, or CSS. Combine **Apple-style principles** with vigling rules — no dependency on external HIG files.

## Eight principles (filter first)

| Principle | Question |
| --- | --- |
| Purpose | What is this screen for; does every element serve it? |
| Agency | Can users skip, undo, recover? |
| Responsibility | Are data use and commitments clear? |
| Familiarity | Patterns match platform and rest of vigling? |
| Flexibility | Works at 375px, large text, keyboard? |
| Simplicity | Anything removable without loss? |
| Craft | Spacing, type, motion, copy finished? |
| Delight | Human tone without decoration for its own sake |

## Five lenses (order)

### 1. Accessibility (Critical if failed)

Load `accessibility.md`. Compute contrast when hex values are available.

### 2. Platform / web conventions (High)

- Predictable back and deep links.
- Bottom/side nav limits; tabs navigate, toolbars act.
- Content respects safe areas on mobile PWA.

### 3. Visual system (High)

Load `foundations.md`. Token consistency, one accent for interaction, hierarchy legible at arm's length.

### 4. Components and flows (Medium)

Load `components.md`, `ux-flows.md`. Form friction, button hierarchy, empty/error/loading.

### 5. Craft and copy (Medium–Low)

Load `craft.md`. Generic AI layout tells; vague CTAs; English leaked into Russian UI.

## Report format

```markdown
## Summary
[1–3 sentences]

## Critical
- **What:** …
  **Why:** … (principle or vigling-design file)
  **Fix:** …

## Improvements
(same What / Why / Fix)

## Craft notes

## What works

## Platform notes
[PWA/mobile vs desktop limits]
```

## Context to establish

Platform (mobile/desktop), artifact type, screen's **one-sentence job**, user goal (audit vs fix list). State what cannot be verified from a JPEG alone.