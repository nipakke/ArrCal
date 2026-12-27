---
name: arrcal-backend
description: Use when changing the PHP backend (bin/server, src/Kernel/, src/Handler/, src/Service/, src/Domain/) or the /api response shape, e.g. adding a route, upstream call, instance setting, media status or cache entry. Covers layer ownership, instance failures, URLs, caching, async I/O and the API contract.
---

# ArrCal backend

## Ownership

- `src/Handler/` parses the request and builds the response. `CoverApiHandler` streams posters with bounds and cache headers.
- `src/Service/CalendarAggregator.php` combines the calendar sources, merges and sorts entries, and returns the flat entry list with service statuses; the browser builds the grid.
- `src/Service/CalendarSource.php` owns per-instance caching, shared in-flight and background fetches, and cache keys.
- `src/Service/CacheStore.php` is the shared TTL/LRU store for trimmed records and their `fetchedAt` timestamps.
- `src/Service/ArrClient.php` owns upstream HTTP and turns its errors into `RuntimeException`; `fetchCover()` streams the 250 px poster without following redirects.
- `src/Service/RadarrMapper.php` and `src/Service/SonarrMapper.php` turn raw upstream JSON into trimmed records and then `MovieEntry`/`EpisodeEntry` values, chosen by instance type when `ServerKernel` wires sources. `CoverUrl` builds entry cover URLs from poster versions.
- `src/Domain/` holds `MovieEntry`, `EpisodeEntry`, `ArrInstance`, `MediaStatus` and the trimmed `MovieRecord`/`EpisodeRecord` values.
- `src/Kernel/ServerKernel.php` owns wiring, routes and middleware.

## Instances

- `InstanceConfig` is the only parser of numbered instance variables and the only validator. Everything else takes the `ArrInstance` values it returns.
- One failing instance must not fail the whole calendar. Turn its rejection or mapping error into empty data (or retained old data) plus an error that ends up in `services[*].error` (see `CalendarAggregator`).
- Call upstream APIs with the internal URL. Entry links sent to the browser use the public URL, which `InstanceConfig` resolves by falling back to the internal one; entry `url` is null when the instance has no usable URL or slug.

## Upstream calls and cache

- Make upstream calls through the ReactPHP `Browser` injected into `ArrClient` and return promises. Never block the event loop with `sleep`, curl or synchronous HTTP. Reading local static files with `file_get_contents` is the one accepted exception.
- Get calendar data only through `CalendarSource::fetch()`: it shares identical requests, serves stale data while refreshing and holds back retries after a failure. The README describes the resulting behaviour.
- Get queue data through `CalendarSource::fetchQueue()`: it caches trimmed `QueueRecord`s per instance for 30 seconds under its own key (reusing old records for at most 5 minutes), shares in-flight requests, logs and backs off failures, and refreshes stale calendar ranges when an item leaves the queue. `CalendarAggregator` waits at most about 1 second for it, falls back to last known records, never adds `services[*].error` or sets `refreshing` for queue failures, and applies `QueueRecord` statuses in both mappers; `CACHE_TTL=0` disables the queue cache and departure refreshes.
- ReactPHP cancels a request's promise when its client disconnects. Never hand out a shared upstream promise directly: shield it, as `CalendarSource` does, or one client leaving fails the others.
- Cache trimmed records, never raw upstream JSON or anything that depends on the current time or timezone, such as a status. Poster versions belong in the trimmed records.
- A failed fetch never replaces old data or changes its `fetchedAt`. Keep failures out of `CacheStore`, so they cannot evict data.
- `CACHE_TTL=0` turns off every cache, the one for failures included. Sharing of running requests stays on.
- Covers are not cached in memory. Stream the upstream body without buffering, close it when the client disconnects, and bound time and size. Only raster image types and safe headers reach the browser; redirects are not followed, so the API key stays on the configured upstream host.

## API contract

- The API sends a semantic `status`, never CSS classes.
- `/api/calendar` returns `month`, a flat `entries` list sorted by date/air time, and a flat `services` list covering every configured instance in configured order (disabled ones included). Entries cover 7 days before the 1st through 43 days after it in UTC.
- Service statuses include `fetchedAt` (ISO 8601 UTC, null without data) and `refreshing` (true while stale/error data is served during a background refresh). Compute status per request from cached records.
- `GET /api/covers/{instanceId}/{mediaId}` streams the 250 px poster for a configured enabled instance; `mediaId` is a Radarr movie id or Sonarr series id. Unknown/disabled instances, bad ids and missing posters are `404`; upstream failures, redirects and non-image responses are `502`. Errors use `Cache-Control: no-store`; a non-empty `v` parameter gives immutable year-long caching, otherwise 300 s.
- Entries carry `coverUrl`: `null` without a poster, else a relative URL with a `v` version; episodes use the series poster and id.
- Covers have their own per-IP limit (`COVER_RATE_LIMIT`, default `max(600, 5 × RATE_LIMIT)`); `RATE_LIMIT=0` disables both.
- `GET /healthz` returns a plain `200` without contacting upstream services and is not rate limited.
- `frontend/src/lib/api.ts` mirrors the PHP response by hand and nothing checks the match. When the shape changes, update it, `frontend/src/lib/demo-calendar.ts` and the README example in the same change.

## Add a route

1. Register it in `ServerKernel`. Routes under `/api/` get the API rate limiter; `/api/covers/*` uses its own cover limiter; other paths are not rate limited. Handlers receive FastRoute's route variables as the second argument. Do not send `Access-Control-Allow-Origin`: the Vite proxy makes it unnecessary in development, and same-origin serving needs none.

## Add a media status

1. Add the case in `src/Domain/MediaStatus.php`, and produce it in `RadarrMapper` or `SonarrMapper`.
2. Add it to `MediaStatus` in `frontend/src/lib/api.ts` and include it in the demo data in `demo-calendar.ts`.
3. Add its label, classes and icon paths to `STATUS_DISPLAY` in `frontend/src/lib/display.ts`; the views, legend and filter pick it up.
4. Add it to `STATUS_VALUES` in `frontend/src/lib/settings.ts`.
