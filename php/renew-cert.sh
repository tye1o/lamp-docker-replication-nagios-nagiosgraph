#!/bin/bash
set -e

openssl req -new -x509 -days 30 -nodes \
    -out /etc/ssl/certs/apache.crt \
    -keyout /etc/ssl/private/apache.key \
    -subj "/C=UA/ST=Lviv/L=Lviv/O=my/CN=localhost"

/usr/sbin/apachectl -k graceful
echo "SSL certificate renewed and Apache reloaded."