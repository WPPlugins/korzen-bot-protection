<?php

// This copy of the Korzen PHP SDK is part of Korzen Bot Protection for WordPress and,
// as part of it, is licensed under GPL-2.0-or-later: see LICENSE. The PHP SDK on its own
// stays under the Korzen Bot Protection SDK Licence.
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Korzen\BotProtection;

/**
 * The decision a middleware has seen so far, kept for the handler when a step after it
 * fails: the visitor goes through with the decision the API answered.
 *
 * @internal
 */
final class Seen
{
    public ?Decision $decision = null;
}
