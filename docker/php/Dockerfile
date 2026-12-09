FROM dunglas/frankenphp:php8.3

WORKDIR /app

RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils \
    && rm -rf /var/lib/apt/lists/*

RUN install-php-extensions \
    pdo_sqlsrv \
    sqlsrv \
    redis \
    intl \
    bcmath \
    zip \
    gd

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN mkdir -p \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

RUN chown -R www-data:www-data \
    storage \
    bootstrap/cache

EXPOSE 80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
