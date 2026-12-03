<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Enum;

use c975L\PilotBundle\Enum\CardStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CardStatusTest extends TestCase
{
    // A card is closed once done or abandoned, open otherwise, the closed values listed for a query
    #[DataProvider('statuses')]
    public function testClosed(CardStatus $status, bool $closed): void
    {
        $this->assertSame($closed, $status->isClosed());
        $this->assertSame($closed, \in_array($status->value, CardStatus::closedValues(), true));
    }

    /** @return iterable<string, array{CardStatus, bool}> */
    public static function statuses(): iterable
    {
        yield 'todo' => [CardStatus::Todo, false];
        yield 'ready' => [CardStatus::Ready, false];
        yield 'running' => [CardStatus::Running, false];
        yield 'failed' => [CardStatus::Failed, false];
        yield 'done' => [CardStatus::Done, true];
        yield 'abandoned' => [CardStatus::Abandoned, true];
    }
}
