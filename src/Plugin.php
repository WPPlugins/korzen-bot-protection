<?php

/**
 * The plugin in WordPress: its hooks.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

namespace Korzen\BotProtection\WordPress;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * The plugin in WordPress: it loads the tag on every page and the login page, and asks
 * Bot Protection before a login, a registration (WordPress's and WooCommerce's) and a
 * WooCommerce checkout (the classic one and the block one). In monitor mode it only asks;
 * in block mode it refuses what Bot Protection blocks. Any failure lets the visitor
 * through.
 */
final class Plugin
{
    /** The plugin's version, kept with korzen-bot-protection.php's header by the release. */
    // phpcs:ignore Squiz.Commenting.InlineComment.InvalidEndChar -- the release's marker, read as written.
    public const VERSION = '3.1.0'; // x-release-please-version

    /**
     * The integration the plugin's calls name in Korzen-Sdk: its own, not the PHP SDK's it
     * carries, since what Bot Protection learns of the headers a server forwards is learned
     * per integration.
     */
    public const SDK = 'wordpress/' . self::VERSION;

    /** The tag's script handle. */
    public const HANDLE = 'korzen-bot-protection-tag';
    /** The error code a refusal carries, in a WP_Error or the Store API's answer. */
    public const ERROR = 'korzen_bot_protection';
    /** After WordPress's own checks (20) and WooCommerce's (10): a refusal is the last word. */
    private const LATE = 99;

    /**
     * Each action's verdict, asked once a request.
     *
     * @var array<string, Verdict>
     */
    private array $asked = [];

    /**
     * Whether the request is the REST API's.
     *
     * @var \Closure(): bool
     */
    private readonly \Closure $rest;

    /**
     * Whether the request is XML-RPC's.
     *
     * @var \Closure(): bool
     */
    private readonly \Closure $xmlrpc;

    /**
     * The refusal of an XML-RPC login of this request: every one after it is refused too.
     *
     * @var Verdict|null
     */
    private ?Verdict $xmlrpcRefused = null;

    /**
     * The plugin on its settings and the request; boot() makes the real one.
     *
     * @param Settings                $settings The plugin's settings.
     * @param Shield                  $shield   Asks Bot Protection.
     * @param array<array-key, mixed> $server   PHP's $_SERVER.
     * @param (\Closure(): bool)|null $rest     Whether the request is the REST API's, whose
     *                                          logins are an app's: REST_REQUEST when null.
     * @param (\Closure(): bool)|null $xmlrpc   Whether the request is XML-RPC's:
     *                                          XMLRPC_REQUEST when null.
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Shield $shield,
        private readonly array $server,
        ?\Closure $rest = null,
        ?\Closure $xmlrpc = null,
    ) {
        $this->rest = $rest ?? static fn (): bool => \defined('REST_REQUEST') && \constant('REST_REQUEST') === true;
        $this->xmlrpc = $xmlrpc ?? static fn (): bool => \defined('XMLRPC_REQUEST') && \constant('XMLRPC_REQUEST') === true;
    }

    /**
     * The plugin on this request's settings, its hooks added; the settings page too in the admin.
     */
    public static function boot(): self
    {
        $settings = Settings::from(
            get_option(Settings::OPTION),
            \defined('KORZEN_API_KEY') ? \constant('KORZEN_API_KEY') : null,
            \defined('KORZEN_API_URL') ? \constant('KORZEN_API_URL') : null,
        );
        // The request as it came, read whole: its headers are the signals sent to Bot
        // Protection, which bounds them; sanitizing would change what it reads.
        $plugin = new self($settings, new Shield($settings), $_SERVER);
        $plugin->register();
        if (is_admin()) {
            (new Admin($settings))->register();
        }

        return $plugin;
    }

