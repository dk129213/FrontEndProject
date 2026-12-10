# This frontend: the CSS and JS are built with Node, then Laravel serves the site on port 8000.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

FROM php:8.4-cli
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize && php artisan package:discover
EXPOSE 8000
# Without an APP_KEY in .env, the container makes its own (nothing it encrypts needs to outlive it)
CMD ["sh", "-c", "export APP_KEY=\"${APP_KEY:-$(php artisan key:generate --show --no-ansi)}\"; exec php artisan serve --host=0.0.0.0 --port=8000"]
