---
status: idea
blocked-by: [flat-calendar-api]
---

# Frontend improvements

| # | Change | Why |
|---|---|---|
| 1 | Keep month, view and filters in the URL | Refresh, Back and sharing work. `localStorage` only supplies defaults. |
| 2 | `lib/display.ts` for status, colours, times and episode tags | Both views carry copies of this logic, and the styles already differ. |
| 3 | Refresh button with "updated at" | Needs the cache bypass and `fetchedAt` from `arr-client-cache`. |
| 4 | Preload the previous and next month | Month changes feel instant. |
| 5 | Show status as text or an icon | It is only a border colour now, and `error` looks the same as `missing`. |
| 6 | Monday/Sunday week start and local date formats | `en-US` is hard-coded in four places. Needs `flat-calendar-api`. |
| 7 | Default to the agenda on small screens | The month grid is at least 800px wide. |
| 8 | Render entries without a URL as plain text | They currently open a new tab at `#`. |
| 9 | Fix the settings menu for keyboard users | It declares `role="menu"` without menu items, and Escape does not close it. |
| 10 | Host the font locally | Every visit currently contacts `api.fonts.coollabs.io`. |

## Steps

- [ ] `lib/display.ts` shared by both views, status as text or icon, entries without a URL
- [ ] Month, view and filters in the URL
- [ ] Refresh button with "updated at", preload adjacent months
- [ ] Week start and local date formats, agenda by default on small screens
- [ ] Settings menu keyboard support, local font
