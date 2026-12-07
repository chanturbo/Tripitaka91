<?php
/**
 * Loads secret configuration (DB credentials, API keys, shared app token)
 * from a PHP file that lives OUTSIDE the web root, so a misconfigured server
 * that serves .php as plain text cannot leak them.
 *
 * Lookup order:
 *   1. Path in the TRI91_SECRETS_FILE environment variable (if set)
 *   2. <parent of web root>/tri91_config/secrets.php
 *      (this file is <web root>/workspace/secrets_loader.php, so that is
 *       __DIR__/../../tri91_config/secrets.php)
 *
 * The secrets file must `return [ 'db_host' => ..., ... ];`
 * Template: tri91_config/secrets.example.php in the repo.
 *
 * This file itself contains no secrets.
 */

if (!function_exists('tri91_secret')) {
    function tri91_secrets() {
        static $secrets = null;
        if ($secrets !== null) {
            return $secrets;
        }

        $candidates = [];
        $env = getenv('TRI91_SECRETS_FILE');
        if ($env !== false && $env !== '') {
            $candidates[] = $env;
        }
        $candidates[] = dirname(__DIR__, 2) . '/tri91_config/secrets.php';

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $loaded = require $path;
                if (is_array($loaded)) {
                    $secrets = $loaded;
                    return $secrets;
                }
                error_log('tri91: secrets file did not return an array: ' . $path);
            }
        }

        error_log('tri91: secrets file not found; looked in: ' . implode(', ', $candidates));
        // Generic message only: never reveal paths or values to the client.
        throw new Exception('Server configuration error');
    }

    function tri91_secret($key, $default = null) {
        $secrets = tri91_secrets();
        return array_key_exists($key, $secrets) ? $secrets[$key] : $default;
    }
}
