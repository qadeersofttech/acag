<?php
/**
 * Configuration for the Unofficial ACAG Application Status Checker.
 * Reads ACAG_ACCESS_TOKEN directly from the local .env file.
 */

define('ACAG_API_URL', 'https://acagapi.punjab.gov.pk/api/Construction/GetCitizenApplicationStatus');

/**
 * Return the Bearer access token from the local .env file.
 */
function get_configured_token(): string
{
    $envPath = __DIR__ . '/.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        return '';
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return '';
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        if ($key === 'ACAG_ACCESS_TOKEN') {
            $val = trim(substr($trimmed, $pos + 1));
            $val = trim($val, "\"'");
            return preg_replace('/^Bearer\s+/i', '', $val) ?? '';
        }
    }

    return '';
}
