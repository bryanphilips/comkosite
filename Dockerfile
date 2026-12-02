# Local/containerised run of the site. Production (VPS) runs Nginx +
# PHP-FPM 8.5 — this image tracks the same PHP major/minor so behaviour
# (deprecations, extensions) matches.
FROM php:8.5-apache

# Apache modules used by .htaccess (clean URLs, security headers, caching, gzip)
RUN a2enmod rewrite headers expires deflate

# zip is needed to read uploaded .xlsx market data; production php.ini defaults.
RUN apt-get update && apt-get install -y --no-install-recommends unzip libzip-dev \
  && docker-php-ext-install zip \
  && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
  && printf 'expose_php=Off\nupload_max_filesize=20M\npost_max_size=21M\n' > "$PHP_INI_DIR/conf.d/zz-comksite.ini" \
  && rm -rf /var/lib/apt/lists/*

# Allow .htaccess overrides in the docroot
RUN sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --no-scripts

COPY . .
# The admin panel writes market data + schedule files here.
RUN chown -R www-data:www-data assets/data
