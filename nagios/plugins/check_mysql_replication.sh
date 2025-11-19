#!/usr/bin/env bash
set -e

usage() { 
  echo "Usage: $0 -H host -u user -p pass -w warn_sec -c crit_sec"
  exit 3
}

# Парсимо аргументи командного рядка
while getopts "H:u:p:w:c:" o; do
  case "$o" in
    H) HOST="$OPTARG";;
    u) USER="$OPTARG";;
    p) PASS="$OPTARG";;
    w) WARN="$OPTARG";;
    c) CRIT="$OPTARG";;
    *) usage;;
  esac
done

# Перевіряємо чи всі параметри передані
[ -z "$HOST" ] || [ -z "$USER" ] || [ -z "$PASS" ] || [ -z "$WARN" ] || [ -z "$CRIT" ] && usage

# Отримуємо статус реплікації (підтримка і старого SLAVE, і нового REPLICA)
OUT=$(mysql -h "$HOST" -u "$USER" -p"$PASS" -e "SHOW SLAVE STATUS\G" 2>/dev/null || true)
if [ -z "$OUT" ]; then
  OUT=$(mysql -h "$HOST" -u "$USER" -p"$PASS" -e "SHOW REPLICA STATUS\G" 2>/dev/null || true)
fi

# Якщо не можемо отримати статус - критична помилка
[ -z "$OUT" ] && echo "CRITICAL: cannot read replication status" && exit 2

# Витягуємо важливі поля (підтримка обох синтаксисів: Slave_* та Replica_*)
IO=$(echo "$OUT"  | awk -F: '/(Slave_IO_Running|Replica_IO_Running)/ {gsub(/ /,"",$2); print $2; exit}')
SQL=$(echo "$OUT" | awk -F: '/(Slave_SQL_Running|Replica_SQL_Running)/ {gsub(/ /,"",$2); print $2; exit}')
SBM=$(echo "$OUT" | awk -F: '/Seconds_Behind_Master/ {gsub(/ /,"",$2); print $2}')

# Fallback значення - якщо не знайдено, вважаємо що не працює
[ -z "$IO" ] && IO="No"
[ -z "$SQL" ] && SQL="No"

# Перевіряємо чи потоки реплікації працюють
if [ "$IO" != "Yes" ] || [ "$SQL" != "Yes" ]; then
  echo "CRITICAL: IO=$IO SQL=$SQL"
  exit 2
fi

# NULL або пусте значення lag = 0
if [ "$SBM" = "NULL" ] || [ -z "$SBM" ]; then
  SBM=0
fi

# Перевіряємо затримку реплікації (конвертуємо в число)
SBM_NUM=$(printf "%.0f" "$SBM" 2>/dev/null || echo "0")

if [ "$SBM_NUM" -ge "$CRIT" ]; then
  echo "CRITICAL: replication lag ${SBM_NUM}s | lag=${SBM_NUM}s;$WARN;$CRIT;0;"
  exit 2
fi

if [ "$SBM_NUM" -ge "$WARN" ]; then
  echo "WARNING: replication lag ${SBM_NUM}s | lag=${SBM_NUM}s;$WARN;$CRIT;0;"
  exit 1
fi

# Все OK
echo "OK: replication running (IO=$IO, SQL=$SQL), lag ${SBM_NUM}s | lag=${SBM_NUM}s;$WARN;$CRIT;0;"
exit 0