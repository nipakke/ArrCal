---
name: arrcal-backend
description: Use when changing the PHP backend (bin/server, Kernel/, Handler/, Service/, Domain/) or the /api response shape, e.g. adding a route, upstream call, instance setting, media status or cache entry. Covers layer ownership, instance failures, URLs, caching, async I/O and the API contract.
---

# ArrCal backend

## Ownership

- `Handler/` parses the request and builds the response.
- `Service/CalendarAggregator.php` combines the calendar sources, merges entries and builds the calendar grid.
- `Service/CalendarSource.php` owns per-instance caching, shared in-flight fetches and cache keys.
- `Service/CacheStore.php` is the shared TTL/LRU store for trimmed records.
- `Service/ArrClient.php` owns upstream HTTP and turns its errors into `RuntimeException`.
- `Service/RadarrMapper.php` and `Service/SonarrMapper.php` turn raw upstream JSON into trimmed records and then `CalendarEntry` values, chosen by instance type when `ServerKernel` wires sources.
- `Domain/` holds `CalendarEntry`, `ArrInstance`, media enums and the trimmed `MovieRecord`/`EpisodeRecord` values.
- `Kernel/ServerKernel.php` owns wiring, routes and middleware.

## Instances

- `InstanceConfig` is the only parser of numbered instance variables and the only validator. It returns `ArrInstance` values; `ServerKernel` wires one `CalendarSource` per instance with `ArrClient` and the mapper for its type, and `CalendarAggregator` combines the sources.
- One failing instance must not fail the whole calendar. Turn its rejection or mapping error into empty data plus an error that ends up in `services[*].error` (see `CalendarAggregator`).
- Call upstream APIs with the internal URL. Anything sent to the browser uses the public URL, which `InstanceConfig` resolves by falling back to the internal one. Service status `url` is the public URL only, null when the URL is invalid.

## Upstream calls and cache

- Make upstream calls through the ReactPHP `Browser` injected into `ArrClient` and return promises. Never block the event loop with `sleep`, curl or synchronous HTTP. Reading local static files with `file_get_contents` is the one accepted exception.
- Go through `CalendarSource::fetch()`, which keys by `service:instanceId:start:end` in the shared `CacheStore`, caches trimmed records and shares concurrent in-flight fetches. Give a new upstream endpoint its own service name.
- Each waiter gets its own non-cancellable promise shielding the shared request; a client disconnect must not cancel the upstream fetch or fail other waiters.
- `CacheStore` keeps at most 200 entries, evicts the least recently used and purges expired entries on access. `CACHE_TTL` unset or empty means 300 seconds; `0` disables storage, but in-flight sharing still works.
- Failures are not cached. Never store one under the normal `CACHE_TTL`.

## API contract

- The API sends a semantic `status`, never CSS classes.
- `frontend/src/lib/api.ts` mirrors the PHP response by hand and nothing checks the match. When the shape changes, update it, `frontend/src/lib/demo-calendar.ts` and the README example in the same change.

## Add a route

1. Register it in `ServerKernel`. Routes under `/api/` get rate limiting; other paths do not.
2. Set `Access-Control-Allow-Origin` on every response it returns, errors included. No middleware adds it.

## Add a media status

1. Add the case and label in `Domain/MediaStatus.php`, and produce it in `RadarrMapper` or `SonarrMapper`.
2. Add it to `MediaStatus` in `frontend/src/lib/api.ts` and to the labels in `demo-calendar.ts`.
3. Map its colour in both `EntryBadge.svelte` and `AgendaView.svelte`.
4. Add it to `STATUS_VALUES` in `frontend/src/lib/settings.ts` and to the status filter in `SettingsDropdown.svelte`.
