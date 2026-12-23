# Catlyn PHP runtime image (PHP-FPM + CLI tools).
# Build targets:
#   php          - PHP-FPM for the web container
#   supervisord  - same runtime + supervisord for queue consumers / maintenance

ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-fpm-trixie AS php

ENV PHP_MEMORY_LIMIT=512M \
    PHP_MAX_EXECUTION_TIME=0 \
    PHP_POST_MAX_SIZE=100M \
    PHP_UPLOAD_MAX_FILESIZE=100M \
    PHP_TIMEZONE=UTC \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1 \
    LANG=C.UTF-8 \
    LC_ALL=C.UTF-8

# PHP extensions (mlocati/docker-php-extension-installer resolves the system libraries).
# redis is pinned: the installer cannot build phpredis 6.4.0 yet (it asks for phpser headers).
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
        amqp apcu bcmath exif gd imagick intl opcache pcntl pdo_mysql redis-6.3.0 sockets zip \
    && install-php-extensions @composer

# Tools used for asset processing (thumbnails, PDF/video previews, image optimisation, metadata)
RUN apt-get update && apt-get install -y --no-install-recommends \
        ghostscript poppler-utils ffmpeg imagemagick librsvg2-bin \
        jpegoptim pngquant optipng webp libimage-exiftool-perl \
        git unzip locales-all \
    && rm -rf /var/lib/apt/lists/*

COPY catlyn.ini /usr/local/etc/php/conf.d/20-catlyn.ini

WORKDIR /var/www/html

FROM php AS supervisord

RUN apt-get update && apt-get install -y --no-install-recommends supervisor \
    && rm -rf /var/lib/apt/lists/*

COPY supervisord-base.conf /etc/supervisor/supervisord.conf

CMD ["/usr/bin/supervisord", "-n", "-c", "/etc/supervisor/supervisord.conf"]
