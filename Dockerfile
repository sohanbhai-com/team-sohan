# Render.com এর জন্য PHP সাপোর্ট (PHP 8.2 + Apache)
FROM php:8.2-apache

ENV PORT=10000
RUN sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
 && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername

COPY callback.php /var/www/html/callback.php
RUN chown -R www-data:www-data /var/www/html
EXPOSE 10000
