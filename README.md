# ArrCal

Unified calendar dashboard for **Radarr** (movies) and **Sonarr** (TV episodes). One page to see what's coming out this week — no more tab-switching between two UIs.

---

## Install

### Docker Hub

```bash
docker pull nipakke/arrcal
```

### Run with Docker

```bash
docker run -d \
  --name arrcal \
  -p 8080:80 \
  -e RADARR_URL=http://host.docker.internal:7878 \
  -e RADARR_API_KEY=your-radarr-key \
  -e SONARR_URL=http://host.docker.internal:8989 \
  -e SONARR_API_KEY=your-sonarr-key \
  nipakke/arrcal
```

### Run with Docker Compose

```yaml
services:
  arrcal:
    image: nipakke/arrcal
    container_name: arrcal
    ports:
      - "8080:80"
    environment:
      - RADARR_URL=http://radarr:7878
      - RADARR_API_KEY=changeme
      - SONARR_URL=http://sonarr:8989
      - SONARR_API_KEY=changeme
      - CACHE_TTL=300
    restart: unless-stopped
```

Add Radarr and Sonarr as sibling services or point to existing instances.

---

## Configuration

| Variable | Default | Description |
|----------|---------|-------------|
| `RADARR_URL` | — | Radarr instance URL for API calls (e.g. `http://radarr:7878`) |
| `RADARR_PUBLIC_URL` | `RADARR_URL` | Public URL for entry links; use when internal != external URL |
| `RADARR_API_KEY` | — | Radarr API key |
| `SONARR_URL` | — | Sonarr instance URL for API calls (e.g. `http://sonarr:8989`) |
| `SONARR_PUBLIC_URL` | `SONARR_URL` | Public URL for entry links; use when internal != external URL |
| `SONARR_API_KEY` | — | Sonarr API key |
| `CACHE_TTL` | `300` | Fresh calendar cache TTL in seconds; older data is served while refreshing for at least 24 hours. Queue data stays fresh for at most 30 seconds. `0` disables caching |
| `RATE_LIMIT` | `120` | Max API requests per IP per window; `0` disables rate limiting, covers included |
| `COVER_RATE_LIMIT` | `max(600, 5 × RATE_LIMIT)` | Max cover requests per IP per window; `0` disables only covers |
| `RATE_LIMIT_WINDOW` | `60` | Rate-limit window in seconds for both API and covers; `0` is treated as `1` |
| `APP_ENV` | `production` | `local` for dev mode |
| `PORT` | `80` | HTTP server port (`8080` for local dev) |
| `TRUST_PROXY` | `auto` | Proxy trust mode: `0`, `1`, `auto`, `cloudflare`, `traefik` |
| `PROXY_IP_HEADER` | `X-Forwarded-For` | Client IP header used by `1`, `auto` and `traefik` |

### Rate limiting and proxy trust

`/api/*` requests are rate limited per IP. Cover requests under `/api/covers/` use their own per-IP bucket (`COVER_RATE_LIMIT` per `RATE_LIMIT_WINDOW` seconds) so loading covers does not use up the calendar limit; `COVER_RATE_LIMIT` defaults to the larger of 600 and 5 × `RATE_LIMIT`. Setting `RATE_LIMIT=0` disables both limits; setting `COVER_RATE_LIMIT=0` disables only covers.

`TRUST_PROXY` modes:

- `auto` (default): trust forwarding headers only when the connection comes from a local/private or Cloudflare proxy; walk the chain from the right, skipping known proxies.
- `0`: never trust forwarding headers; use the connection address.
- `1`: use the rightmost forwarding header value.
- `cloudflare`: trust `CF-Connecting-IP` only when the connection comes from a Cloudflare address.
- `traefik`: trust forwarding headers only when the connection comes from a local/private address.

Set `TRUST_PROXY=0` when there is no proxy. With the default `auto`, a LAN client connecting directly can fake the forwarding header and choose its own rate-limit bucket. The same is possible with `auto` and `traefik` behind a proxy that appends to an incoming `X-Forwarded-For` instead of replacing it, because private addresses count as proxies. If ArrCal has exactly one proxy in front of it, `TRUST_PROXY=1` avoids this.

