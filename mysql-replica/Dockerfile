FROM mysql:8.0

# Копіюємо тільки один init скрипт
COPY init-replica.sh /docker-entrypoint-initdb.d/
RUN chmod +x /docker-entrypoint-initdb.d/init-replica.sh