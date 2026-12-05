<?php

/**
 * Plugin Name:       Korzen Bot Protection
 * Plugin URI:        https://korzen.dev/bot-protection/docs/wordpress
 * Description:       Stops spam registrations, fake sign-ups and login attacks on WordPress and WooCommerce, at registration, login and checkout, with no CAPTCHA.
 * x-release-please-start-version
 * Version:           3.1.0
 * x-release-please-end
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            Korzen
 * Author URI:        https://korzen.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       korzen-bot-protection
 * WC tested up to:   11.2
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/autoload.php';

/**
 * Declares the plugin compatible with WooCommerce's order tables and its block checkout:
 * it reads no order and keeps none.
 */
function korzen_bot_protection_declare_compatibility(): void
{
    if (class_exists(Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
}
add_action('before_woocommerce_init', 'korzen_bot_protection_declare_compatibility');

Korzen\BotProtection\WordPress\Plugin::boot();
