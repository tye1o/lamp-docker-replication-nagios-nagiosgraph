-- Створюємо БД для демо-банку
CREATE DATABASE IF NOT EXISTS bank_app
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE bank_app;

-- 1) Користувачі
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(255) NOT NULL UNIQUE,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2) Рахунки
CREATE TABLE accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    account_number  VARCHAR(32)  NOT NULL UNIQUE,
    currency        CHAR(3)      NOT NULL DEFAULT 'UAH',
    balance         DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_accounts_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3) Магазини
CREATE TABLE merchants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(255) NOT NULL,
    category    VARCHAR(100) NOT NULL,
    city        VARCHAR(100)
) ENGINE=InnoDB;

-- 4) Транзакції
CREATE TABLE transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT,
    account_id  INT UNSIGNED NOT NULL,
    merchant_id INT UNSIGNED NULL,
    amount      DECIMAL(12,2) NOT NULL,
    type ENUM('DEPOSIT','PAYMENT') NOT NULL,
    description VARCHAR(255),
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tx_account (account_id),
    INDEX idx_tx_merchant (merchant_id),
    INDEX idx_tx_account_created (account_id, created_at),
    PRIMARY KEY (id, created_at)
) ENGINE=InnoDB;

-- 5) Тестові дані
INSERT INTO users (name, email) VALUES
  ('Denis',  'denis@example.com'),
  ('Polina', 'polina@example.com');

INSERT INTO accounts (user_id, account_number, currency, balance) VALUES
  (1, 'UA0001', 'UAH', 10000.00),
  (2, 'UA0002', 'UAH',  5000.00);

INSERT INTO merchants (name, category, city) VALUES
  ('ATB Market',      'Groceries', 'Lviv'),
  ('UCU Cafeteria',   'Food',      'Lviv'),
  ('Rozetka',         'Electronics','Kyiv');

INSERT INTO transactions (account_id, merchant_id, amount, type, description)
VALUES
  (1, 1,  -350.50, 'PAYMENT',      'atb'),
  (1, 2,  -120.00, 'PAYMENT',      'ktb'),
  (1, NULL, 5000,  'DEPOSIT',      'salary'),
  (2, 3,  -999.99, 'PAYMENT',      'rtb'),
  (2, NULL, 2000,  'DEPOSIT',      'salary');

ALTER TABLE transactions
PARTITION BY RANGE (TO_DAYS(created_at)) (

    PARTITION p2025_11 VALUES LESS THAN (TO_DAYS('2025-12-01')),

    PARTITION pmax VALUES LESS THAN (MAXVALUE)
);

DELIMITER //

CREATE EVENT IF NOT EXISTS ev_auto_manage_partitions
ON SCHEDULE EVERY 1 DAY
DO
BEGIN
    DECLARE partition_drop VARCHAR(64);
    DECLARE partition_add  VARCHAR(64);
    DECLARE next_limit     BIGINT;
    DECLARE p_exists       INT;

    SELECT PARTITION_NAME INTO partition_drop
    FROM INFORMATION_SCHEMA.PARTITIONS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'transactions'
      AND PARTITION_NAME != 'pmax'
      AND CAST(PARTITION_DESCRIPTION AS UNSIGNED)
            < TO_DAYS(NOW() - INTERVAL 1 YEAR)
    ORDER BY PARTITION_DESCRIPTION ASC
    LIMIT 1;

    IF partition_drop IS NOT NULL THEN
        SET @sql = CONCAT(
            'ALTER TABLE transactions DROP PARTITION ',
            partition_drop
        );

        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;

    SET partition_add = DATE_FORMAT(
        DATE_ADD(NOW(), INTERVAL 1 MONTH),
        'p%Y_%m'
    );

    SELECT COUNT(*) INTO p_exists
    FROM INFORMATION_SCHEMA.PARTITIONS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'transactions'
      AND PARTITION_NAME = partition_add;

    IF p_exists = 0 THEN
        
        SET next_limit = TO_DAYS(
            DATE_ADD(
                LAST_DAY(DATE_ADD(NOW(), INTERVAL 1 MONTH)),
                INTERVAL 1 DAY
            )
        );

        SET @sql = CONCAT(
            'ALTER TABLE transactions ',
            'REORGANIZE PARTITION pmax INTO (',
                'PARTITION ', partition_add, ' VALUES LESS THAN (', next_limit, '), ',
                'PARTITION pmax VALUES LESS THAN MAXVALUE',
            ')'
        );

        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;

    END IF;

END//

DELIMITER ;