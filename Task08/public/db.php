<?php
// Подключение к БД SQLite 
$dataDir = __DIR__ . '/../data';
$dbFile  = $dataDir . '/sto.db';

// Автосоздание БД из db_init.sql при первом запуске
if (!file_exists($dbFile)) {
    $tmp = new PDO('sqlite:' . $dbFile);
    $tmp->exec(file_get_contents($dataDir . '/db_init.sql'));
}

try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $e) {
    die('Ошибка подключения к БД: ' . htmlspecialchars($e->getMessage()));
}