---
name: arrcal-frontend
description: Use when changing the Svelte SPA in frontend/, e.g. adding or editing a component, a filter, data loading, status styling or demo mode. Covers component layout, TanStack Query usage, status colours and the demo build.
---

# ArrCal frontend

The API contract and the steps for adding a media status are in `arrcal-backend`.

## Components

- Put the markup before the `<script lang="ts">` block. `SettingsDropdown.svelte` and `AgendaView.svelte` do not follow this yet; do not copy them.
- UI components go in `src/components/`, everything else in `src/lib/`.
- Map `status` to daisyUI classes here, never in the API.

## Data

- Load calendar data with `createQuery` in `CalendarDashboard.svelte`, and put every input of the request in the query key. Child components get data through props and do not fetch.
- The API returns flat entries plus a `services` list; instance labels and types come from `services` by `instanceId`. There is no `/api/config`.
- Build the 42-cell grid only in `src/lib/grid.ts`.

## Demo mode

- Load demo code only by dynamic import behind `import.meta.env.VITE_DEMO`, so production builds drop it.
- Demo data depends only on the requested month: no `Math.random`, no network calls.
- Invent every movie and series title. Check that no real film or show has the name.
