FROM php:8.0-apache
RUN docker-php-ext-install mysqli pdo_mysql

RUN apt-get update && \
 apt-get install -y cron 

RUN openssl req -new -x509 -days 30 -nodes -out /etc/ssl/certs/apache.crt -keyout /etc/ssl/private/apache.key -subj "/C=UA/ST=Lviv/L=Lviv/O=my/CN=localhost"
COPY ./apache-ssl.conf /etc/apache2/sites-available/my-ssl.conf

RUN a2enmod ssl && \
    a2enmod rewrite && \
    a2dissite 000-default default-ssl && \
    a2ensite my-ssl.conf

COPY renew-cert.sh /usr/local/bin/renew-cert.sh
RUN chmod +x /usr/local/bin/renew-cert.sh && \
    ln -s /usr/local/bin/renew-cert.sh /etc/cron.monthly/renew-cert

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

WORKDIR /var/www/html

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]