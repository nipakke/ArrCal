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
| `RADARR_PUBLIC_URL` | `RADARR_URL` | Public URL for clickable links; use when internal != external URL |
| `RADARR_API_KEY` | — | Radarr API key |
| `SONARR_URL` | — | Sonarr instance URL for API calls (e.g. `http://sonarr:8989`) |
| `SONARR_PUBLIC_URL` | `SONARR_URL` | Public URL for clickable links; use when internal != external URL |
| `SONARR_API_KEY` | — | Sonarr API key |
| `CACHE_TTL` | `300` | Fresh cache TTL in seconds; older data is served while refreshing for at least 24 hours; `0` disables caching |
| `RATE_LIMIT` | `120` | Max API requests per IP per window; `0` disables rate limiting |
| `RATE_LIMIT_WINDOW` | `60` | Rate-limit window in seconds; `0` is treated as `1` |
| `APP_ENV` | `production` | `local` for dev mode |
| `PORT` | `80` | HTTP server port (`8080` for local dev) |
| `TRUST_PROXY` | `auto` | Proxy trust mode: `0`, `1`, `auto`, `cloudflare`, `traefik` |
| `PROXY_IP_HEADER` | `X-Forwarded-For` | Client IP header used by `1`, `auto` and `traefik` |

### Rate limiting and proxy trust

Only `/api/*` requests are rate limited. Setting `RATE_LIMIT=0` disables rate limiting.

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
# Public: sent to the frontend for clickable links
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
GET /api/calendar?month=2026-06&tz=America%2FNew_York
GET /api/calendar?month=2026-06&refresh=1
```

The optional `month` query parameter is a `YYYY-MM` string, year 2020–2099 and month 01–12. Missing or empty means the current month. Any other value returns HTTP 400 with a JSON error body (`{"error": "..."}`), including the same CORS and content-type headers as other responses.

The optional `tz` query parameter is a URL-encoded IANA timezone name. It decides which calendar day an episode airs on and what the current month is when `month` is omitted; missing or invalid values fall back to `UTC`. Movie status does not depend on `tz` or today's date: a movie with a file is `downloaded`, a deleted movie is `error`, one Radarr reports as available is `missing`, and any other is `upcoming`. A movie can produce up to three entries, one per release type (`In Cinemas`, `Digital`, `Physical`).

Set `refresh=1` to bypass fresh, stale and failure caches and wait for upstream data; it still joins an upstream request already in flight. Any value other than exactly `1` is ignored. When data older than `CACHE_TTL` is available (up to `max(24 hours, CACHE_TTL)` old), ArrCal returns it immediately and refreshes in the background. If a refresh fails, old data is returned together with the instance `error` and kept until a fetch succeeds; retries wait about 15 seconds. Without usable old data, the error is cached for about 15 seconds before upstream is tried again.

Returns a 42-cell monthly calendar grid with entries from all configured Radarr and Sonarr instances, merged and sorted by date. Response shape:

```json
{
  "calendarCells": [
    {
      "date": "2026-06-07",
      "day": 7,
      "entries": [
        {
          "date": "2026-06-07",
          "title": "Best Laid Plans",
          "type": "episode",
          "status": "missing",
          "statusLabel": "Missing",
          "serviceSource": "sonarr",
          "monitored": true,
          "url": "http://localhost:8989/series/the-white-lotus",
          "metadata": { "seriesTitle": "The White Lotus", "seasonNumber": 3, "episodeNumber": 2, "airDateUtc": "2026-06-07T01:00:00Z" },
          "instanceId": "sonarr-1",
          "instanceLabel": null
        }
      ]
    }
  ],
  "services": {
    "radarr": [{ "id": "radarr-1", "label": null, "enabled": true, "url": "http://localhost:7878", "error": null, "fetchedAt": "2026-06-07T12:00:00Z", "refreshing": false }],
    "sonarr": [{ "id": "sonarr-1", "label": null, "enabled": true, "url": "http://localhost:8989", "error": null, "fetchedAt": "2026-06-07T12:00:00Z", "refreshing": false }]
  }
}
```

Each `services` entry has `fetchedAt`, the ISO 8601 UTC time its cached data was fetched (or `null` when no data is available), and `refreshing`, which is `true` while stale data is being refreshed in the background. `GET /api/config` is unchanged and does not include these fields.

Each entry has a semantic `status` field (`downloaded`, `missing`, `upcoming`, `error`) — **no CSS classes**. The frontend maps status to daisyUI badge styles.

---

## License

[MIT](LICENSE)
