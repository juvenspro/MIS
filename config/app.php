<?php

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'SchoolPay');
define('APP_VERSION', '1.0.0');
define('STUDENT_DEFAULT_PASSWORD', getenv('STUDENT_DEFAULT_PASSWORD') ?: '');

date_default_timezone_set('Africa/Kigali');

function app_base_url(): string
{
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(APP_ROOT);

    if ($documentRoot && $appRoot) {
        $doc = str_replace('\\', '/', rtrim($documentRoot, '/\\'));
        $root = str_replace('\\', '/', rtrim($appRoot, '/\\'));
        if (stripos($root, $doc) === 0) {
            $relative = substr($root, strlen($doc));
            return rtrim($relative, '/');
        }
    }
    return '';
}

function url(string $path = ''): string
{
    return app_base_url() . '/' . ltrim($path, '/');
}
