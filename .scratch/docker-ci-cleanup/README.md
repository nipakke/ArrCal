---
status: idea
blocked-by: [phase-1-fixes]
---

# Docker, CI and cleanup

Evidence labels: **Reproduced** means the code was run and showed it, **Source** means it was read in the code, **Unverified** means expected but not tested. Line numbers refer to commit `6e5ee33`.

## Docker

- **Dead OPcache/JIT settings:** `docker/php.ini` never sets `opcache.enable_cli`, which is off by default, so it has no effect on this CLI server. Delete the file. ArrCal mostly waits on the network, so I expect no noticeable gain from enabling it (Unverified).
- **Shutdown:** PHP runs as process 1 without a signal handler, so `docker stop` probably waits for the kill timeout (Unverified). Add `tini`.
- **Health check:** add `GET /healthz`. It should report only that ArrCal itself is running, so a Radarr outage does not restart the container.
- **Non-root user:** use an unprivileged account. The image listens on port 80 by default; moving to 8080 is safest but **breaks existing port mappings**, see Open decisions.
- **Layer caching:** copy `composer.json` and `composer.lock` and install dependencies before copying the source.
- **Image content:** copy only the PHP directories instead of `COPY . /app`. The frontend source currently ends up in the runtime image, and local builds also include `frontend/node_modules`.
- **arm64:** publish `linux/amd64` and `linux/arm64`. Only amd64 is built today.

## CI

- Run `pnpm --filter arrcal-frontend check`. The repo rules require it, but CI only runs the build, which does not check types.
- Build the Docker image on pull requests without pushing it.
- Only deploy the demo when frontend files change, and prevent overlapping deployments.
- Pin the actions in the release workflow to commit hashes, since that job has the Docker Hub credentials.

## Security

- **Drop `Access-Control-Allow-Origin: *`.** The Vite proxy makes it unnecessary in development. With it, any website open in a browser that can reach ArrCal may read the calendar, subject to the browser's local network protections. The `arrcal-backend` skill currently requires the header, so update that rule too.
- **Tighten the static file check:** `ServerKernel.php:136` compares a path prefix without a trailing `/`, so a sibling such as `public-old/` would pass. No such directory exists today.
- **Cache headers:** `ServerKernel.php:158` marks every static file as unchangeable for a week, including `favicon.svg` and `/index.html`. Limit that to Vite's hashed files in `/assets/` and send `no-cache` for the HTML.

## Tooling and cleanup

- Raise PHPStan from level 5 to 8 after `arr-client-cache`, when the untyped arrays are gone. Set `phpVersion` to match PHP 8.6.
- Move the PHP code into `src/`. The autoloader currently maps `ArrCal\` to the whole repo root.
- Delete the `Makefile` and let CI call `composer lint`. Its `clean` target removes a `cache/` directory nothing uses.
- Delete the empty `scripts/` directory and the unused `dev:js` script.
- Fix `.env.example:6`, which mentions a dev-reload endpoint that does not exist.
- Shorten comments that only repeat the code, but only in files being changed anyway.

## Tests

The repo has no tests by choice, and I would not add a full suite. The one place they would pay off is pure logic: status mapping, cache behaviour and the grid builder. Several bugs above are in exactly those areas. This would add a dev dependency.

## Open decisions

- Move the container from port 80 to 8080? Recommendation: yes, but only in a major release together with `flat-calendar-api`.
- Add a few tests for pure logic? Recommendation: yes, limited to status mapping, cache behaviour and the grid builder.

## Steps

- [ ] Docker: `tini`, health check, layer caching, smaller image, remove `docker/php.ini`
- [ ] Non-root user and port, after the decision below
- [ ] arm64 image
- [ ] CI: `svelte-check`, Docker build, demo deployment, pinned actions
- [ ] Security: CORS, static path check, cache headers
- [ ] Cleanup: `src/`, `Makefile`, `scripts/`, `.env.example`
- [ ] PHPStan level 8, after `arr-client-cache`
