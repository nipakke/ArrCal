# Build stages run on the host platform; their output is the same for every architecture.
# Stage 1: build the Svelte SPA
FROM --platform=$BUILDPLATFORM node:26-alpine@sha256:5f34ae846dc28d3666d2929d94301a3cf79ca946c36f467525ee869dfb171e33 AS frontend-build
RUN npm install -g pnpm@12
WORKDIR /app
COPY pnpm-workspace.yaml pnpm-lock.yaml package.json ./
COPY frontend/package.json frontend/
RUN pnpm install --frozen-lockfile --ignore-scripts
COPY frontend/ frontend/
RUN pnpm --filter arrcal-frontend build
RUN mkdir -p /app/public && cp -r frontend/dist/* /app/public/

# Stage 2: production Composer dependencies
FROM --platform=$BUILDPLATFORM php:8.6-cli-alpine@sha256:f8de47c5fe9444c5f58d92e16955465c31a6fe7667e0324eaf6d72ac8e54905a AS vendor
RUN apk add --no-cache unzip
COPY --from=composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-interaction --no-progress --prefer-dist
COPY src/ src/
RUN composer dump-autoload --optimize --no-dev

# Stage 3: runtime
FROM php:8.6-cli-alpine@sha256:f8de47c5fe9444c5f58d92e16955465c31a6fe7667e0324eaf6d72ac8e54905a

RUN apk add --no-cache tini

ARG APP_VERSION=dev
ENV APP_ENV=production \
    PORT=80 \
    RATE_LIMIT=120 \
    RATE_LIMIT_WINDOW=60 \
    APP_VERSION=$APP_VERSION

WORKDIR /app
COPY --from=vendor /app/vendor vendor/
COPY --from=vendor /app/src src/
COPY bin/ bin/
COPY --from=frontend-build /app/public public/

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=5s --retries=3 \
  CMD wget -q -O /dev/null "http://127.0.0.1:${PORT}/healthz" || exit 1

ENTRYPOINT ["/sbin/tini", "--"]
CMD ["php", "bin/server"]
