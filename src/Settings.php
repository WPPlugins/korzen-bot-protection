<?php

/**
 * The plugin's settings.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

namespace Korzen\BotProtection\WordPress;

use Korzen\BotProtection\Bounds;
use Korzen\BotProtection\Cdn;
use Korzen\BotProtection\Client;
use Korzen\BotProtection\DecideRequest;

/**
 * The plugin's settings, one WordPress option: the API key, the site key, the mode, where
 * the visitor's IP comes from, the CDN the site stands behind, whether the protected
 * actions require the tag's token and the headers the custom rules name. Nothing else is
 * stored. KORZEN_API_KEY, defined in
 * wp-config.php, wins over the stored key, so the key can stay out of the database.
 */
final class Settings
{
    /** The option that holds the settings. */
    public const OPTION = 'korzen_bot_protection';

    /** Asks Bot Protection and lets every visitor through: the decisions show in the dashboard. */
    public const MONITOR = 'monitor';
    /** Asks Bot Protection and applies its answer: block refuses. */
    public const BLOCK = 'block';

    /** The connection's address (REMOTE_ADDR): nothing stands in front of the server. */
    public const IP_SOCKET = 'socket';
    /** The last X-Forwarded-For entry: the one the site's own load balancer or proxy appended. */
    public const IP_FORWARDED = 'forwarded';
    /** CF-Connecting-IP: only for a server that takes traffic from Cloudflare alone. */
    public const IP_CLOUDFLARE = 'cloudflare';

    public const IPS = [self::IP_SOCKET, self::IP_FORWARDED, self::IP_CLOUDFLARE];

    /** No CDN named: no CDN's header is read. */
    public const CDN_NONE = '';

    /**
     * The CDNs the settings may name, by the PHP SDK's names (Cdn::HEADERS): their headers
     * carry the visitor's JA4 and, on CloudFront, the header order and HTTP version.
     */
    public const CDNS = [Cdn::CLOUDFRONT, Cdn::AZURE_FRONT_DOOR, Cdn::VERCEL, Cdn::BUNNY, Cdn::GOOGLE_CLOUD, Cdn::FASTLY];

    /** A key as the dashboard shows it: visible ASCII, without spaces. */
    private const KEY = '/^[\x21-\x7e]{1,256}$/D';

    /** A header's name, lower-cased, as an custom rule names it: an HTTP token of at most 64 bytes. */
    private const HEADER_NAME = '/^[!#$%&\'*+.^_`|~0-9a-z-]{1,64}$/D';

    /** The most headers kept: the largest plan's rules that allow. */
    private const MAX_ALLOW_RULE_HEADERS = 30;

    /**
     * The settings; from() reads them from WordPress.
     *
     * @param string                            $apiKey           The secret key the server sends; '' when none is set.
     * @param string                            $siteKey          The public key the tag carries; '' when none is set.
     * @param 'monitor'|'block'                 $mode             Whether a refusal is applied.
     * @param 'socket'|'forwarded'|'cloudflare' $ip               Where the visitor's IP comes from.
     * @param bool                              $apiKeyFromConfig Whether the key comes from KORZEN_API_KEY, not the option.
     * @param string                            $url              Bot Protection's address, KORZEN_API_URL or the SDK's default.
     * @param bool                              $requireToken     Whether the login, the registration and the checkout require
     *                                                            the tag's token, as stored; it applies only with both keys (requiresToken()).
     * @param bool                              $urlRefused       Whether KORZEN_API_URL was set to an address the plugin does not call
     *                                                            (not https, or http off loopback): the default is used, and the settings page says so.
     * @param string                            $cdn              The CDN the site stands behind, one of CDNS, whose headers are read;
     *                                                            CDN_NONE ('') names none and reads none.
     * @param array<int, string>                $allowRuleHeaders The headers the custom rules name, lower-cased: each a request carries
     *                                                            goes with its decision, never one a rule may not name.
     *
     * @phpstan-param list<string> $allowRuleHeaders
     */
    public function __construct(
        #[\SensitiveParameter] public readonly string $apiKey = '',
        public readonly string $siteKey = '',
        public readonly string $mode = self::MONITOR,
        public readonly string $ip = self::IP_SOCKET,
        public readonly bool $apiKeyFromConfig = false,
        public readonly string $url = Client::DEFAULT_URL,
        public readonly bool $requireToken = false,
        public readonly bool $urlRefused = false,
        public readonly string $cdn = self::CDN_NONE,
        public readonly array $allowRuleHeaders = [],
    ) {}

