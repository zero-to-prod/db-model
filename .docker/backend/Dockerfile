FROM php:8.5-cli-alpine

RUN apk add --no-cache git libpq \
    && apk add --no-cache --virtual .build $PHPIZE_DEPS postgresql-dev \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build \
    && echo 'memory_limit=1G' > /usr/local/etc/php/conf.d/memory.ini \
    && git config --system --add safe.directory /app

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
