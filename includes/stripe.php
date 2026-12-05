<?php

/*
|--------------------------------------------------------------------------
| Stripe Helper
|--------------------------------------------------------------------------
| Loads the Stripe library and settings in one place, so every payment
| page sets Stripe up the same way.
*/

require_once __DIR__ . '/../vendor/autoload.php';

if (!function_exists('stripeConfig')) {
    /**
     * Load config/stripe.php and set the API key.
     * Throws an Exception with a clear message if it is not set up yet.
     */
    function stripeConfig(): array
    {
        $configFile = __DIR__ . '/../config/stripe.php';

        if (!file_exists($configFile)) {
            throw new Exception(
                'Stripe is not set up. Copy config/stripe.example.php to '
                . 'config/stripe.php and add your secret key.'
            );
        }

        $config = require $configFile;

        if (
            empty($config['secret_key'])
            || str_contains($config['secret_key'], 'REPLACE')
        ) {
            throw new Exception(
                'Stripe secret key is missing. Add it in config/stripe.php.'
            );
        }

        \Stripe\Stripe::setApiKey($config['secret_key']);

        return $config;
    }
}

if (!function_exists('appBaseUrl')) {
    /**
     * Build the website's base URL from the current request,
     * e.g. http://localhost:8000 or http://localhost/Junior_Library
     * Stripe needs a full URL to send the user back after paying.
     */
    function appBaseUrl(): string
    {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $scheme  = $isHttps ? 'https' : 'http';
        $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $folder  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

        return $scheme . '://' . $host . $folder;
    }
}

if (!function_exists('toStripeAmount')) {
    /**
     * Convert ringgit to sen. Stripe uses the smallest currency unit.
     * RM 5.50 -> 550
     */
    function toStripeAmount($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
