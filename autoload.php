<?php

/**
 * Loads the plugin's classes and the PHP SDK's: from sdk/ in the plugin as it ships (the
 * package copies the SDK there), else from this repository's php/src while developing.
 * The SDK is the one korzen/bot-protection publishes; WordPress has no Composer, so the
 * plugin carries its own copy.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

// Only WordPress loads it: a request for this file alone runs nothing.
if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(static function (string $name): void {
    $roots = [
        'Korzen\\BotProtection\\WordPress\\' => [__DIR__ . '/src/'],
        'Korzen\\BotProtection\\' => [__DIR__ . '/sdk/', dirname(__DIR__) . '/php/src/'],
    ];
    foreach ($roots as $prefix => $dirs) {
        if (!str_starts_with($name, $prefix)) {
            continue;
        }
        $file = strtr(substr($name, strlen($prefix)), '\\', '/') . '.php';
        foreach ($dirs as $dir) {
            if (is_file($dir . $file)) {
                require_once $dir . $file;

                return;
            }
        }

        return;
    }
});
