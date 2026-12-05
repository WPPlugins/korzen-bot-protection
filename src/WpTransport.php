<?php

/**
 * The plugin's Transport: the calls go through WordPress's HTTP API.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

namespace Korzen\BotProtection\WordPress;

use Korzen\BotProtection\Answer;
use Korzen\BotProtection\Transport;

/**
 * Sends the client's calls with wp_remote_post(), so a site's proxy settings, its
 * certificates and the http_api filters apply to them as to any other plugin's. The
 * timeout is the time left to the deadline, no redirect is followed, and the body is read
 * up to the limit and one byte more. A name lookup the HTTP API does not bound can still
 * hold the visitor past the deadline; the client then takes the late answer for none, so
 * the visitor is let through all the same.
 */
final class WpTransport implements Transport
{
    /**
     * POSTs $body to $url through wp_remote_post() and returns its answer.
     *
     * @param string                $url      Bot Protection's route.
     * @param array<string, string> $headers  The call's headers, the API key's among them.
     * @param string                $body     The call's JSON.
     * @param float                 $deadline When the whole call must be over, as microtime(true).
     * @param int                   $limit    The most of the body the client reads.
     *
     * @throws \RuntimeException When no time is left, or WordPress answers an error.
     */
    public function post(
        string $url,
        #[\SensitiveParameter]
        array $headers,
        string $body,
        float $deadline,
        int $limit,
    ): Answer {
        $left = $deadline - microtime(true);
        if ($left <= 0) {
            throw new \RuntimeException('korzen: no time left for the call');
        }
        $answer = wp_remote_post($url, [
            'timeout' => $left,
            'redirection' => 0,
            'limit_response_size' => $limit + 1,
            'headers' => $headers,
            'body' => $body,
        ]);
        if (is_wp_error($answer)) {
            // The code alone: WordPress's message can repeat the request.
            throw new \RuntimeException('korzen: the HTTP API failed: ' . (string) $answer->get_error_code()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        return new Answer(
            (int) wp_remote_retrieve_response_code($answer),
            wp_remote_retrieve_body($answer),
            self::headers(wp_remote_retrieve_headers($answer)),
        );
    }

    /**
     * The answer's headers by lower-cased name, a repeated one joined with ", ".
     *
     * @param iterable $headers What wp_remote_retrieve_headers() answers.
     * @phpstan-param iterable<mixed, mixed> $headers
     *
     * @return array<string, string>
     */
    private static function headers(iterable $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            if (!\is_string($name)) {
                continue;
            }
            $values = \is_array($value) ? $value : [$value];
            $out[strtolower($name)] = implode(', ', array_filter($values, \is_string(...)));
        }

        return $out;
    }
}
