<?php

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
const DB_NAME = 'gsn_school_payments';
define('DB_USER', getenv('DB_USER') ?: '');
define('DB_PASS', getenv('DB_PASS') ?: '');
const DB_CHARSET = 'utf8mb4';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        $safe = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        die('<div style="font-family:Arial;padding:24px;max-width:800px;margin:40px auto"><h2>Database connection failed</h2><p>Check <code>config/database.php</code>, make sure MySQL is running, and import the SQL file in <code>sql/gsn_school_payments.sql</code>.</p><details><summary>Technical details</summary><pre style="white-space:pre-wrap">' . $safe . '</pre></details></div>');
    }

    return $pdo;
}
