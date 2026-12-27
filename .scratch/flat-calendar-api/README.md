---
status: idea
blocked-by: [arr-client-cache]
---

# Flat calendar API

This changes the response of `/api/calendar`, so it ships in a major release.

## Problem

The server builds 42 grid cells, which is presentation. That forces it to know the browser's timezone and fixes the week start to Sunday. Three places build the grid: `CalendarAggregator::buildCalendarCells()`, `blankCells()` in the dashboard, and `buildCells()` in the demo.

`metadata` is untyped, so both views cast its fields by hand. `date`, `statusLabel`, `monitored`, `detail`, the service `url`, and `movieId`, `movieSlug`, `year` and `genres` are sent but never used by the UI.

## Proposal

`GET /api/calendar?month=2026-06`

```json
{
  "month": "2026-06",
  "entries": [
    {
      "id": "radarr-1:42:digital",
      "type": "movie",
      "instanceId": "radarr-1",
      "status": "upcoming",
      "url": "https://radarr.example/movie/example",
      "title": "Example",
      "date": "2026-06-12",
      "releaseType": "digital",
      "genres": ["Drama"]
    },
    {
      "id": "sonarr-1:981",
      "type": "episode",
      "instanceId": "sonarr-1",
      "status": "downloaded",
      "url": "https://sonarr.example/series/example",
      "title": "Pilot",
      "seriesTitle": "Example Show",
      "season": 1,
      "episode": 1,
      "airDateUtc": "2026-06-12T01:00:00Z"
    }
  ],
  "services": [
    {
      "id": "sonarr-1",
      "type": "sonarr",
      "label": "Main",
      "enabled": true,
      "error": null,
      "fetchedAt": "2026-06-10T14:05:00Z"
    }
  ]
}
```

- **Range:** the server returns 7 days before the 1st to 43 days after it. That covers 42 cells for any week start and timezone, and keeps one cache entry per instance and month.
- **Days:** movies use `date` as it is. Episodes are placed by `airDateUtc` in the browser's timezone.
- **Labels:** the instance label lives only in `services`; entries refer to it by `instanceId`.
- **Stable ids:** they give Svelte proper keys. The agenda builds its own today, and that key is not guaranteed unique.
- **`genres`** stays because `.scratch/tag-genre-filter` needs it.

## What goes away

- The `tz` parameter, `buildCalendarCells()`, `buildMonthMeta()`, `buildCell()` and the duplicate grid builders. One shared `lib/grid.ts` remains, used by the app and the demo.
- `/api/config`, `config.ts`, `demo-config.ts` and the script injection. The injection does nothing today because `index.html` has no `<!--ARR_CONFIG-->` marker (`ServerKernel.php:278`), and `/api/calendar` already returns the services.
  - Trade-off: the header and legend appear after the first response instead of slightly before it.
  - If you keep the injection, add the marker **and** encode with `JSON_HEX_TAG`; otherwise a label containing `</script>` breaks the page.

## Keeping PHP and TypeScript in step

Use separate `MovieEntry` and `EpisodeEntry` classes in PHP and a union on `type` in `api.ts`. The demo data is already type-checked against `api.ts`.

This does not check PHP against TypeScript automatically. Options if that becomes a problem:

| Option | Benefit | Cost |
|---|---|---|
| Update by hand (my pick) | No dependencies | Relies on discipline |
| `spatie/typescript-transformer` | Mature generator | Five direct dependencies |
| `karewan/kndata` | No dependencies | Very new, little track record |
| `justinrainbow/json-schema` | Validates real responses | Needs a schema, and tests to run it |

## Open decisions

- Change the `/api/calendar` response? Recommendation: yes. The only known client is our own frontend.

## Steps

- [ ] Typed `MovieEntry` and `EpisodeEntry`, flat response, buffered month range
- [ ] Frontend `lib/grid.ts` and `api.ts` union types; dashboard, agenda and demo use them
- [ ] Remove `tz`, `/api/config`, the script injection and the PHP grid code
- [ ] Update the README example and both `arrcal-*` skills
