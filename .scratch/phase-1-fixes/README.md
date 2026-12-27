---
status: ready
---

# Bug fixes and per-IP hardening

Evidence labels: **Reproduced** means the code was run and showed it, **Source** means it was read in the code, **Unverified** means expected but not tested. Line numbers refer to commit `6e5ee33`.

## Backend

**B1. The rate limiter lets too many requests through** (Reproduced)
- Where: `Service/RateLimiter.php:76`
- Problem: a refused request stores the refilled tokens but leaves `lastRefill` alone, so the same elapsed time is counted again on the next request. With a limit of 60/min, hammering for 5 seconds after the burst let 26 requests through instead of 5.
- Fix: set `lastRefill` on refusal too.

**B2. Radarr errors are misreported** (Reproduced)
- Where: `Service/RadarrService.php:194-204`
- Problem: the error is classified by searching the message for `401`, `403` or `404`. An unreachable `http://127.0.0.1:4040` is reported as `404 Not Found`, and port `4010` as `401 Unauthorized`.
- Fix: check for `ResponseException` and use its status code, as `Service/SonarrService.php:211` already does.

**B3. `CACHE_TTL=0` does not disable the cache** (Reproduced)
- Where: `Service/ApiCache.php:30`
- Problem: `getenv('CACHE_TTL') ?: 300` treats `"0"` as unset, so the TTL is 300. `RATE_LIMIT` has the same pattern (`Service/RateLimiter.php:40`).
- Fix: compare with `false` and `''` explicitly. Define `0` as "do not cache".

**B4. One slow instance blocks the whole calendar** (Source)
- Where: `Kernel/ServerKernel.php:170`, `Service/CalendarAggregator.php:77`
- Problem: the `Browser` has no timeout of its own, so it uses PHP's `default_socket_timeout` of 60 seconds. `Promise\all()` waits for every instance. Prev, Next and Today are disabled while fetching, so the user is stuck too.
- Fix: `->withTimeout(10)`. The instance then shows up as a normal error in `services[*].error`. B10 covers the buttons.

**B5. Movies show as "Missing" before they can be downloaded** (Source)
- Where: `Domain/CalendarEntry.php:50-58`
- Problem: a movie without a file becomes `Missing` as soon as the entry's date has passed. A movie that opened in cinemas last week and has no home release yet is shown as missing.
- Fix: use Radarr's `isAvailable`, as its own calendar does: file → `Downloaded`, available → `Missing`, otherwise `Upcoming`.
- Side effect: a future digital date can show `Missing` if Radarr already considers the movie available. That matches Radarr.

**B6. Two statuses can never appear** (Source)
- Where: `Domain/CalendarEntry.php:53`, `Domain/MediaStatus.php`
- Problem: Radarr's movie statuses are `Deleted`, `TBA`, `Announced`, `InCinemas` and `Released`; there is no `queued`. `Unmonitored` is never assigned, and both services request `unmonitored=false`. The "Queued" filter is therefore always empty.
- Fix: remove `Unmonitored`. Remove `Queued` as well until `queue-status` makes it real.

**B7. Malformed query input is mishandled** (Source, not run)
- Where: `Handler/CalendarApiHandler.php:55-84`
- Problem: `?month[]=x` passes an array to `preg_match()` under strict types, which throws. Out-of-range values are silently clamped, so the API can return a different month than requested.
- Fix: accept only a `YYYY-MM` string and return a JSON `400` for anything else.

## Frontend

**B8. Legend colours do not match the entries** (Reproduced)
- Where: `frontend/src/components/CalendarDashboard.svelte:245-254`, `EntryBadge.svelte:20-43`, `AgendaView.svelte:81-99`
- Problem: the legend picks from three shades by position; entries pick from four shades by hashing the instance id.

| Instance | Entry shade | Legend shade |
|---|---|---|
| `sonarr-1` | 500 | 800 |
| `sonarr-2` | 800 | 600 |
| `sonarr-3` | 700 | 400 |
| `radarr-1` | 800 | 800 |
| `radarr-2` | 500 | 600 |
| `radarr-3` | 600 | 400 |

- Fix: one `sourceColor()` helper based on instance position, used in all three places.

