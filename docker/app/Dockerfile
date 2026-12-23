# syntax=docker/dockerfile:1

# Lintas as it runs on a server: the app (Laravel Octane with FrankenPHP), and a
# small Node program that draws the first view of pages. Also used to measure
# speed, because the development server is much slower than this.
#
#   docker compose --profile app up -d --build --wait

FROM dunglas/frankenphp:1-php8.5-trixie AS base
WORKDIR /app
RUN install-php-extensions intl pcntl pdo_pgsql zip

# --- Packages and built files -------------------------------------------
FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:24-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

# Separate from the code, so packages are only downloaded when they change.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/ \
    && npm run build:ssr \
    && node docker/app/compress.mjs \
    && rm -rf node_modules

# --- Draws the first view of pages, see docs/decisions/0011 -------------
FROM node:24-trixie-slim AS ssr
WORKDIR /app
ENV NODE_ENV=production
COPY --from=build /app/package.json ./
COPY --from=build /app/bootstrap/ssr bootstrap/ssr
USER node
EXPOSE 13714
CMD ["node", "bootstrap/ssr/app.js"]

# --- The app ------------------------------------------------------------
FROM base AS app
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/app/php.ini "$PHP_INI_DIR/conf.d/99-lintas.ini"
COPY --from=build /app /app

# The app can only write to these folders, not to its own code.
RUN chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy
USER www-data

EXPOSE 8000
ENTRYPOINT ["sh", "docker/app/start.sh"]
CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000", "--workers=4"]
