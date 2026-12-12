FROM php:8.2-apache

RUN a2enmod rewrite headers \
 && printf "upload_max_filesize=50M\npost_max_size=55M\nmax_execution_time=120\nmemory_limit=256M\n" > /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/html
COPY . /var/www/html/
COPY start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh && chmod +x /usr/local/bin/start.sh \
 && rm -f /var/www/html/Dockerfile /var/www/html/start.sh /var/www/html/README.txt

CMD ["bash", "/usr/local/bin/start.sh"]
