# Components — forms, buttons, states

## Forms

- Collect **only necessary** fields; mark optional fields “(необязательно)” instead of asterisking everything.
- **Labels always visible** above the field; placeholders only for format hints.
- Long forms: logical sections with headings.
- Structure: **label → field (16px internal padding) → helper (12px)**.
- Password: visibility toggle; inline criteria checklist when creating passwords.
- **Radio** = exclusive choice; **checkbox** = multi-select, whole row clickable; **toggle** = immediate on/off; **dropdown** = long lists (+ search when needed).

## Buttons

| Type | Use |
| --- | --- |
| Primary | One per view — solid, high contrast |
| Secondary | Outline or tonal |
| Tertiary | Text/link |
| FAB | Rare; single dominant mobile action |

- **Microcopy:** action verbs (“Оплатить”, “Сохранить”), not vague “Отправить” when a specific action exists.
- **Links navigate; buttons act** — visually distinct.
- Cancel/save pairs: cancel must **not** look like primary (outline/neutral).

## Interactive states (required)

Default, hover, pressed, **focus-visible** (2px ring), disabled (muted, no pointer), selected, error (border + message + icon). Do not remove focus rings.

## Touch and size

- Minimum **44×44px** touch targets; primary inputs **≥48–56px** height on mobile booking flows when spec calls for it.
- **8px+** between adjacent tappable controls.

## Data UI

- **Tables:** sort, pagination, selectable rows where bulk actions exist.
- **Steppers:** clear incomplete / current / complete.
- **Accordions:** chevron direction matches state.
- **Cards:** independent content units; ensure text contrast on images (gradient scrim).