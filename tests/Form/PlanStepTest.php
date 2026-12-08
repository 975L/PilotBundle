<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Form;

use c975L\PilotBundle\Form\PlanStep;
use PHPUnit\Framework\TestCase;

class PlanStepTest extends TestCase
{
    // A step goes back to the template as it came, its empty parts dropped, and is named by its title
    public function testRoundTrip(): void
    {
        $step = ['title' => 'Build {item}', 'action' => 'build', 'params' => ['item' => '{item}']];

        $this->assertSame($step, PlanStep::fromArray($step)->toArray());
        $this->assertSame(['title' => 'Write'], PlanStep::fromArray(['title' => 'Write'])->toArray());
        $this->assertSame('Build {item}', (string) PlanStep::fromArray($step));
    }

    // The steps a step waits for are typed as their numbers: empty for the previous step, « - » for none, kept through the form
    public function testAfter(): void
    {
        $this->assertSame([2, 4], new PlanStep('Publish', after: '2, 4, 2')->toArray()['after']);
        $this->assertSame([], new PlanStep('Publish', after: ' - ')->toArray()['after']);
        $this->assertArrayNotHasKey('after', new PlanStep('Publish', after: '  ')->toArray());
        $this->assertSame('2, 4', PlanStep::fromArray(['title' => 'Publish', 'after' => [2, 4]])->after);
        $this->assertSame('-', PlanStep::fromArray(['title' => 'Publish', 'after' => []])->after);
        $this->assertSame('', PlanStep::fromArray(['title' => 'Publish'])->after);
    }

    // Parameters are written one « name=value » a line or joined, and read back from lines or « ; », a part without a name dropped
    public function testParams(): void
    {
        $this->assertSame("item=item-1\nsize=2", PlanStep::paramsText(['item' => 'item-1', 'size' => '2']));
        $this->assertSame('item=item-1; size=2', PlanStep::paramsText(['item' => 'item-1', 'size' => '2'], '; '));
        $this->assertSame(['item' => 'item-1', 'size' => '2'], PlanStep::paramsFrom("item = item-1\nsize=2; =3;bad"));
        $this->assertSame([], PlanStep::paramsFrom(''));
    }

    // A step's group is kept through the form, trimmed, an empty one dropped
    public function testGroup(): void
    {
        $this->assertSame('Book', new PlanStep('Write', group: ' Book ')->toArray()['group']);
        $this->assertArrayNotHasKey('group', new PlanStep('Write', group: ' ')->toArray());
        $this->assertSame('Book', PlanStep::fromArray(['title' => 'Write', 'group' => 'Book'])->group);
    }

    // A step's cost is kept with its credit and an amount above zero, dropped otherwise, and read back from the template
    public function testCost(): void
    {
        $this->assertSame(['credit' => 'item-1', 'amount' => 400], new PlanStep('Draw', credit: ' item-1 ', amount: 400)->toArray()['cost']);
        $this->assertArrayNotHasKey('cost', new PlanStep('Draw', credit: 'item-1')->toArray());
        $this->assertArrayNotHasKey('cost', new PlanStep('Draw', amount: 400)->toArray());
        $this->assertArrayNotHasKey('cost', new PlanStep('Draw', credit: 'item-1', amount: 0)->toArray());
        $step = PlanStep::fromArray(['title' => 'Draw', 'cost' => ['credit' => 'item-1', 'amount' => 400]]);
        $this->assertSame(['item-1', 400], [$step->credit, $step->amount]);
    }
}
