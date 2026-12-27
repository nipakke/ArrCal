---
status: idea
---

# Next 1.x release

Everything lands on `main` in squash-merged PRs, then the user bumps `version` in `package.json`. Merging does not release; changing that version on `main` does. `media-covers` stays an open PR and does not hold the release.

## Release notes must mention

- `/api/calendar` has a new response: a flat `entries` list and a flat `services` list instead of `calendarCells`. The `tz` parameter and `/api/config` are gone.
- `/api/calendar` accepts only `month=YYYY-MM`; the separate `year` parameter is gone, and invalid values return a 400.
- `TRUST_PROXY` now defaults to `auto`. Set `TRUST_PROXY=0` when there is no proxy.
- Data older than `CACHE_TTL` is shown at once and refreshed in the background, and stays visible with an error when an instance is down.
- `CACHE_TTL=0` disables the cache and `RATE_LIMIT=0` disables the limiter.
- The API no longer sends `Access-Control-Allow-Origin`, so other websites cannot read it from a browser.
- The image is also built for `linux/arm64`, has a health check on `/healthz`, and stops at once instead of after 10 seconds.
- Frontend: the month is in the URL, a refresh button with the time of the data, status icons, a week start setting, local date formats, agenda by default on small screens, a line marking today in the agenda, and a font served by ArrCal itself.
- Entries show `queued` and `downloading`, taken from the Radarr and Sonarr queue.
- A tag filter and a light or system theme in the settings panel. API entries carry `tags`.
