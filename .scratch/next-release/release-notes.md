Posters, download status and a faster, more reliable calendar.

## Before you update

- **No reverse proxy?** Set `TRUST_PROXY=0`. The default is now `auto`, which trusts forwarding headers from local and Cloudflare addresses.
- **Using the API in scripts?** `/api/calendar` has a new response, see [API changes](#api-changes). If you only use the web page, nothing changes for you.

## New

- **Posters** in the agenda and month view. They are loaded through ArrCal, so your API key stays on the server. You can turn them off in the settings.
- **Queued and downloading** statuses, taken from the Radarr and Sonarr queue.
- **Refresh button** that also shows how old the data is.
- **Month in the URL**, so you can bookmark or share it.
- **Week start** setting, and dates in your browser's format.
- **Status icons** next to the colours, and a line marking today in the agenda.
- **Better on phones:** the agenda is the default view on small screens.
- **`linux/arm64` image** and a health check on `/healthz`.

## Faster and more reliable

- Expired data is shown at once and refreshed in the background.
- When Radarr or Sonarr is down, you keep seeing the last data, for up to 24 hours, together with the error.
- Requests to Radarr and Sonarr time out after 10 seconds.
- The container stops at once instead of after 10 seconds.
- The font is served by ArrCal instead of an external site.

## Fixed

- Episodes appear on the right day for your timezone.
- Movies show all their release dates: cinema, digital and physical.
- Movies still in cinemas are no longer marked as missing.
- Month buttons work correctly west of UTC.
- Rate limiting counts correctly and resists faked `X-Forwarded-For` headers.

## API changes

- `/api/calendar` returns a flat `entries` list and a flat `services` list instead of `calendarCells`. The [README](https://github.com/nipakke/ArrCal/blob/v1.2.0/README.md) has an example.
- `month` must be `YYYY-MM`; anything else returns a 400. The `year` parameter is gone.
- `/api/config` and the movie `genres` are gone.
- `refresh=1` skips the cache.
- `Access-Control-Allow-Origin` is no longer sent, so other websites cannot read the API from a browser.
- `CACHE_TTL=0` turns off caching and `RATE_LIMIT=0` turns off rate limiting.