**B9. A failing instance has a green dot** (Source)
- Where: `CalendarDashboard.svelte:11,17`
- Problem: the dot only checks `enabled`, which means "configured correctly".
- Fix: check `error` first, and add a text label for screen readers.

**B10. Changing month shows the wrong data and locks navigation** (Source)
- Where: `CalendarDashboard.svelte:167`, `CalendarTopBar.svelte:6,15,22`
- Problem: `keepPreviousData` leaves the old month's entries on screen, dimmed, under the new month's title. The buttons stay disabled until the request finishes.
- Fix: show an empty grid with a loading indicator, and keep the buttons enabled. Pass the query's `signal` to `fetch` so skipped months are cancelled.

**B11. An open tab goes stale** (Source)
- Where: `CalendarDashboard.svelte:187`, `App.svelte:18-21`
- Problem: `$derived(dateToday())` depends on nothing reactive, so "today" never moves past midnight. There is no refetch interval, and refetch on focus is off, so the data never updates either.
- Fix: a reactive `today` updated at local midnight, `refetchOnWindowFocus: true`, and a `refetchInterval` of 5 minutes.

**B12. Saved settings can break the page** (Source)
- Where: `frontend/src/lib/useLocalStorage.svelte.ts:20`
- Problem: invalid JSON throws while the component starts. A saved filter for an instance that no longer exists hides every entry.
- Fix: catch parse errors, merge with the defaults, check allowed values, and reset `service` to `all` once the instance list is loaded and does not contain it.

**B13. A failed config request looks like "nothing configured"** (Source)
- Where: `frontend/src/lib/config.ts:31-36`, `CalendarDashboard.svelte:183`
- Problem: any config error becomes two empty lists. If the calendar request fails too, the user sees the "No media services configured" page next to the error.
- Fix: only show the empty state after a successful response. `flat-calendar-api` removes this request entirely.

**B14. Invalid dates in the placeholder grid** (Source)
- Where: `CalendarDashboard.svelte:200,215`
- Problem: January produces dates in month `00`, December in month `13`.
- Fix: use real `Date` arithmetic. `flat-calendar-api` replaces this code with one shared grid builder.

## Release

**B15. A failed image build blocks its own release** (Source)
- Where: `.github/workflows/release.yml:50-84`
- Problem: the tag and GitHub Release are created before the image is built. If the build fails, a rerun sees the tag and skips everything.
- Fix: build and push the image first, then create the tag and release.

## Per-IP rate limiting

`RateLimiter` and `IpResolver` both stay, and so do all env settings. Expected setups are LAN only, or a proxy with forward auth such as authentik.

| Problem today | Fix |
|---|---|
| Refused requests refill too fast | B1 |
| Behind a proxy without `TRUST_PROXY`, all users share the proxy's limit | Default to `TRUST_PROXY=auto` (approved) |
| The leftmost `X-Forwarded-For` value is trusted (`IpResolver.php:178-187`), which the client controls if the proxy appends to the header | Read the header from the right, skip known proxies, and use the first other address |
| Header values are not checked, so any text gets its own limit | Accept valid IP addresses only, otherwise use the connection's address |
| Private IPv6 addresses are not recognised as local proxies | Add `::1` and `fc00::/7` |
| Static files use up the limit | Only limit `/api/*`, and never the health check |
| The default is 120 in the code and `.env.example`, but 60 in the `Dockerfile` | Use 120 everywhere and document it in the README |

How the modes find the client:

- **`0`:** the connection's address, as today.
- **`1`:** the rightmost header value, which is the one the nearest proxy added.
- **`auto`, `traefik`:** only when the connection comes from a known proxy; read from the right as above. If every address is private, use the rightmost one, so LAN users behind one proxy still get their own limit.
- **`cloudflare`:** `CF-Connecting-IP`, as today.

Remaining risk with `auto` as the default: someone on the LAN who connects directly to ArrCal, without the proxy, can fake the header. Set `TRUST_PROXY=0` if there is no proxy.

*Rejected:* one global limit, because one misbehaving client could lock everyone out.

## Steps

- [ ] Backend bugs B2-B7
- [ ] Per-IP hardening, including B1, with README, `.env.example` and `Dockerfile` updated
- [ ] Frontend bugs B8-B14
- [ ] Release workflow B15
- [ ] Mention the new `TRUST_PROXY` default in the release notes
