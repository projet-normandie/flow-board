<?php

use App\Kernel;

// Created by the deploy workflow. Checked before anything else is loaded: vendor/ and the cache are being replaced.
// The IPs written in the file, if any, still get through: echo 203.0.113.7 > var/maintenance.lock
$maintenanceLock = dirname(__DIR__) . '/var/maintenance.lock';
if (is_file($maintenanceLock)) {
    $allowedIps = preg_split('/[\s,]+/', (string) @file_get_contents($maintenanceLock), -1, PREG_SPLIT_NO_EMPTY) ?: [];

    // No proxy in front of the site: a client IP header could be forged, only the connecting address is used.
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowedIps, true)) {
        http_response_code(503);
        header('Retry-After: 60');
        header('Cache-Control: no-store');
        readfile(__DIR__ . '/maintenance.html');

        exit;
    }
}

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
