# PHP 8.4 API served by PHP-FPM behind nginx, in one container.

# ---- base: nginx + PHP-FPM runtime ----
FROM nginx:1.31-alpine AS base
RUN apk add --no-cache php84 php84-fpm php84-pdo_sqlite php84-mbstring php84-openssl php84-ctype \
    && ln -sf /usr/bin/php84 /usr/bin/php \
    # Pass container environment variables (DB_PATH, ML_SERVICE_URL, ...) to PHP.
    && sed -i 's/^;\?clear_env = .*/clear_env = no/' /etc/php84/php-fpm.d/www.conf \
    && sed -i 's/^listen = .*/listen = 127.0.0.1:9000/' /etc/php84/php-fpm.d/www.conf \
    && mkdir -p /var/lib/app && chown nobody:nobody /var/lib/app
COPY --from=composer/composer:2-bin /composer /usr/bin/composer
WORKDIR /var/www/app

# ---- test: dev dependencies, used to run php -l, PHPStan and PHPUnit ----
FROM base AS test
RUN apk add --no-cache php84-phar php84-dom php84-xml php84-xmlwriter php84-tokenizer php84-iconv php84-simplexml
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist
COPY . .
CMD ["sh", "-c", "composer lint && composer analyse && composer test"]

# ---- build: production dependencies only ----
FROM base AS build
RUN apk add --no-cache php84-phar
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

# ---- runtime ----
FROM base AS runtime
COPY --from=build /var/www/app/vendor ./vendor
COPY src ./src
COPY public ./public
COPY data ./data
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint && rm /usr/bin/composer
EXPOSE 80
HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=6 \
    CMD wget -q -O /dev/null http://127.0.0.1/api/health || exit 1
ENTRYPOINT ["/usr/local/bin/app-entrypoint"]
