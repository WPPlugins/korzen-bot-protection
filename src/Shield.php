<?php

/**
 * The plugin's steps, without WordPress.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

namespace Korzen\BotProtection\WordPress;

use Korzen\BotProtection\Bounds;
use Korzen\BotProtection\Client;
use Korzen\BotProtection\DecideRequest;
use Korzen\BotProtection\Decision;
use Korzen\BotProtection\Ip;
use Korzen\BotProtection\Transport;
use Korzen\BotProtection\Visit;

/**
 * The plugin's steps, without WordPress: ask Bot Protection about a protected action and
 * make a verdict of the answer under the plugin's mode (the tag's token required when the
 * settings say so). It reads the request from PHP's $_SERVER, as WordPress serves it, and
 * fails open: no key, no answer, or any error lets the visitor through.
 */
final class Shield
{
    /**
     * Asks Bot Protection; null without an API key, when nothing is asked.
     *
     * @var Client|null
     */
    private readonly ?Client $client;

    /**
     * The steps under the settings.
     *
     * @param Settings                                $settings The plugin's settings.
     * @param Client|null                             $client   Asks Bot Protection; one on the settings' key when null,
     *                                                          none without a key.
     * @param (\Closure(DecideRequest): ?Decision)|null $decide   Stands in for the client's decide(), in a test.
     */
    public function __construct(private readonly Settings $settings, ?Client $client = null, private readonly ?\Closure $decide = null)
    {
        $this->client = $client ?? self::client($settings);
    }

    /**
     * The client on the settings' key, its calls named as the plugin's (Plugin::SDK); none
     * without a key.
     *
     * @param Settings       $settings  The plugin's settings.
     * @param Transport|null $transport Sends the calls; WordPress's HTTP API when null.
     */
    public static function client(Settings $settings, ?Transport $transport = null): ?Client
    {
        return $settings->asks()
            ? new Client($settings->apiKey, $settings->url, transport: $transport ?? new WpTransport(), sdk: Plugin::SDK)
            : null;
    }

    /**
     * The verdict on the request in $server, a protected action named $action (/login,
     * /signup, /checkout).
     *
     * An app's call ($app: an XML-RPC login) never ran the tag: no token is required of it.
     *
     * @param array<array-key, mixed> $server PHP's $_SERVER.
     * @param string                  $action The protected action's name.
     * @param bool                    $app    Whether the call is an app's, not a browser's.
     */
    public function ask(array $server, string $action, bool $app = false): Verdict
    {
        if ($this->client === null) {
            return Verdict::pass();
        }
        // Nothing here is known to throw; one that does lets the visitor through, logged
        // by the error's class, rather than end a login or a sign-up in a fatal error.
        try {
            return $this->verdict($this->client, $server, $action, $app);
        } catch (\Throwable $e) {
            $this->client->fault('the ask', $e);

            return Verdict::pass();
        }
    }

    /**
     * Ask's verdict, with the client.
     *
     * @param Client                  $client Asks Bot Protection.
     * @param array<array-key, mixed> $server PHP's $_SERVER.
     * @param string                  $action The protected action's name.
     * @param bool                    $app    Whether the call is an app's, not a browser's.
     */
    private function verdict(Client $client, array $server, string $action, bool $app): Verdict
    {
        // decide() never throws: any failure is no decision. Behind the CDN the settings
        // name, its headers carry the visitor's JA4 (and on CloudFront the header order and
        // HTTP version), and the order the server received, the CDN's, is not sent.
        $visit = self::visit($server);
        // The token is required of a post alone: a page load spends none, as the PHP SDK's
        // middleware holds.
        $require = !$app && $this->settings->requiresToken() && !\in_array($visit->method, ['GET', 'HEAD', 'OPTIONS'], true);
        $d = ($this->decide ?? $client->decide(...))(DecideRequest::fromVisit($visit, $this->ip($visit), $this->scheme($visit), $this->settings->cdn, $this->ipFrom(), $this->settings->allowRuleHeaders)->withPath($action)->withProtectedAction($require));
        if ($d === null || $this->settings->mode !== Settings::BLOCK) {
            return Verdict::pass($d);
        }

        return $d->action === Decision::BLOCK ? Verdict::block($d) : Verdict::pass($d);
    }

    /**
     * The request in PHP's $_SERVER: its method, path and query, Host, every HTTP_ header
     * by its lower-cased name, the order they came in (reversed under PHP-FPM, as the PHP
     * SDK reads it), the connection's address and its scheme (HTTPS, as is_ssl() reads it).
     *
     * @param array<array-key, mixed> $server PHP's $_SERVER.
     */
    public static function visit(array $server): Visit
    {
        $headers = [];
        foreach ($server as $name => $value) {
            if (\is_string($name) && str_starts_with($name, 'HTTP_') && \is_string($value)) {
                $headers[strtolower(strtr(substr($name, 5), '_', '-'))] = [$value];
            }
        }
        $s = static fn (string $k): string => \is_string($server[$k] ?? null) ? $server[$k] : '';

        return new Visit(strtoupper($s('REQUEST_METHOD')), $s('REQUEST_URI'), $s('HTTP_HOST'), $headers, $s('REMOTE_ADDR'), Visit::order($server), Visit::connScheme($server));
    }

    /**
     * The visitor's IP, read as the settings say; null when there is none.
     *
     * @param Visit $visit The request.
     */
    public function ip(Visit $visit): ?string
    {
        $v = match ($this->settings->ip) {
            Settings::IP_FORWARDED => self::last($visit->header('x-forwarded-for')),
            Settings::IP_CLOUDFLARE => trim($visit->header('cf-connecting-ip')),
            default => $visit->remoteAddr,
        };

        return $v === '' ? null : $v;
    }

    /**
     * Where the settings read the IP, as the API names it.
     */
    public function ipFrom(): string
    {
        return match ($this->settings->ip) {
            Settings::IP_FORWARDED => 'last_forwarded',
            Settings::IP_CLOUDFLARE => 'cloudflare',
            default => 'peer',
        };
    }

    /**
     * The scheme the request came on, read where the settings read the IP: the proxy's
     * last X-Forwarded-Proto entry, Cloudflare's CF-Visitor, or the connection's; null when
     * it names neither http nor https, which the API takes alone.
     *
     * @param Visit $visit The request.
     */
    public function scheme(Visit $visit): ?string
    {
        return match ($this->settings->ip) {
            Settings::IP_FORWARDED => Bounds::scheme(self::last($visit->header('x-forwarded-proto'))),
            Settings::IP_CLOUDFLARE => Ip::cloudflareScheme($visit->header('cf-visitor')),
            default => Bounds::scheme($visit->scheme),
        };
    }

    /**
     * The last entry of a header a chain of proxies appends to: the one the site's own proxy wrote.
     *
     * @param string $v The header's value.
     */
    private static function last(string $v): string
    {
        $at = strrpos($v, ',');

        return trim($at === false ? $v : substr($v, $at + 1));
    }
}
