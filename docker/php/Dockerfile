# syntax=docker/dockerfile:1

FROM php:8.3-fpm-alpine

ARG UID=1000
ARG GID=1000

# Runtime libraries and build toolchain for PHP extensions.
RUN apk add --no-cache \
        bash \
        git \
        icu-libs \
        libzip \
        unzip \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        linux-headers \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        zip \
    && pecl install redis pcov \
    && docker-php-ext-enable redis pcov \
    && apk del .build-deps \
    && rm -rf /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/conf.d/pcov.ini /usr/local/etc/php/conf.d/zz-pcov.ini

# Run as an unprivileged user whose UID/GID match the host, so files
# created inside the bind-mounted project stay owned by the developer.
RUN addgroup -g "${GID}" app \
    && adduser -D -u "${UID}" -G app app \
    && sed -i 's/^user = www-data/user = app/; s/^group = www-data/group = app/' /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

USER app

EXPOSE 9000

CMD ["php-fpm"]
