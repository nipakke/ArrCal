---
status: idea
blocked-by: [flat-calendar-api]
---

# Covers

Show posters from Radarr and Sonarr next to the titles. Build after `arr-client-cache` and `flat-calendar-api`, which decide the stored fields and the entry shape. Details are still open to revision.

*Source:* the calendar data we already fetch lists poster images for movies and series, so no extra calendar request is needed.

*Endpoint:* `GET /api/covers/{instanceId}/{mediaId}`, for example `/api/covers/radarr-1/42`. ArrCal fetches the poster from that instance with the API key and passes it on.

- Accept only configured instances and numeric ids, and always request the poster file, so it cannot be used to fetch other URLs.
- Request a small stored version. Sonarr falls back to the full image if that size is missing; check that Radarr does the same, and which sizes exist (Unverified).
- Stream the image instead of keeping it in ArrCal's memory cache.
- Let browsers cache it for a long time, with a version in the URL that changes when the poster changes.
- Give covers their own, higher per-IP limit. A busy month can need more than 100, which would use up the normal limit of 120 per minute.

*Entry:* add `coverUrl`, which is `null` when there is no poster. For episodes it points to the series poster.

*Display:*

| View | Cover |
|---|---|
| Agenda | Thumbnail on the left, title and details beside it |
| Month grid | Tiny poster beside the title |
| Poster mode (later, optional) | Large covers per day with episode number and status on top. Episodes of one show on the same day share a cover, e.g. "S02E01-08". |

- Titles always stay visible in the agenda and month grid.
- A setting turns covers off.
- Load images only when they scroll into view, and reserve their space so the layout does not jump.
- Show a neutral placeholder when a cover is missing or fails to load.
- The demo uses bundled placeholder covers, because it makes no network calls.

*Rejected:*
- **Loading the original poster URL in the browser:** every visitor would contact an external image host.
- **Loading directly from Radarr/Sonarr in the browser:** needs a login or API key, and they are often not reachable from there.

## Open decisions

- The user has revisions to the display; ask for them before starting.

## Steps

- [ ] Check which poster sizes Radarr and Sonarr store
- [ ] Cover endpoint with its own per-IP limit, and `coverUrl` on entries
- [ ] Thumbnails in the agenda and month grid, setting to turn them off, demo placeholders
- [ ] Decide whether poster mode is still wanted
