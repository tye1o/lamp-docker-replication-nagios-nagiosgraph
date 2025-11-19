-- створюємо користувача для реплікації
CREATE USER IF NOT EXISTS 'repl'@'%' IDENTIFIED BY 'repl_pass';
GRANT REPLICATION SLAVE ON *.* TO 'repl'@'%';

-- користувач для застосунку (PHP)
CREATE USER IF NOT EXISTS 'app'@'%' IDENTIFIED BY 'app_pass';

-- користувач для Nagios моніторингу
CREATE USER IF NOT EXISTS 'nagios'@'%' IDENTIFIED BY 'nagiospass';
GRANT REPLICATION CLIENT ON *.* TO 'nagios'@'%';

-- демо-база
CREATE DATABASE IF NOT EXISTS demo;

-- права на демо-базу
GRANT SELECT ON demo.* TO 'nagios'@'%';  
GRANT ALL PRIVILEGES ON demo.* TO 'app'@'%';
FLUSH PRIVILEGES;