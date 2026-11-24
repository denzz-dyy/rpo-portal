FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod headers \
 && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' /etc/apache2/sites-available/000-default.conf

# The app hard-codes the /rpo-portal/ URL prefix, so keep that folder name.
COPY rpo-portal/ /var/www/html/rpo-portal/
COPY docker/index.php /var/www/html/index.php
COPY docker/portal.conf /etc/apache2/conf-enabled/portal.conf
COPY docker/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

RUN mkdir -p /var/www/html/rpo-portal/uploads/forms /var/www/html/rpo-portal/uploads/profiles /var/www/html/rpo-portal/uploads/submissions \
 && chown -R www-data:www-data /var/www/html/rpo-portal/uploads

EXPOSE 10000