    /**
     * The settings from the stored option and the constants wp-config.php may define; a
     * value that is not one the settings page would save is left at its default. A
     * KORZEN_API_URL the SDK would not call (an https URL, or http on loopback for a test)
     * is the default too, and urlRefused says so: http elsewhere would send the key in clear.
     * The default is the region the keys name (Client::regionUrl), so the calls and the tag
     * never reach another region.
     *
     * @param mixed $option      What get_option() returned.
     * @param mixed $constantKey KORZEN_API_KEY, or null when it is not defined.
     * @param mixed $constantUrl KORZEN_API_URL, or null when it is not defined.
     */
    public static function from(mixed $option, mixed $constantKey = null, mixed $constantUrl = null): self
    {
        $o = \is_array($option) ? $option : [];
        $fromConfig = \is_string($constantKey) && self::key($constantKey) !== '';
        $apiKey = $fromConfig ? self::key($constantKey) : self::key($o['api_key'] ?? '');
        $siteKey = self::key($o['site_key'] ?? '');
        $region = Client::regionUrl($apiKey !== '' ? $apiKey : $siteKey);
        $url = \is_string($constantUrl) && $constantUrl !== '' ? Bounds::apiUrl($constantUrl) : $region;

        return new self(
            apiKey: $apiKey,
            siteKey: $siteKey,
            mode: ($o['mode'] ?? null) === self::BLOCK ? self::BLOCK : self::MONITOR,
            ip: self::ip($o['ip'] ?? null),
            apiKeyFromConfig: $fromConfig,
            url: $url ?? $region,
            requireToken: ($o['require_token'] ?? false) === true,
            urlRefused: $url === null,
            cdn: self::cdn($o['cdn'] ?? null),
            allowRuleHeaders: self::headerNames($o['allow_rule_headers'] ?? null),
        );
    }

    /**
     * What the settings page saves from a submitted form: each field checked, the stored
     * API key kept when the field comes back empty (the page never shows it) unless the
     * form's remove_api_key box is ticked, a key typed in the field winning over that box,
     * and the stored require_token kept when the form sends none (the box was greyed out).
     *
     * @param mixed $input  The form's fields, as WordPress hands them to the sanitizer.
     * @param mixed $stored What get_option() returns before the save.
     *
     * @return array{api_key: string, site_key: string, mode: 'monitor'|'block', ip: 'socket'|'forwarded'|'cloudflare', cdn: string, require_token: bool, allow_rule_headers: list<string>}
     */
    public static function sanitize(mixed $input, mixed $stored): array
    {
        $in = \is_array($input) ? $input : [];
        $old = \is_array($stored) ? $stored : [];
        $key = self::key($in['api_key'] ?? '');
        if ($key === '' && !\in_array($in['remove_api_key'] ?? null, ['1', true], true)) {
            $key = self::key($old['api_key'] ?? '');
        }

        return [
            'api_key' => $key,
            'site_key' => self::key($in['site_key'] ?? ''),
            'mode' => ($in['mode'] ?? null) === self::BLOCK ? self::BLOCK : self::MONITOR,
            'ip' => self::ip($in['ip'] ?? null),
            'cdn' => self::cdn($in['cdn'] ?? null),
            'require_token' => \array_key_exists('require_token', $in)
                ? \in_array($in['require_token'], ['1', true], true)
                : ($old['require_token'] ?? false) === true,
            'allow_rule_headers' => self::headerNames($in['allow_rule_headers'] ?? null),
        ];
    }

    /** Whether the server asks Bot Protection: only with an API key. */
    public function asks(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Whether the protected actions require the tag's token: only when it is asked for and
     * both keys are set. Without a site key no tag loads, so no visitor could carry one;
     * without an API key nothing is asked.
     */
    public function requiresToken(): bool
    {
        return $this->requireToken && $this->asks() && $this->siteKey !== '';
    }

    /** Where the tag is served from. */
    public function tagUrl(): string
    {
        return $this->url . '/v1/tag.js';
    }

    /**
     * A key trimmed, or '' when it is not one (a space, a control character, too long).
     *
     * @param mixed $v The value stored or submitted.
     */
    private static function key(mixed $v): string
    {
        $v = \is_string($v) ? trim($v) : '';

        return preg_match(self::KEY, $v) === 1 ? $v : '';
    }

    /**
     * Where the visitor's IP comes from; the connection for anything unknown.
     *
     * @param mixed $v The value stored or submitted.
     *
     * @return 'socket'|'forwarded'|'cloudflare'
     */
    private static function ip(mixed $v): string
    {
        return match ($v) {
            self::IP_FORWARDED => self::IP_FORWARDED,
            self::IP_CLOUDFLARE => self::IP_CLOUDFLARE,
            default => self::IP_SOCKET,
        };
    }

    /**
     * The headers the custom rules name, from the form's text (separated by commas or spaces)
     * or the stored list: each lower-cased, once, and only one an custom rule may name (an
     * HTTP token of at most 64 bytes, none of DecideRequest::RESERVED_HEADERS), at most 30.
     *
     * @param mixed $v The value stored or submitted.
     *
     * @return list<string>
     */
    private static function headerNames(mixed $v): array
    {
        $given = match (true) {
            \is_string($v) => preg_split('/[\s,]+/', $v),
            \is_array($v) => $v,
            default => [],
        };
        $names = [];
        foreach ((array) $given as $n) {
            $name = \is_string($n) ? strtolower(trim($n)) : '';
            if (preg_match(self::HEADER_NAME, $name) === 1 && !\in_array($name, DecideRequest::RESERVED_HEADERS, true) && !\in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return \array_slice($names, 0, self::MAX_ALLOW_RULE_HEADERS);
    }

    /**
     * The CDN named, one of CDNS; none (CDN_NONE) for anything else, so an unknown name
     * reads no header.
     *
     * @param mixed $v The value stored or submitted.
     */
    private static function cdn(mixed $v): string
    {
        return \is_string($v) && \in_array($v, self::CDNS, true) ? $v : self::CDN_NONE;
    }
}
