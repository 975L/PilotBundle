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

// Life of a card: waiting for its plan to open it, to do, running on a machine, waiting for a person a step's run asked for, done, failed or abandoned without being deleted
enum CardStatus: string
{
    case Todo = 'todo';
    case Ready = 'ready';
    case Running = 'running';
    case Done = 'done';
    case Waiting = 'waiting';
    case Failed = 'failed';
    case Abandoned = 'abandoned';

    // The states closing a card, out of the open cards and folded under them
    public const array CLOSED = [self::Done, self::Abandoned];

    // Whether the card is closed, done or abandoned
    public function isClosed(): bool
    {
        return \in_array($this, self::CLOSED, true);
    }

    // The values of the closed states, for a query
    /** @return list<string> */
    public static function closedValues(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::CLOSED);
    }

    // Word shown on the card, translatable
    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::Todo => t('label.status_todo', [], 'pilot'),
            self::Ready => t('label.status_ready', [], 'pilot'),
            self::Running => t('label.status_running', [], 'pilot'),
            self::Done => t('label.status_done', [], 'pilot'),
            self::Waiting => t('label.status_waiting', [], 'pilot'),
            self::Failed => t('label.status_failed', [], 'pilot'),
            self::Abandoned => t('label.status_abandoned', [], 'pilot'),
        };
    }
}
