<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests;

use PHPUnit\Framework\TestCase;

// A card read again while a run works keeps its folds as they were opened or closed by hand
class RunWatchFoldsTest extends TestCase
{
    // Every fold of a card names itself, a group by its place and name, as a name may come back further down, the ticked steps and feedback by their place, a step's folder by its step
    public function testFoldsOfTheCardCarryAKey(): void
    {
        $card = (string) file_get_contents(__DIR__ . '/../templates/pilot/card.html.twig');
        $step = (string) file_get_contents(__DIR__ . '/../templates/pilot/_step.html.twig');

        $this->assertStringContainsString('<details class="pilot-step-group pilot-mb-xs" data-pilot-fold-key="group:{{ loop.index }}:{{ run.group }}"', $card);
        $this->assertStringContainsString('<details data-pilot-fold-key="ticked:{{ loop.parent.loop.index }}:{{ loop.index }}">', $card);
        $this->assertStringContainsString('<details data-pilot-fold-key="feedback:{{ loop.index }}">', $card);
        $this->assertStringContainsString('data-pilot-fold-key="folder:{{ index }}"', $step);
        $this->assertDoesNotMatchRegularExpression('/<details(?![^>]*data-pilot-fold-key)(?=[^>]*pilot-step-(?:group|folder))/', $card . $step);
    }

    // The folds are read before the card is swapped in and set back on those of the same key after
    public function testRunWatchSetsTheFoldsBack(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../assets/js/pilot-run-watch.js');

        $this->assertMatchesRegularExpression('/card\(fetched, box\) \{\n(?:(?!\n    \}).)*const folds = new Map\(.*details\[data-pilot-fold-key\].*fold\.open\]\)\);\n\s*box\.replaceChildren\(\.\.\.page\.childNodes\);\n(?:(?!\n    \}).)*fold\.open = folds\.get\(fold\.dataset\.pilotFoldKey\)/s', $script);
    }
}