    /**
     * Adds the plugin's hooks: the tag, and the protected actions, after WordPress's and
     * WooCommerce's own checks.
     */
    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueueTag']);
        add_action('login_enqueue_scripts', [$this, 'enqueueTag']);
        add_filter('script_loader_tag', [$this, 'tagAttributes'], 10, 2);
        add_filter('authenticate', [$this, 'login'], self::LATE, 2);
        add_filter('registration_errors', [$this, 'registration'], self::LATE);
        add_filter('woocommerce_process_registration_errors', [$this, 'registration'], self::LATE);
        add_action('woocommerce_after_checkout_validation', [$this, 'checkout'], self::LATE, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$this, 'storeCheckout'], self::LATE);
    }

    /** Loads the tag, once a site key is set. */
    public function enqueueTag(): void
    {
        if ($this->settings->siteKey === '') {
            return;
        }
        // No version: the tag is Korzen's, served with its own caching, and a ?ver= would
        // only split that cache.
        wp_enqueue_script(self::HANDLE, $this->settings->tagUrl(), [], null, ['strategy' => 'async', 'in_footer' => false]); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
    }

    /**
     * The tag's <script> with its site key, and async where WordPress did not add it.
     *
     * @param mixed $tag    The <script> element WordPress prints.
     * @param mixed $handle The script's handle.
     */
    public function tagAttributes(mixed $tag, mixed $handle): mixed
    {
        if ($handle !== self::HANDLE || !\is_string($tag)) {
            return $tag;
        }
        $attrs = ' data-site-key="' . esc_attr($this->settings->siteKey) . '"' . (str_contains($tag, ' async') ? '' : ' async');

        return preg_replace('/<script\b/', '<script' . $attrs, $tag, 1) ?? $tag;
    }

    /**
     * WordPress's authenticate filter, after the password was checked: a login form's post
     * is asked about whether its password was right or not, so a refusal tells a bot
     * nothing about the password. An XML-RPC login is asked as /xmlrpc.php, each one of a
     * system.multicall in turn; a REST API login (an application password) is not asked.
     *
     * @param mixed $user     The user, a WP_Error, or null, as the filters before gave it.
     * @param mixed $username The username the form posted.
     */
    public function login(mixed $user, mixed $username): mixed
    {
        if (!$this->post() || !\is_string($username) || trim($username) === '' || ($this->rest)()) {
            return $user;
        }
        if (($this->xmlrpc)()) {
            return $this->xmlrpcLogin($user);
        }
        return $this->verdict('/login')->refused() ? new \WP_Error(self::ERROR, self::refusal()) : $user;
    }

    /**
     * An XML-RPC login, asked each time: a system.multicall carries many, the oldest way to
     * try passwords in bulk, and once one is refused every one after it in the request is
     * refused without asking again. Its client is an app that never ran the tag, so no
     * token is required, and only a block refuses it (see Shield::ask).
     *
     * @param mixed $user The user, a WP_Error, or null, as the filters before gave it.
     */
    private function xmlrpcLogin(mixed $user): mixed
    {
        if ($this->xmlrpcRefused === null) {
            $verdict = $this->shield->ask($this->server, '/xmlrpc.php', true);
            if (!$verdict->refused()) {
                return $user;
            }
            $this->xmlrpcRefused = $verdict;
        }

        return new \WP_Error(self::ERROR, self::refusal());
    }

    /**
     * WordPress's registration_errors and WooCommerce's woocommerce_process_registration_errors.
     *
     * @param mixed $errors The registration's errors, a WP_Error.
     */
    public function registration(mixed $errors): mixed
    {
        if ($errors instanceof \WP_Error && $this->post()) {
            if ($this->verdict('/signup')->refused()) {
                $errors->add(self::ERROR, self::refusal());
            }
        }

        return $errors;
    }

    /**
     * The classic checkout's woocommerce_after_checkout_validation.
     *
     * @param mixed $data   The checkout's posted data, unread.
     * @param mixed $errors The checkout's errors, a WP_Error.
     */
    public function checkout(mixed $data, mixed $errors): void
    {
        if (!$errors instanceof \WP_Error) {
            return;
        }
        if ($this->verdict('/checkout')->refused()) {
            $errors->add(self::ERROR, self::refusal());
        }
    }

    /**
     * The block checkout's woocommerce_store_api_checkout_update_order_from_request: a
     * refusal is the Store API's error, which the checkout shows as text.
     *
     * @throws RouteException When the checkout is refused.
     */
    public function storeCheckout(): void
    {
        if ($this->verdict('/checkout')->refused()) {
            // The Store API answers the message in JSON, and the checkout shows it as text.
            throw new RouteException(self::ERROR, self::refusal(), 403); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * The verdict on a protected action, asked once a request.
     *
     * @param string $action The protected action's name: /login, /signup or /checkout.
     */
    private function verdict(string $action): Verdict
    {
        if (!isset($this->asked[$action])) {
            $this->asked[$action] = $this->shield->ask($this->server, $action);
        }

        return $this->asked[$action];
    }

    /**
     * What a refused visitor reads: a message that says nothing of why.
     */
    private static function refusal(): string
    {
        return __('Your request could not be completed. Please try again later.', 'korzen-bot-protection');
    }

    /**
     * Whether the request is a form's post.
     */
    private function post(): bool
    {
        return ($this->server['REQUEST_METHOD'] ?? '') === 'POST';
    }
}
