---
status: idea
blocked-by: [arr-client-cache, flat-calendar-api, frontend-polish, queue-status, media-covers, docker-ci-cleanup]
---

# Release 2.0.0

No release until v2. Everything lands on `main` in squash-merged PRs, then one bump to 2.0.0 in `package.json`. Merging does not release; changing that version on `main` does.

Order: `arr-client-cache` → `flat-calendar-api` → `frontend-polish`, `queue-status`, `media-covers`. `docker-ci-cleanup` can start any time, except its PHPStan step, which waits for `arr-client-cache`.

## Release notes must mention

- `TRUST_PROXY` now defaults to `auto`. Set `TRUST_PROXY=0` when there is no proxy.
- `CACHE_TTL=0` disables the cache and `RATE_LIMIT=0` disables the limiter.
- `/api/calendar` accepts only `month=YYYY-MM`; the separate `year` parameter is gone, and invalid values return a 400.

## Open decisions

- The API response change, queue status, moving the port to 8080, and a few tests for pure logic.
- Covers: the user has revisions, so ask for them before starting `media-covers`.
