<?php

/**
 * The settings page.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

namespace Korzen\BotProtection\WordPress;

use Korzen\BotProtection\Cdn;

/**
 * The settings page, Settings > Korzen Bot Protection, for those who manage options: the
 * API key (never shown again once saved), the site key, the mode, the visitor's IP, the
 * CDN the site stands behind and whether the protected actions require the tag's token. A setting that cannot apply is
 * greyed out with its reason, never hidden, and its value is kept.
 */
final class Admin
{
    /** The page's slug and its settings group. */
    public const PAGE = 'korzen-bot-protection';

    /**
     * The page on the settings it shows.
     *
     * @param Settings $settings The settings as stored, and the constants of wp-config.php.
     */
    public function __construct(private readonly Settings $settings) {}

    /**
     * Adds the page's hooks: its fields on admin_init, its menu entry on admin_menu.
     */
    public function register(): void
    {
        add_action('admin_init', [$this, 'fields']);
        add_action('admin_menu', [$this, 'menu']);
    }

    /**
     * Adds the page under Settings, for those who manage options.
     */
    public function menu(): void
    {
        $title = __('Korzen Bot Protection', 'korzen-bot-protection');
        add_options_page($title, $title, 'manage_options', self::PAGE, [$this, 'page']);
    }

    /**
     * Registers the option, with the sanitizer that checks every field, and the page's
     * sections and fields.
     */
    public function fields(): void
    {
        register_setting(self::PAGE, Settings::OPTION, [
            'type' => 'array',
            'default' => [],
            'show_in_rest' => false,
            'sanitize_callback' => [$this, 'sanitize'],
        ]);
        add_settings_section('keys', __('Keys', 'korzen-bot-protection'), [$this, 'intro'], self::PAGE);
        add_settings_field('api_key', __('API key', 'korzen-bot-protection'), [$this, 'apiKey'], self::PAGE, 'keys', ['label_for' => 'korzen-api-key']);
        add_settings_field('site_key', __('Site key', 'korzen-bot-protection'), [$this, 'siteKey'], self::PAGE, 'keys', ['label_for' => 'korzen-site-key']);
        add_settings_section('protection', __('Protection', 'korzen-bot-protection'), [$this, 'none'], self::PAGE);
        add_settings_field('mode', __('Mode', 'korzen-bot-protection'), [$this, 'mode'], self::PAGE, 'protection');
        add_settings_field('ip', __("Visitor's IP", 'korzen-bot-protection'), [$this, 'ip'], self::PAGE, 'protection', ['label_for' => 'korzen-ip']);
        add_settings_field('cdn', __('CDN', 'korzen-bot-protection'), [$this, 'cdn'], self::PAGE, 'protection', ['label_for' => 'korzen-cdn']);
        add_settings_field('require_token', __("Require the tag's token", 'korzen-bot-protection'), [$this, 'requireToken'], self::PAGE, 'protection');
        add_settings_field('allow_rule_headers', __("Custom rules' headers", 'korzen-bot-protection'), [$this, 'allowRuleHeaders'], self::PAGE, 'protection', ['label_for' => 'korzen-allow-rule-headers']);
    }

    /**
     * What the page saves: each field checked, the stored API key kept when its field
     * comes back empty and its removal is not ticked.
     *
     * @param mixed $input The form's fields, as WordPress hands them to the sanitizer.
     *
     * @return array{api_key: string, site_key: string, mode: 'monitor'|'block', ip: 'socket'|'forwarded'|'cloudflare', cdn: string, require_token: bool, allow_rule_headers: list<string>}
     */
    public function sanitize(mixed $input): array
    {
        return Settings::sanitize($input, get_option(Settings::OPTION));
    }

