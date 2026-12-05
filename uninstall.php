<?php

/**
 * Deleting the plugin removes the one thing it stores: its settings.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// On a network, each site keeps its own settings.
if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $korzen_bot_protection_site) {
        delete_blog_option($korzen_bot_protection_site, 'korzen_bot_protection');
    }
} else {
    delete_option('korzen_bot_protection');
}
