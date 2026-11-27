FROM php:8.2-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev libzip-dev unzip default-mysql-client \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
 && a2enmod rewrite headers expires \
 && rm -rf /var/lib/apt/lists/*

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/bizpage.ini
COPY docker/entrypoint.sh /usr/local/bin/bizpage-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/bizpage-entrypoint && chmod +x /usr/local/bin/bizpage-entrypoint

WORKDIR /var/www/html
ENTRYPOINT ["bizpage-entrypoint"]
CMD ["apache2-foreground"]