    /**
     * Prints the page: the form options.php saves, with its nonce, for those who manage
     * options; nothing for anyone else.
     */
    public function page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('Korzen Bot Protection', 'korzen-bot-protection') . '</h1><form action="options.php" method="post">';
        settings_fields(self::PAGE);
        do_settings_sections(self::PAGE);
        submit_button();
        echo '</form></div>';
    }

    /**
     * Prints the keys' section: where both keys are, and what each one turns on; first, a
     * warning when KORZEN_API_URL was refused and the default address is called instead.
     */
    public function intro(): void
    {
        if ($this->settings->urlRefused) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html(
                sprintf(
                    /* translators: %s: the address called instead, the key's region's, such as https://eu.korzen.dev. */
                    __('KORZEN_API_URL in wp-config.php must be an https address (http only on this machine, for a test): %s is called instead.', 'korzen-bot-protection'),
                    $this->settings->url,
                ),
            ) . '</p></div>';
        }
        echo '<p>' . esc_html__('Both keys are on the Set-up page of your Korzen dashboard. Without an API key the plugin asks nothing and lets everyone through; without a site key it loads no tag.', 'korzen-bot-protection') . '</p>';
    }

    /**
     * Prints nothing: the protection section has no introduction.
     */
    public function none(): void {}

    /**
     * Prints the API key's field, always empty, with a box that removes the saved key, or
     * where the key comes from when wp-config.php defines it.
     */
    public function apiKey(): void
    {
        if ($this->settings->apiKeyFromConfig) {
            echo '<p>' . esc_html__('Set in wp-config.php (KORZEN_API_KEY).', 'korzen-bot-protection') . '</p>';

            return;
        }
        printf(
            '<input type="password" id="korzen-api-key" name="%s[api_key]" value="" class="regular-text" autocomplete="off" placeholder="%s">',
            esc_attr(Settings::OPTION),
            $this->settings->apiKey !== '' ? esc_attr__('Saved; leave empty to keep it', 'korzen-bot-protection') : '',
        );
        if ($this->settings->apiKey !== '') {
            printf(
                '<p><label><input type="checkbox" name="%s[remove_api_key]" value="1"> %s</label></p>',
                esc_attr(Settings::OPTION),
                esc_html__('Remove the saved key: the plugin then asks nothing and lets everyone through. A key typed above replaces it instead.', 'korzen-bot-protection'),
            );
        }
        echo '<p class="description">' . esc_html__('The secret key your server sends. It is never shown again once saved; to keep it out of the database, define KORZEN_API_KEY in wp-config.php instead.', 'korzen-bot-protection') . '</p>';
    }

    /**
     * Prints the site key's field, with the saved key.
     */
    public function siteKey(): void
    {
        printf(
            '<input type="text" id="korzen-site-key" name="%s[site_key]" value="%s" class="regular-text" autocomplete="off">',
            esc_attr(Settings::OPTION),
            esc_attr($this->settings->siteKey),
        );
        echo '<p class="description">' . esc_html__('The public key the tag carries, starting with kz_sk_.', 'korzen-bot-protection') . '</p>';
    }

    /**
     * Prints the mode's two choices, the saved one checked.
     */
    public function mode(): void
    {
        $modes = [
            Settings::MONITOR => __('Monitor: ask Bot Protection and let everyone through; the decisions show in your dashboard.', 'korzen-bot-protection'),
            Settings::BLOCK => __('Block: refuse what Bot Protection blocks.', 'korzen-bot-protection'),
        ];
        echo '<fieldset>';
        foreach ($modes as $value => $label) {
            printf(
                '<label><input type="radio" name="%s[mode]" value="%s"%s> %s</label><br>',
                esc_attr(Settings::OPTION),
                esc_attr($value),
                $this->settings->mode === $value ? ' checked' : '',
                esc_html($label),
            );
        }
        echo '</fieldset>';
        echo '<p class="description">' . esc_html__('Logins over XML-RPC (xmlrpc.php), which apps and password-guessing scripts use, are asked too, without the tag\'s token: in block mode only a block refuses them. If nothing on this site uses XML-RPC, turn it off.', 'korzen-bot-protection') . '</p>';
    }

    /**
     * Prints where the visitor's IP comes from, the saved choice selected.
     */
    public function ip(): void
    {
        $ips = [
            Settings::IP_SOCKET => __('The connection (nothing stands in front of this server)', 'korzen-bot-protection'),
            Settings::IP_FORWARDED => __('The last X-Forwarded-For entry (behind your own load balancer or proxy)', 'korzen-bot-protection'),
            Settings::IP_CLOUDFLARE => __('CF-Connecting-IP (only if this server takes traffic from Cloudflare alone)', 'korzen-bot-protection'),
        ];
        printf('<select id="korzen-ip" name="%s[ip]">', esc_attr(Settings::OPTION));
        foreach ($ips as $value => $label) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($value),
                $this->settings->ip === $value ? ' selected' : '',
                esc_html($label),
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('The last X-Forwarded-For entry needs a proxy that appends to the visitor\'s header. One that adds its own X-Forwarded-For line (HAProxy) needs nginx 1.23 or later in front of PHP: an older nginx hands PHP only the first line, the one the visitor wrote.', 'korzen-bot-protection') . '</p>';
    }

    /**
     * Prints the CDN the site stands behind, the saved one selected (none by default), and
     * the header to turn on at each CDN: its headers carry the visitor's JA4, and are read
     * only under the CDN named, since anyone reaching the server around it could send them.
     */
    public function cdn(): void
    {
        $cdns = [
            Settings::CDN_NONE => __('None', 'korzen-bot-protection'),
            Cdn::CLOUDFRONT => __('Amazon CloudFront', 'korzen-bot-protection'),
            Cdn::AZURE_FRONT_DOOR => __('Azure Front Door', 'korzen-bot-protection'),
            Cdn::VERCEL => __('Vercel', 'korzen-bot-protection'),
            Cdn::BUNNY => __('bunny.net', 'korzen-bot-protection'),
            Cdn::GOOGLE_CLOUD => __("Google Cloud's load balancer", 'korzen-bot-protection'),
            Cdn::FASTLY => __('Fastly', 'korzen-bot-protection'),
        ];
        printf('<select id="korzen-cdn" name="%s[cdn]" aria-describedby="korzen-cdn-help">', esc_attr(Settings::OPTION));
        foreach ($cdns as $value => $label) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($value),
                $this->settings->cdn === $value ? ' selected' : '',
                esc_html($label),
            );
        }
        echo '</select>';
        echo '<div id="korzen-cdn-help"><p class="description">' . esc_html__("The CDN in front of this site, whose headers carry the visitor's TLS fingerprint (JA4). Name one only if this server takes traffic from that CDN alone: anyone who reaches it another way could send these headers. Then turn on its header:", 'korzen-bot-protection') . '</p><ul>';
        $steps = [
            /* translators: %s: the three CloudFront headers, comma-separated. */
            sprintf(__('Amazon CloudFront: add %s to the origin request policy.', 'korzen-bot-protection'), 'CloudFront-Viewer-JA4-Fingerprint, CloudFront-Viewer-Header-Order, CloudFront-Viewer-Http-Version'),
            /* translators: %s: the header's name. */
            sprintf(__('Azure Front Door: it sends %s already.', 'korzen-bot-protection'), 'X-Azure-JA4-Fingerprint'),
            /* translators: %s: the header's name. */
            sprintf(__('Vercel: it sends %s already, on every plan.', 'korzen-bot-protection'), 'x-vercel-ja4-digest'),
            /* translators: %s: the header's name. */
            sprintf(__('bunny.net: it sends %s already.', 'korzen-bot-protection'), 'CDN-JA4'),
            /* translators: %s: the custom request header, as the backend service takes it. */
            sprintf(__("Google Cloud's load balancer: add the custom request header %s on the backend service.", 'korzen-bot-protection'), 'X-Client-JA4: {tls_ja4_fingerprint}'),
            /* translators: %s: the VCL line. */
            sprintf(__('Fastly: add %s to vcl_recv.', 'korzen-bot-protection'), 'set req.http.X-Client-JA4 = tls.client.ja4;'),
        ];
        foreach ($steps as $step) {
            echo '<li>' . esc_html($step) . '</li>';
        }
        echo '</ul></div>';
    }

    /**
     * The box that makes the login, the registration and the checkout require the tag's
     * token. Without both keys it is greyed out with the reason, and the stored value goes
     * back with the form in a hidden field, since a disabled box sends nothing.
     */
    public function requireToken(): void
    {
        $name = Settings::OPTION . '[require_token]';
        $on = $this->settings->requireToken;
        $reason = match (true) {
            !$this->settings->asks() => __('Needs the API key: without it the plugin asks nothing.', 'korzen-bot-protection'),
            $this->settings->siteKey === '' => __('Needs the site key: without the tag, no visitor carries a token.', 'korzen-bot-protection'),
            default => null,
        };
        $label = __("Login, registration and checkout require the tag's token: a script that never loads your pages is refused.", 'korzen-bot-protection');
        if ($reason === null) {
            printf('<input type="hidden" name="%s" value="0">', esc_attr($name));
            printf('<label><input type="checkbox" id="korzen-require-token" name="%s" value="1"%s> %s</label>', esc_attr($name), $on ? ' checked' : '', esc_html($label));
        } else {
            printf('<input type="hidden" name="%s" value="%s">', esc_attr($name), $on ? '1' : '0');
            printf('<label><input type="checkbox" id="korzen-require-token" value="1"%s disabled aria-describedby="korzen-require-token-reason"> %s</label>', $on ? ' checked' : '', esc_html($label));
            echo '<p class="description" id="korzen-require-token-reason">' . esc_html($reason) . '</p>';
        }
        echo '<p class="description">' . esc_html__('Start in monitor mode: your dashboard shows who would be refused for coming without one, and nobody is refused until you switch to block mode.', 'korzen-bot-protection') . '</p>';
    }

    /**
     * The headers the custom rules name, by commas: each a request
     * carries goes with its decision, so the site's own monitors and scripts that carry the
     * rule's secret are let through. A header a rule may not name is never sent.
     */
    public function allowRuleHeaders(): void
    {
        printf(
            '<input type="text" class="regular-text" id="korzen-allow-rule-headers" name="%s[allow_rule_headers]" value="%s" autocomplete="off" spellcheck="false" aria-describedby="korzen-allow-rule-headers-help">',
            esc_attr(Settings::OPTION),
            esc_attr(implode(', ', $this->settings->allowRuleHeaders)),
        );
        echo '<p class="description" id="korzen-allow-rule-headers-help">' . esc_html__("The headers your custom rules name, separated by commas, such as X-Monitor-Key. A request that carries one sends it with the decision, so your own monitors and scripts that carry the rule's secret are let through. A cookie, Authorization and the other headers a rule may not name are never sent.", 'korzen-bot-protection') . '</p>';
    }
}
