---
status: idea
blocked-by: [phase-1-fixes]
---

# One ArrClient and a better cache

Evidence labels: **Reproduced** means the code was run and showed it, **Source** means it was read in the code, **Unverified** means expected but not tested. Line numbers refer to commit `6e5ee33`.

## Merge the duplicated services

`RadarrService` and `SonarrService` differ mainly in name, one query parameter and error handling. The aggregator then repeats itself for each: `buildRadarrPromise`/`buildSonarrPromise` and `buildRadarrStatus`/`buildSonarrStatus`. Even the error key differs (`fetchError` and `calendarError`).

Configuration is also validated twice: `InstanceConfig` works out `enabled` and `error`, `ServerKernel` drops both, and the services work them out again.

Proposed structure:

| Class | Responsibility |
|---|---|
| `ArrInstance` (readonly) | id, type, label, URLs, API key, config error. Replaces the arrays. |
| `InstanceConfig` | Reads the environment and returns `list<ArrInstance>`. The only validator. |
| `ArrClient` | One upstream HTTP client: timeout, headers, decoding, errors. |
| `RadarrMapper`, `SonarrMapper` | Turn upstream JSON into trimmed records, and records into entries. |
| `CalendarSource` | Caching for one instance and month. |
| `CalendarAggregator` | Combines the sources and their statuses. |

Also delete both `fromEnv()` factories (`RadarrService.php:100`, `SonarrService.php:99`), which nothing calls.

*Rejected:* an abstract base class with two subclasses. The HTTP code is identical, so the only real difference is mapping.

## Cache behaviour

| Situation | Today | Proposed |
|---|---|---|
| Several requests for an uncached month | Each one calls upstream | They share one upstream request |
| Entry just expired | User waits for upstream | Old data returned at once, refresh in the background |
| Upstream fails, old data exists | Empty calendar plus error | Old data plus error |
| Upstream fails, no old data | Every request retries upstream | Failure cached for about 15 seconds |
| Expired months | Kept until requested again | Evicted, with a maximum entry count |
| Cached content | Full upstream records | Only the fields we use |
| Manual refresh | Not possible | Skips the cache, but still shares in-flight requests |

Details:

- **Why trim:** Radarr has no option for smaller calendar records; images and file details always come along. The API accepts 960 different months (2020-2099) per instance, and PHP's default memory limit is 128 MB. A crawler could plausibly exhaust that (Unverified, not measured).
- **Do not cache status.** It depends on the current time, so compute it per request from the trimmed record.
- **Report age:** add `fetchedAt` to each service, so the UI can say "Sonarr unreachable, showing data from 14:05".
- **Suggested limits:** `CACHE_TTL` for fresh data, 24 hours for stale data, 200 entries in total.

The cache rules in the `arrcal-backend` skill must be updated in the same change.

*Rejected:*
- **Redis or a file cache:** there is one process, and refilling after a restart is cheap.
- **Webhooks from Radarr/Sonarr:** they send nothing for changed release dates, air dates or monitoring, so a TTL would still be needed.
- **ETags towards Radarr/Sonarr:** their API responses do not support them.

## Steps

- [ ] `ArrInstance` and `InstanceConfig` as the only validator; delete `fromEnv()`
- [ ] `ArrClient` and the two mappers replace both services
- [ ] `CalendarSource`: trimmed records, shared in-flight requests, eviction
- [ ] Stale data while refreshing, short failure cache, `fetchedAt`, manual refresh
- [ ] Update the `arrcal-backend` skill
