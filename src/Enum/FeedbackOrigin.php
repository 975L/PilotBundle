<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

// Where a feedback the application left on a card comes from, shown on its line; one written by a member has none
enum FeedbackOrigin: string
{
    case Health = 'health';
    case Visitor = 'visitor';

    // Whether its words come from outside, and so reach no machine nor agent before a member accepted them
    public function needsAcceptance(): bool
    {
        return self::Visitor === $this;
    }

    // The name shown on the line
    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::Health => t('label.feedback_origin_health', [], 'pilot'),
            self::Visitor => t('label.feedback_origin_visitor', [], 'pilot'),
        };
    }
}
