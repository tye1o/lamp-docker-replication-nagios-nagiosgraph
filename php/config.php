<?php

$DB_NAME = 'bank_app';

$DB_USER = 'app';
$DB_PASS = 'app_pass';

$MAIN_HOST    = 'mysql-main';
$REPLICA_HOST = 'mysql-replica';

function get_main_pdo(): PDO {
    global $DB_NAME, $DB_USER, $DB_PASS, $MAIN_HOST;
    return new PDO(
        "mysql:host=$MAIN_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

function get_replica_pdo(): PDO {
    global $DB_NAME, $DB_USER, $DB_PASS, $REPLICA_HOST;
    return new PDO(
        "mysql:host=$REPLICA_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}
