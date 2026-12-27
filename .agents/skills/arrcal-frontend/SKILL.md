---
name: arrcal-frontend
description: Use when changing the Svelte SPA in frontend/, e.g. adding or editing a component, a filter, data loading, status styling or demo mode. Covers component layout, TanStack Query usage, URL state, status colours and the demo build.
---

# ArrCal frontend

The API contract and the steps for adding a media status are in `arrcal-backend`.

## Rules

- Put the markup before the `<script lang="ts">` block. UI components go in `src/components/`, everything else in `src/lib/`.
- Keep status labels, classes, icons, times, episode tags and display titles in `src/lib/display.ts`; never map status to classes in the API.
- An entry without a `url` is plain text, never a link with a placeholder `href`.
- Use the browser locale (`undefined`), never `en-US`. Week start defaults to `Intl.Locale` week info, falling back to Sunday; build grids only in `src/lib/grid.ts`.
- Settings panels are fieldsets of form controls, not `role="menu"`: selection keeps the panel open, Escape and outside click close it, and Escape returns focus to the trigger.
- Only `month` lives in the URL (2020-01–2099-12; omit while following today, push history, preserve subpath bases); `view`, `service`, `status` and `weekStart` live only in saved settings, saved only when the user changes them, with unknown saved services reset individually. Small screens default to the agenda.
- Never auto-retry a 4xx; on 429 honour `Retry-After` (60 s if missing), pause every automatic request until it passes, keep loaded data visible, and leave manual Retry/Refresh working. Preloads never retry.
- `queryFn` must have no reactive side effects; remember query results from an effect or derive them. Give the calendar query its own `staleTime`; preloads must not refetch fresh data.
- A forced refresh sends `refresh=1` once for the current request only; automatic refetches and polls never send it.
- Child components get data through props and do not fetch; put every request input in the query key. Instance labels and types come from `services` by `instanceId`; there is no `/api/config`.
- Never add an external font request; keep font assets and their licence local.

## Demo mode

- Load demo code only by dynamic import behind `import.meta.env.VITE_DEMO`, so production builds drop it.
- Demo data depends only on the requested month: no `Math.random`, no network calls.
- Invent every movie and series title. Check that no real film or show has the name.
