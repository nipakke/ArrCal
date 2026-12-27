---
name: arrcal-backend
description: Use when changing the PHP backend (bin/server, Kernel/, Handler/, Service/, Domain/) or the /api response shape, e.g. adding a route, upstream call, instance setting, media status or cache entry. Covers layer ownership, instance failures, URLs, caching, async I/O and the API contract.
---

# ArrCal backend

## Ownership

- `Handler/` parses the request and builds the response.
- `Service/CalendarAggregator.php` owns fetching across instances, caching, merging and the calendar grid.
- `Service/RadarrService.php` and `Service/SonarrService.php` own upstream HTTP and turn its errors into `RuntimeException`.
- `Domain/` named constructors (`CalendarEntry::fromRadarrResponse()`, `fromSonarrResponse()`) map raw upstream records.
- `Kernel/ServerKernel.php` owns wiring, routes and middleware.

## Instances

- `InstanceConfig` is the only parser of numbered instance variables and the only validator. It returns `ArrInstance` values; services take the `Browser` and an `ArrInstance`.
- One failing instance must not fail the whole calendar. Turn its rejection into empty data plus an error that ends up in `services[*].error` (see `CalendarAggregator`).
- Call upstream APIs with the internal URL. Anything sent to the browser uses the public URL, which `InstanceConfig` resolves by falling back to the internal one.

## Upstream calls and cache

- Make upstream calls through the injected ReactPHP `Browser` and return promises. Never block the event loop with `sleep`, curl or synchronous HTTP. Reading local static files with `file_get_contents` is the one accepted exception.
- Go through `CalendarAggregator::fetchWithCache()`, which keys by `service:instanceId:start:end`. Give a new upstream endpoint its own service name.
- Failures are not cached. Never store one under the normal `CACHE_TTL`.

## API contract

- The API sends a semantic `status`, never CSS classes.
- `frontend/src/lib/api.ts` mirrors the PHP response by hand and nothing checks the match. When the shape changes, update it, `frontend/src/lib/demo-calendar.ts` and the README example in the same change.

## Add a route

1. Register it in `ServerKernel`. Routes under `/api/` get rate limiting; other paths do not.
2. Set `Access-Control-Allow-Origin` on every response it returns, errors included. No middleware adds it.

## Add a media status

1. Add the case and label in `Domain/MediaStatus.php`, and produce it in the `CalendarEntry` constructors.
2. Add it to `MediaStatus` in `frontend/src/lib/api.ts` and to the labels in `demo-calendar.ts`.
3. Map its colour in both `EntryBadge.svelte` and `AgendaView.svelte`.
4. Add it to `STATUS_VALUES` in `frontend/src/lib/settings.ts` and to the status filter in `SettingsDropdown.svelte`.