### Public vs Private URLs

In containerised or proxied setups, the URL ArrCal uses to reach the *arr API (e.g. `http://radarr:7878`) may differ from the URL users should open in their browser (e.g. `https://radarr.example.com`). Set `{SERVICE}_PUBLIC_URL` when they differ:

```bash
# Internal: ArrCal uses this for API calls
RADARR_URL=http://radarr:7878
# Public: used to build entry links
RADARR_PUBLIC_URL=https://radarr.example.com
```

When `PUBLIC_URL` is not set, it defaults to the internal `URL` — fully backward compatible.

### Multi-Instance

Use numbered variables for multiple Radarr or Sonarr instances. Each also supports an optional `PUBLIC_URL`:

```
RADARR_URL=http://localhost:7878
RADARR_API_KEY=key1
RADARR_2_URL=http://localhost:7879
RADARR_2_API_KEY=key2
RADARR_2_LABEL=4K Movies
RADARR_2_PUBLIC_URL=https://radarr-4k.example.com

SONARR_URL=http://localhost:8989
SONARR_API_KEY=key1
SONARR_2_URL=http://localhost:8990
SONARR_2_API_KEY=key2
SONARR_2_LABEL=Anime
SONARR_2_PUBLIC_URL=https://sonarr-anime.example.com
```

---

## Development

