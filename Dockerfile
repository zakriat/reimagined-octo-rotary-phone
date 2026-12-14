# ML Doctors CRM: production image for Coolify.
# PHP 8.3 + Nginx (serversideup/php), with the Laravel scheduler running alongside the web server.
FROM serversideup/php:8.3-fpm-nginx

USER root

# Extensions the CRM needs on top of the image's defaults (pdo_mysql, zip, mbstring, opcache… are built in).
RUN install-php-extensions gd exif bcmath intl

# Laravel scheduler (hourly Xero sync) as a supervised background service next to PHP-FPM and Nginx.
COPY --chmod=755 docker/s6/laravel-scheduler /etc/s6-overlay/s6-rc.d/laravel-scheduler
RUN touch /etc/s6-overlay/user-bundles.d/user/contents.d/laravel-scheduler

# Startup step that makes sure the storage folders exist on the mounted volume.
COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/

ENV PHP_OPCACHE_ENABLE=1 \
    PHP_MEMORY_LIMIT=512M \
    # Documents up to 25 MB are accepted by the app.
    PHP_UPLOAD_MAX_FILE_SIZE=30M \
    PHP_POST_MAX_SIZE=32M \
    NGINX_CLIENT_MAX_BODY_SIZE=32M \
    # AI intake can take up to 4 minutes; Nginx waits as long as PHP's limit.
    PHP_MAX_EXECUTION_TIME=300 \
    # On start: storage:link, migrate --force, then config/route/view/event caches.
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION_TIMEOUT=120

USER www-data
WORKDIR /var/www/html

# Dependencies first, so code changes don't re-download them.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader --no-progress

COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions \
                storage/framework/views storage/logs bootstrap/cache

EXPOSE 8080
