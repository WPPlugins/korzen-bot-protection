<?php

/**
 * What the plugin does with a protected action.
 *
 * @package Korzen\BotProtection\WordPress
 */

declare(strict_types=1);

namespace Korzen\BotProtection\WordPress;

use Korzen\BotProtection\Decision;

/**
 * What the plugin does with a protected action: let it go on, or refuse it.
 */
final class Verdict
{
    public const PASS = 'pass';
    public const BLOCK = 'block';

    /**
     * A verdict; made by pass() and block().
     *
     * @param 'pass'|'block' $kind     What the plugin does.
     * @param Decision|null  $decision Bot Protection's decision; null when there is none.
     */
    private function __construct(
        public readonly string $kind,
        public readonly ?Decision $decision = null,
    ) {}

    /**
     * The action goes on: allowed, monitored, or no decision (fail open).
     *
     * @param Decision|null $decision Bot Protection's decision; null when there is none.
     */
    public static function pass(?Decision $decision = null): self
    {
        return new self(self::PASS, $decision);
    }

    /**
     * The action is refused, without saying why.
     *
     * @param Decision $decision Bot Protection's decision.
     */
    public static function block(Decision $decision): self
    {
        return new self(self::BLOCK, $decision);
    }

    /**
     * Whether the action is refused.
     */
    public function refused(): bool
    {
        return $this->kind === self::BLOCK;
    }
}