[mise](https://mise.jdx.dev) installs PHP, Composer, Node, pnpm and dekit. On Debian/Ubuntu it also installs the packages PHP needs to compile (asks for sudo); on other systems install the [vfox-php requirements](https://github.com/jdx/vfox-php#requirements) first.

```bash
mise trust && mise bootstrap   # first-time setup, including dependencies
cp .env.example .env           # URLs and keys of the dev containers
pnpm dev                       # PHP, Vite HMR and the Radarr/Sonarr containers in the dekit UI
dekit down                     # stop; tasks keep running after you close the UI
```

Open **http://localhost:5173** — Vite proxies `/api/*` to PHP.

### Radarr + Sonarr (dev dependencies)

`pnpm dev` starts them with Docker: Radarr on `:7878` and `:7879` (4K), Sonarr on `:8989` and `:8990` (anime), on localhost only and without a login. `.env.example` already has their API keys. Their data lives in `.data/`; delete a folder there to reset that instance.

### Other commands

| Command | What it does |
|---------|-------------|
| `pnpm build:frontend` | Build SPA, copy to `public/` |
| `pnpm --filter arrcal-frontend build` | Just the frontend |
| `composer lint` | PHP style, syntax and static analysis |
| `pnpm --filter arrcal-frontend check` | Frontend type check |

---

## API

```
GET /api/calendar?month=2026-06
GET /api/calendar?month=2026-06&refresh=1
GET /api/covers/radarr-1/42
GET /healthz
```

`GET /healthz` returns `200` with a plain `ok` body without contacting Radarr or Sonarr, and is not rate limited. The container `HEALTHCHECK` uses it.

The optional `month` query parameter is a `YYYY-MM` string, year 2020–2099 and month 01–12. Missing or empty means the current UTC month. Any other value returns HTTP 400 with a JSON error body (`{"error": "..."}`), with the same `Content-Type` header as other responses.

Returns a flat list of entries from all configured Radarr and Sonarr instances, sorted by date/air time, plus a service status for each configured instance. Entries cover 7 days before the 1st through 43 days after it, in UTC; the browser drops anything outside its grid and builds the grid itself. A movie's `date` is a plain calendar day. An episode carries `airDateUtc`, which the browser converts to its own timezone.

Movie status does not depend on today's date: a movie with a file is `downloaded`, a deleted movie is `error`, one Radarr reports as available is `missing`, and any other is `upcoming`; queue statuses (`downloading`, `queued`) take precedence over `missing` and `upcoming`. An episode with a file is `downloaded`, an unqueued future episode is `upcoming`, and an unqueued past one is `missing`. A movie can produce up to three entries, one per release type (`cinema`, `digital`, `physical`).

Queue statuses are matched by movie or episode id and normally at most about 30 seconds old, or up to 5 minutes while the queue is slow or failing. An entry with a file stays `downloaded`; otherwise `downloading` (actively downloading, waiting for import or importing) wins over `queued` (queued, paused, delayed, download-client unavailable or warning). Failed, ignored, imported and unknown records do not change the calendar status. A failing or slow queue never hides or fails the calendar and adds no service `error`; when a queued item disappears, cached calendar data refreshes in the background with `refreshing: true`.

Set `refresh=1` to bypass fresh, stale and failure caches and wait for upstream data; it still joins an upstream request already in flight. Any value other than exactly `1` is ignored. When data older than `CACHE_TTL` is available (up to `max(24 hours, CACHE_TTL)` old), ArrCal returns it immediately and refreshes in the background. If a refresh fails, old data is returned together with the instance `error` and kept until a fetch succeeds; retries wait about 15 seconds. Without usable old data, the error is cached for about 15 seconds before upstream is tried again. `CACHE_TTL=0` disables caching.

`GET /api/covers/{instanceId}/{mediaId}` streams a poster from a configured, enabled instance. `instanceId` is an instance id such as `radarr-1` or `sonarr-1`; `mediaId` is a Radarr movie id or a Sonarr series id (episodes use the series poster). Any other instance or id returns `404`. ArrCal asks the *arr API itself for its 250 px-high `poster-250.jpg`; if that size is missing, both Radarr and Sonarr fall back to the full poster. The upstream path is built by the server and the API key is only sent there; redirects are not followed. Only raster image content types (`image/jpeg`, `image/png`, `image/gif`, `image/webp`), `Content-Type`, `Content-Length` and ArrCal's own headers are passed on. The body is streamed without buffering it whole, and the upstream request is closed when the client disconnects. Transfers are bounded to 5 MiB and 15 seconds of body streaming (on top of the 10 second upstream request timeout). Missing posters return `404`; upstream failures, redirects, oversized bodies and non-image responses return `502`. Errors carry `Cache-Control: no-store`.

A cover response with a non-empty `v` query parameter is sent with `Cache-Control: public, max-age=31536000, immutable`; without one it is cached for 300 seconds.

Each entry has a `coverUrl` field: `null` when the item has no poster, otherwise a relative URL such as `/api/covers/radarr-1/42?v=...`. The version is derived from the poster URL in the upstream calendar data, so it changes when that URL changes. Episodes point to their series poster and use the series id.

Response shape:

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
      "coverUrl": "/api/covers/radarr-1/42?v=7a310f7a3ef48e2832b9",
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
      "url": null,
      "coverUrl": "/api/covers/sonarr-1/57?v=0123456789abcdef0123",
      "title": "Pilot",
      "seriesTitle": "Example Show",
      "season": 1,
      "episode": 1,
      "airDateUtc": "2026-06-12T01:00:00Z"
    }
  ],
  "services": [
    { "id": "radarr-1", "type": "radarr", "label": null, "enabled": true, "error": null, "fetchedAt": "2026-06-10T14:05:00Z", "refreshing": false },
    { "id": "sonarr-1", "type": "sonarr", "label": null, "enabled": true, "error": null, "fetchedAt": "2026-06-10T14:05:00Z", "refreshing": false }
  ]
}
```

`services` lists every configured instance in configured order (Radarr then Sonarr), including disabled instances. Each `services` entry has `fetchedAt`, the ISO 8601 UTC time its cached data was fetched (or `null` when no data is available), and `refreshing`, which is `true` while stale data is being refreshed in the background.

Each entry has a semantic `status` field (`downloaded`, `downloading`, `queued`, `missing`, `upcoming`, `error`) — **no CSS classes**. The frontend maps status to daisyUI badge styles.

---

## License

[MIT](LICENSE)
