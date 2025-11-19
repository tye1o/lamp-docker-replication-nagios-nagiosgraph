#!/bin/bash
set -e

echo "=== Configuring Replication ==="

# Чекаємо mysql-main
until mysql -h mysql-main -uroot -p${MYSQL_ROOT_PASSWORD} -e "SELECT 1" 2>/dev/null; do
  echo "Waiting for mysql-main..."
  sleep 2
done

echo "✓ mysql-main is accessible!"

# Налаштовуємо реплікацію
mysql -uroot -p${MYSQL_ROOT_PASSWORD} <<-EOSQL
    CHANGE MASTER TO
      MASTER_HOST='mysql-main',
      MASTER_USER='repl',
      MASTER_PASSWORD='repl_pass',
      MASTER_AUTO_POSITION=1;
    
    START SLAVE;
EOSQL

echo "✓ Replication started!"