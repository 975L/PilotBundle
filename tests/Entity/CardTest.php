<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Entity;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Machine;
use c975L\PilotBundle\Entity\Plan;
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\CardStatus;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Exception\FlowException;
use c975L\PilotBundle\Tests\Fixtures\Lines;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class CardTest extends TestCase
{
    private Project $project;

    protected function setUp(): void
    {
        $this->project = new Project('catalog', 'Catalog');
    }

    // A card without a date sits in the backlog until it is done
    public function testBacklogIsTheUndatedOpenCards(): void
    {
        $card = new Card($this->project, 'Item 1');
        $this->assertTrue($card->isInBacklog());

        $card->setDue(new \DateTimeImmutable('2026-12-01'));
        $this->assertFalse($card->isInBacklog());

        $card->setDue(null)->markDone(new \DateTimeImmutable('2026-11-17'));
        $this->assertFalse($card->isInBacklog());
        $this->assertSame(CardStatus::Done, $card->getStatus());

        $card->markDone(null);
        $this->assertSame(CardStatus::Ready, $card->getStatus());
        $this->assertNull($card->getDoneAt());
    }

    // An abandoned card is closed without being done: out of the backlog, on the day it was, a plan holding it done with it, put back to do as a done one is or by a box to tick
    public function testAbandonedIsClosed(): void
    {
        $day = new \DateTimeImmutable('2026-12-03');
        $plan = new Plan(new PlanTemplate('Test', []), $this->project, 'item-1');
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 'done' => true]])->placeIn($plan, 0)->markAbandoned($day);

        $this->assertSame(CardStatus::Abandoned, $card->getStatus());
        $this->assertTrue($card->isClosed());
        $this->assertTrue($card->isAbandoned());
        $this->assertFalse($card->isDone());
        $this->assertFalse($card->isInBacklog());
        $this->assertFalse($card->isKeptOpen());
        $this->assertSame($day, $card->getDoneAt());
        $this->assertTrue($plan->isDone());

        $this->assertSame(CardStatus::Ready, $card->markDone(null)->getStatus());
        $this->assertNull($card->getDoneAt());
        $this->assertSame(CardStatus::Ready, $card->markAbandoned($day)->addFeedback('feedback-1')->getStatus());
    }

    // The dialog's tint follows the state: open, every step ticked, done, abandoned
    public function testTint(): void
    {
        $day = new \DateTimeImmutable('2026-12-04');
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1']]);

        $this->assertSame('open', $card->getTint());
        $this->assertSame('kept', $card->setChecklist([['t' => 'step-1', 'done' => true]])->getTint());
        $this->assertSame('done', $card->markDone($day)->getTint());
        $this->assertSame('abandoned', $card->markAbandoned($day)->getTint());
    }

    // A plan holds its card, done once its card is; a place given by hand kept
    public function testPlanCard(): void
    {
        $plan = new Plan(new PlanTemplate('Test', []), $this->project, 'item-1');
        $card = new Card($this->project, 'Item 1')->placeIn($plan, 0);

        $this->assertSame([$card], $plan->getCards()->toArray());
        $this->assertFalse($plan->isDone());
        $card->markDone(new \DateTimeImmutable('2026-11-25'));
        $this->assertTrue($plan->isDone());
        $this->assertSame(2, $card->setRank(2)->getRank());
    }

    // A step's files are out of date once an earlier step's run wrote files after them, a run without files or not done changing nothing
    public function testStaleSteps(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([['t' => 'step-1'], ['t' => 'step-2'], ['t' => 'step-3'], ['t' => 'step-4']]);
        new Run($card, 'action-1', [], 1)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-20 10:00'))->setFiles(['/x/item-2.pdf']);
        new Run($card, 'action-1', [], 2)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-20 11:00'))->setFiles(['/x/item-3.jpg']);
        new Run($card, 'action-1', [], 3)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-20 12:00'))->setFiles(['/x/item-4.jpg']);
        $this->assertSame([], $card->staleSteps());

        new Run($card, 'action-1', [], 0)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-21 09:00'));
        new Run($card, 'action-1', [], 1)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-21 10:00'))->setFiles(['/x/item-2.pdf']);
        $this->assertSame([2, 3], $card->staleSteps());
    }

    // A step naming the steps it needs is only out of date by them, a newer run of another earlier step leaving it as it is
    public function testStaleStepsFollowWhatAStepNeeds(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([['t' => 'step-1'], ['t' => 'step-2'], ['t' => 'step-3', 'after' => ['text:step-1']]]);
        new Run($card, 'action-1', [], 0)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-20 09:00'))->setFiles(['/x/item-1.mp3']);
        new Run($card, 'action-1', [], 2)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-20 10:00'))->setFiles(['/x/item-3.mp4']);
        new Run($card, 'action-1', [], 1)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-21 10:00'))->setFiles(['/x/item-2.pdf']);
        $this->assertSame([], $card->staleSteps());

        new Run($card, 'action-1', [], 0)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-22 09:00'))->setFiles(['/x/item-1.mp3']);
        $this->assertSame([1, 2], $card->staleSteps());
    }

    // A run held by a machine is released when its lease is lost, then finished with its outputs
    public function testRunLifecycle(): void
    {
        $card = new Card($this->project, 'Item 1');
        $machine = new Machine('machine-1', str_repeat('a', 64));
        $run = new Run($card, 'action-1');
        $now = new \DateTimeImmutable('2026-11-17 10:00:00');

        $run->claim($machine, $now)->report(40, 'step 4', $now);
        $this->assertSame(RunStatus::Claimed, $run->getStatus());
        $this->assertSame('2026-11-17 10:01:00', $run->getLeaseUntil()?->format('Y-m-d H:i:s'));
        $this->assertSame($run, $card->lastRun());

        $run->release();
        $this->assertSame(RunStatus::Queued, $run->getStatus());
        $this->assertNull($run->getMachine());

        $run->finish(RunStatus::Done, 'ok', ['/tmp/item-1.txt'], $now);
        $this->assertSame(100, $run->getProgress());
        $this->assertTrue($run->getStatus()->isFinished());
    }

    // Steps are added by hand to a card of its own, never to one following a template
    public function testTakesStepsByHand(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1');
        $this->assertTrue($card->takesStepsByHand());
        $card->addStep('step-1')->addStep('step-2', 'Book');
        $this->assertSame(['step-1', 'step-2'], array_column($card->getChecklist(), 't'));
        $this->assertSame('Book', $card->getChecklist()[1]['g']);

        $card->follow(new PlanTemplate('catalog', []));
        $this->assertFalse($card->takesStepsByHand());

        // A card following a checklist template takes no step by hand, whatever the way, only comments
        $this->assertSame($card, $card->addStep(' '));
        $card->addFeedback('feedback-1');
        $this->assertCount(1, $card->getFeedback());
        $this->expectException(FlowException::class);
        $card->addStep('step-1');
    }

    // A step ticked keeps its moment to the minute and who ticked it, unticked loses it, and an index out of the list changes nothing
    public function testToggleStep(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'first'], ['t' => 'second']]);
        $day = new \DateTimeImmutable('2026-11-17 14:35:20');

        $card->toggleStep(1, $day, 'IT')->toggleStep(5, $day);
        $this->assertSame([['t' => 'first'], ['t' => 'second', 'done' => true, 'doneAt' => '2026-11-17 14:35', 'doneBy' => 'IT']], Lines::bare($card->getChecklist()));

        $card->toggleStep(1, $day);
        $this->assertSame([['t' => 'first'], ['t' => 'second']], Lines::bare($card->getChecklist()));
    }

    // Who an answer is awaited from is trimmed, and an empty value ends the wait
    public function testWaitingOn(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setWaitingOn('  Catalog  ');
        $this->assertSame('Catalog', $card->getWaitingOn());
        $this->assertNull($card->setWaitingOn(' ')->getWaitingOn());
    }

    // The copy keeps what the card says and its steps unticked, not what it has lived (done, waiting)
    public function testDuplicate(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')
            ->setNote('note-1')
            ->setDue(new \DateTimeImmutable('2026-11-20'))
            ->setWaitingOn('someone')
            ->setChecklist([['t' => 'step-1', 'done' => true, 'doneAt' => '2026-11-01', 'doneBy' => 'AB', 'cost' => ['credit' => 'item-1', 'amount' => 2]], ['t' => 'feedback-1', 'feedback' => true, 'r' => 'reason-1']])
            ->markDone(new \DateTimeImmutable('2026-11-18'));

        $copy = $card->duplicate(' (copy)');

        $this->assertSame('item-1 (copy)', $copy->getTitle());
        $this->assertSame($card->getProject(), $copy->getProject());
        $this->assertSame('note-1', $copy->getNote());
        $this->assertSame('2026-11-20', $copy->getDue()?->format('Y-m-d'));
        $this->assertSame([['t' => 'step-1', 'cost' => ['credit' => 'item-1', 'amount' => 2]], ['t' => 'feedback-1', 'feedback' => true]], Lines::bare($copy->getChecklist()));
        $this->assertNull($copy->getWaitingOn());
        $this->assertNull($copy->getDoneAt());
        $this->assertNotSame('done', $copy->getStatus()->value);
    }

    // A card relaunched has its steps unticked, its comments kept, its last runs off its steps, and is back to do even after a failure
    public function testRelaunch(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([
            ['t' => 'step-1', 'done' => true, 'doneAt' => '2026-12-01 10:00', 'doneBy' => 'AB', 'action' => 'build'],
            ['t' => 'step-2'],
            ['t' => 'feedback-1', 'feedback' => true, 'done' => true],
        ]);
        $run = new Run($card, 'build', [], 0);
        $card->setStatus(CardStatus::Failed);
        $this->assertTrue($card->isRelaunchable());

        $card->relaunch(new \DateTimeImmutable('2026-12-28 10:00'));

        $this->assertSame([['t' => 'step-1', 'action' => 'build'], ['t' => 'step-2'], ['t' => 'feedback-1', 'feedback' => true, 'done' => true]], Lines::bare($card->getChecklist()));
        $this->assertSame(CardStatus::Ready, $card->getStatus());
        $this->assertNull($card->getDue());
        $this->assertSame(Run::LEFT_STEP, $run->getStep());
        $this->assertSame([], $card->stepRuns());
        $this->assertFalse($card->isRelaunchable());
    }

    // The day moves by a month at least, further to reach the current one, to the last day of a shorter month, a step's day with it
    #[TestWith(['2026-12-01', '2026-12-28', '2027-01-01', '2027-01-10'])]
    #[TestWith(['2026-09-01', '2026-12-28', '2026-12-01', '2026-12-10'])]
    #[TestWith(['2027-01-31', '2027-01-31', '2027-02-28', '2027-02-10'])]
    #[TestWith(['2027-02-01', '2026-12-28', '2027-03-01', '2027-03-10'])]
    public function testRelaunchMovesTheDays(string $due, string $now, string $next, string $step): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')
            ->setDue(new \DateTimeImmutable($due))
            ->setChecklist([['t' => 'step-1', 'done' => true, 'due' => substr($due, 0, 8) . '10']])
            ->markDone(new \DateTimeImmutable($now));

        $card->relaunch(new \DateTimeImmutable($now));

        $this->assertSame($next, $card->getDue()?->format('Y-m-d'));
        $this->assertSame($step, $card->getStepDue()?->format('Y-m-d'));
        $this->assertNull($card->getDoneAt());
    }

    // A card without a day has the days of its steps moved alone
    public function testRelaunchMovesTheStepDaysAlone(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'step-1', 'done' => true, 'due' => '2026-12-05'], ['t' => 'step-2', 'due' => '2026-12-20']]);

        $card->relaunch(new \DateTimeImmutable('2026-12-28'));

        $this->assertNull($card->getDue());
        $this->assertSame(['2027-01-05', '2027-01-20'], array_column($card->getSteps(), 'due'));
    }

    // The open feedback goes to a machine in whole lines within one pass, the lines that do not fit waiting for the next one
    public function testFeedbackHandedInWholeLines(): void
    {
        $long = str_repeat('x', 490);
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([
            ['t' => 'done-1', 'feedback' => true, 'done' => true],
            ...array_map(static fn (int $number): array => ['t' => $long . $number, 'feedback' => true], range(1, 5)),
        ]);

        $lines = $card->feedbackToHand();

        $this->assertCount(4, $lines);
        $this->assertSame('1. ' . $long . '1', $lines[0]);
        $this->assertLessThanOrEqual(Card::FEEDBACK_PASS_LENGTH, mb_strlen(implode("\n", $lines)));
        $this->assertSame(1, $card->getFeedbackHeldOver());
    }

    // Steps added at the end, renamed keeping what they carry, removed by an empty text; nothing for an empty text or a missing step
    public function testStepsEditedInPlace(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'step-1', 'action' => 'build', 'done' => true]]);

        $card->addStep(' step-2 ')->addStep(' ')->renameStep(0, 'step-1b', new \DateTimeImmutable())->renameStep(5, 'nothing', new \DateTimeImmutable());
        $this->assertSame([['t' => 'step-1b', 'action' => 'build', 'done' => true], ['t' => 'step-2']], Lines::bare($card->getChecklist()));

        $this->assertSame([['t' => 'step-2']], Lines::bare($card->renameStep(0, '', new \DateTimeImmutable())->getChecklist()));
    }

    // Steps reordered by their indices, the runs following their step; a partial order is ignored
    public function testReorderSteps(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'a', 'action' => 'build'], ['t' => 'b'], ['t' => 'c', 'action' => 'copy']]);
        $run = new Run($card, 'copy', [], 2);

        $card->reorderSteps([2, 0, 1]);
        $this->assertSame(['c', 'a', 'b'], array_column($card->getChecklist(), 't'));
        $this->assertSame(0, $run->getStep());
        $this->assertSame($run, $card->stepRun(0));

        $card->reorderSteps([1, 0]);
        $this->assertSame(['c', 'a', 'b'], array_column($card->getChecklist(), 't'));
    }

    // Feedback reordered after the steps, its runs following it, on a card following a checklist template too; one left out kept after, a step among them ignored
    public function testReorderFeedback(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'step-1'], ['t' => 'a', 'feedback' => true], ['t' => 'b', 'feedback' => true, 'done' => true], ['t' => 'c', 'feedback' => true]]);
        $run = new Run($card, 'copy', [], 3);

        $card->reorderFeedback([3, 1, 2]);
        $this->assertSame(['step-1', 'c', 'a', 'b'], array_column($card->getChecklist(), 't'));
        $this->assertSame(1, $run->getStep());

        $card->follow(new PlanTemplate('catalog', [['title' => 'step-1']]))->reorderFeedback([2]);
        $this->assertSame(['step-1', 'a', 'c', 'b'], array_column($card->getChecklist(), 't'));

        $this->assertSame(['step-1', 'a', 'c', 'b'], array_column($card->reorderFeedback([0, 3, 2, 1])->getChecklist(), 't'));
    }

    // Steps reordered with a group given beside each take it, an empty one leaving them out of any; groups not given for all, or a partial order, change no group
    public function testReorderStepsWithTheirGroups(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'a'], ['t' => 'b', 'g' => 'Book'], ['t' => 'c'], ['t' => 'feedback-1', 'feedback' => true]]);

        $card->reorderSteps([0, 2, 1], ['', 'Book', ' Book ']);
        $this->assertSame([['t' => 'a'], ['t' => 'c', 'g' => 'Book'], ['t' => 'b', 'g' => 'Book'], ['t' => 'feedback-1', 'feedback' => true]], Lines::bare($card->getChecklist()));

        $card->reorderSteps([1, 0, 2], ['']);
        $this->assertSame(['c', 'a', 'b'], array_column(array_values($card->getSteps()), 't'));
        $this->assertSame('Book', $card->getChecklist()[0]['g']);

        $card->reorderSteps([1, 0], ['Shop', 'Shop']);
        $this->assertSame([['t' => 'c', 'g' => 'Book'], ['t' => 'a'], ['t' => 'b', 'g' => 'Book']], Lines::bare(array_values($card->getSteps())));
    }

    // A step's machine action is set, changed with its parameters dropped, or removed by an empty value
    public function testSetStepAction(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'step-1', 'action' => 'build', 'params' => ['item' => 'item-1']], ['t' => 'step-2']]);

        $card->setStepAction(0, 'build')->setStepAction(1, ' copy ')->setStepAction(9, 'copy');
        $this->assertSame([['t' => 'step-1', 'action' => 'build', 'params' => ['item' => 'item-1']], ['t' => 'step-2', 'action' => 'copy']], Lines::bare($card->getChecklist()));

        $card->setStepAction(0, 'publish')->setStepAction(1, '');
        $this->assertSame([['t' => 'step-1', 'action' => 'publish'], ['t' => 'step-2']], Lines::bare($card->getChecklist()));
    }

    // On a card following a checklist template, a step it laid keeps the template's action, text and parameters, by its action or by its title, a {variable} standing for any words; its own steps and its feedback stay free
    public function testTemplateStepKeepsItsAction(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'step-1', 'action' => 'build'], ['t' => 'Check item-1'], ['t' => 'step-9'], ['t' => 'feedback-1', 'feedback' => true]]);
        $this->assertFalse($card->isTemplateStep(0));

        $card->follow(new PlanTemplate('catalog', [['title' => 'Build', 'action' => 'build'], ['title' => 'Check {item}']]));
        $this->assertSame([true, true, false, false], array_map($card->isTemplateStep(...), [0, 1, 2, 3]));

        $card->setStepAction(0, 'publish')->setStepAction(1, 'publish')->setStepAction(2, 'copy');
        $this->assertSame(['build', null, 'copy'], array_map(static fn (array $step): ?string => $step['action'] ?? null, \array_slice($card->getChecklist(), 0, 3)));

        // Its text, its parameters and its removal stay the template's too
        $now = new \DateTimeImmutable('2026-11-26');
        $card->renameStep(0, 'step-2', $now)->renameStep(1, '', $now)->setStepParams(0, ['item' => 'item-1'])->renameStep(2, 'step-3', $now);
        $this->assertSame(['step-1', 'Check item-1', 'step-3'], array_column(\array_slice($card->getChecklist(), 0, 3), 't'));
        $this->assertArrayNotHasKey('params', $card->getChecklist()[0]);
    }

    // A step's key fits a template's key as it is, or with each {variable} standing for any words, an action never fitting a text
    public function testKeyFits(): void
    {
        $this->assertTrue(Card::keyFits('action:build', 'action:build'));
        $this->assertTrue(Card::keyFits('text:Check {item}', 'text:Check item-1'));
        $this->assertFalse(Card::keyFits('text:Check {item}', 'text:Check '));
        $this->assertFalse(Card::keyFits('text:Check {item}', 'action:Check item-1'));
        $this->assertFalse(Card::keyFits('text:step-1', 'text:step-12'));
    }

    // A step's parameters are replaced as a whole, emptied by none, each value cut to what a runner takes, and kept only on a step naming an action
    public function testSetStepParams(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'step-1', 'action' => 'build', 'params' => ['item' => 'item-1']], ['t' => 'step-2']]);

        $card->setStepParams(0, ['item' => 'item-2'])->setStepParams(1, ['item' => 'item-1'])->setStepParams(9, ['item' => 'item-1']);
        $this->assertSame([['t' => 'step-1', 'action' => 'build', 'params' => ['item' => 'item-2']], ['t' => 'step-2']], Lines::bare($card->getChecklist()));

        $card->setStepParams(0, []);
        $this->assertSame(['t' => 'step-1', 'action' => 'build'], Lines::bare($card->getChecklist()[0]));

        $card->setStepParams(0, ['item' => str_repeat('é', Card::FEEDBACK_PASS_LENGTH + 10)]);
        $this->assertSame(Card::FEEDBACK_PASS_LENGTH, mb_strlen($card->getChecklist()[0]['params']['item']));
    }

    // A step given other values keeps the steps waiting for it, their "after" following its key
    public function testSetStepParamsKeepsNeeds(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([
            ['t' => 'step-1', 'action' => 'copy', 'params' => ['item' => 'item-1']],
            ['t' => 'step-2', 'action' => 'copy', 'params' => ['item' => 'item-2']],
            ['t' => 'step-3', 'after' => ['action:copy?item=item-2']],
        ]);

        $card->setStepParams(1, ['item' => 'item-3']);
        $this->assertSame(['action:copy?item=item-3'], $card->getChecklist()[2]['after']);
        $this->assertSame([1], $card->stepNeeds(2));
    }

    // A title is cut to the length of its column
    public function testTitleCut(): void
    {
        $this->assertSame(500, mb_strlen(new Card(new Project('catalog', 'Catalog'), 'item-1')->setTitle(str_repeat('é', 600))->getTitle()));
    }

    // A title pasted on several lines kept on one
    public function testTitleOnOneLine(): void
    {
        $this->assertSame('item-1 item-2', new Card(new Project('catalog', 'Catalog'), 'item-1')->setTitle("item-1 \r\n  item-2")->getTitle());
    }

    // A step removed by an empty text moves the runs of the steps after it, its own run leaving with it, withdrawn and the card to do again
    public function testRemovedStepMovesTheRuns(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'a', 'action' => 'build'], ['t' => 'b'], ['t' => 'c', 'action' => 'copy']])->setStatus(CardStatus::Running);
        $removed = new Run($card, 'build', [], 0);
        $after = new Run($card, 'copy', [], 2)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-18 09:00'));

        $card->renameStep(0, '', new \DateTimeImmutable('2026-11-18 10:00'));
        $this->assertSame(['b', 'c'], array_column($card->getChecklist(), 't'));
        $this->assertSame([RunStatus::Cancelled, Run::LEFT_STEP], [$removed->getStatus(), $removed->getStep()]);
        $this->assertSame(1, $after->getStep());
        $this->assertSame([1 => $after], $card->stepRuns());
        $this->assertSame(CardStatus::Ready, $card->getStatus());
    }

    // Steps laid again keep the card running while a run stays under way on a step kept
    public function testRestepKeepsTheCardRunning(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'a', 'action' => 'build'], ['t' => 'b', 'action' => 'copy']])->setStatus(CardStatus::Running);
        $kept = new Run($card, 'copy', [], 1);
        $gone = new Run($card, 'build', [], 0);

        $card->restep([['t' => 'b', 'action' => 'copy'], ['t' => 'new']], [1, null], new \DateTimeImmutable('2026-11-18 10:00'));
        $this->assertSame([0, RunStatus::Queued], [$kept->getStep(), $kept->getStatus()]);
        $this->assertSame(RunStatus::Cancelled, $gone->getStatus());
        $this->assertSame(CardStatus::Running, $card->getStatus());
    }

    // The latest run of each step in one pass, a run without a step counting for none
    public function testStepRuns(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'a', 'action' => 'build'], ['t' => 'b', 'action' => 'copy'], ['t' => 'c']]);
        new Run($card, 'build', [], 0);
        $latest = new Run($card, 'build', [], 0);
        new Run($card, 'copy');

        $this->assertSame([0 => $latest], $card->stepRuns());
        $this->assertNull($card->stepRun(1));
        $this->assertNull($card->stepRun(2));
    }

    // On a card following a template, a step waits for the step before unless its "after" names others, by action or by text; the first one waits for nothing
    public function testStepNeeds(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([
            ['t' => 'first', 'action' => 'hello'],
            ['t' => 'second'],
            ['t' => 'third', 'after' => ['action:hello', 'text:missing']],
            ['t' => 'fourth', 'after' => []],
        ]);

        $this->assertSame([], $card->stepNeeds(0));
        $this->assertSame([0], $card->stepNeeds(1));
        $this->assertSame([0], $card->stepNeeds(2));
        $this->assertSame([], $card->stepNeeds(3));
        $this->assertSame([], $card->stepNeeds(9));
    }

    // A step given values is known by its action and them, an "after" written before them naming the first step of its action
    public function testStepNeedsByValues(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([
            ['t' => 'first', 'action' => 'copy', 'params' => ['item' => 'item-1']],
            ['t' => 'second', 'action' => 'copy', 'params' => ['item' => 'item-2']],
            ['t' => 'third', 'after' => ['action:copy?item=item-2']],
            ['t' => 'fourth', 'after' => ['action:copy']],
        ]);

        $this->assertSame('action:copy?item=item-2', Card::stepKey($card->getChecklist()[1]));
        $this->assertSame([1], $card->stepNeeds(2));
        $this->assertSame([0], $card->stepNeeds(3));
    }

    // On a card taking its steps by hand, each step stands on its own, waiting only for those its "after" names
    public function testStepNeedsOnACardOfItsOwn(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([
            ['t' => 'first'],
            ['t' => 'second', 'action' => 'copy'],
            ['t' => 'third', 'after' => ['text:first']],
        ]);

        $this->assertSame([], $card->stepNeeds(1));
        $this->assertFalse($card->isStepWaiting(1));
        $this->assertSame([0], $card->stepNeeds(2));
    }

    // A step waits while one of the steps it needs is still to tick, and no longer once they are
    public function testStepWaitingUntilItsStepsAreTicked(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([['t' => 'first'], ['t' => 'second', 'action' => 'copy']]);

        $this->assertTrue($card->isStepWaiting(1));
        $this->assertSame(['first'], $card->stepAwaits(1));

        $card->toggleStep(0, new \DateTimeImmutable('2026-11-18'));
        $this->assertFalse($card->isStepWaiting(1));
        $this->assertSame([], $card->stepAwaits(1));
    }

    // The steps a step still waits for, those they wait for in turn included, a ticked one stopping the chain and a loop ending
    public function testStepAwaitsAll(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([
            ['t' => 'first', 'done' => true],
            ['t' => 'second', 'after' => ['text:first']],
            ['t' => 'third', 'after' => ['text:second', 'text:fifth']],
            ['t' => 'fourth', 'after' => ['text:third']],
            ['t' => 'fifth', 'after' => ['text:fourth']],
        ]);

        $this->assertSame([1, 2, 3], $card->stepAwaitsAll(4));
        $this->assertSame([], $card->stepAwaitsAll(1));
    }

    // A cost counts only on a step still to do, with both its credit and its amount
    public function testStepCost(): void
    {
        $this->assertSame(['credit' => 'item-1', 'amount' => 5], Card::stepCost(['t' => 'a', 'cost' => ['credit' => 'item-1', 'amount' => 5]]));
        $this->assertNull(Card::stepCost(['t' => 'a', 'done' => true, 'cost' => ['credit' => 'item-1', 'amount' => 5]]));
        $this->assertNull(Card::stepCost(['t' => 'a', 'cost' => ['credit' => 'item-1']]));
        $this->assertNull(Card::stepCost(['t' => 'a']));
    }

    // A step renamed stays the one the others wait for
    public function testRenamedStepStaysAwaited(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist([['t' => 'check'], ['t' => 'publish', 'action' => 'copy', 'after' => ['text:check']]]);
        $card->renameStep(0, 'check again', new \DateTimeImmutable('2026-11-18'));

        $this->assertSame(['text:check again'], $card->getChecklist()[1]['after'] ?? null);
        $this->assertSame([0], $card->stepNeeds(1));
    }

    // The template of a card is its plan's, otherwise the checklist one it follows; its copy follows it too
    public function testTemplate(): void
    {
        $checklist = new PlanTemplate('catalog-checklist', []);
        $perStep = new PlanTemplate('catalog-steps', []);
        $card = new Card($this->project, 'item-1');

        $this->assertNull($card->getTemplate());
        $this->assertSame($checklist, $card->follow($checklist)->getTemplate());
        $this->assertSame($checklist, $card->duplicate(' (copy)')->getTemplate());
        $card->placeIn(new Plan($perStep, $this->project, 'item-1'), 1);
        $this->assertSame($perStep, $card->getTemplate());
    }

    // A card is done once marked so
    public function testDone(): void
    {
        $card = new Card($this->project, 'item-1');
        $this->assertFalse($card->isDone());
        $this->assertTrue($card->markDone(new \DateTimeImmutable('2026-11-19'))->isDone());
    }

    // A feedback goes after the steps, an empty one adding nothing; a step added goes before it, the runs following their step
    public function testFeedback(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1']]);
        $card->addFeedback(' feedback-1 ')->addFeedback('feedback-2')->addFeedback('  ');
        $run = new Run($card, 'build', [], 1);
        $card->addStep('step-2');

        $this->assertSame(['step-1', 'step-2', 'feedback-1', 'feedback-2'], array_column($card->getChecklist(), 't'));
        $this->assertSame([0, 1], array_keys($card->getSteps()));
        $this->assertSame([2 => ['t' => 'feedback-1', 'feedback' => true], 3 => ['t' => 'feedback-2', 'feedback' => true]], Lines::bare($card->getFeedback()));
        $this->assertSame(2, $run->getStep());
        $this->assertTrue($card->isFeedback(2));
    }

    // A feedback waits for nothing, a step after one waits for the step before it on a card following a template; a reorder of the steps keeps the feedback after them
    public function testFeedbackOutOfTheChain(): void
    {
        $card = new Card($this->project, 'item-1')->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([['t' => 'step-1'], ['t' => 'feedback-1', 'feedback' => true], ['t' => 'step-2']]);

        $this->assertSame([], $card->stepNeeds(1));
        $this->assertSame([0], $card->stepNeeds(2));
        $this->assertSame(['step-2', 'step-1', 'feedback-1'], array_column($card->reorderSteps([2, 0])->getChecklist(), 't'));
    }

    // A done card opens again once a box is to tick: a step unticked, a step or a feedback added, a rewrite bringing one; ticking leaves it done
    public function testReopenedByABoxToTick(): void
    {
        $day = new \DateTimeImmutable('2026-11-19');
        $done = fn (): Card => new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 'done' => true]])->markDone($day);

        $this->assertSame(CardStatus::Ready, $done()->toggleStep(0, $day)->getStatus());
        $this->assertNull($done()->toggleStep(0, $day)->getDoneAt());
        $this->assertSame(CardStatus::Ready, $done()->addStep('step-2')->getStatus());
        $this->assertSame(CardStatus::Ready, $done()->addFeedback('feedback-1')->getStatus());
        $this->assertSame(CardStatus::Ready, $done()->restep([['t' => 'step-1', 'done' => true], ['t' => 'step-2']], [0, null], $day)->getStatus());
        $this->assertSame(CardStatus::Done, $done()->restep([['t' => 'step-1', 'done' => true]], [0], $day)->getStatus());
        $this->assertSame(CardStatus::Done, $done()->addStep(' ')->getStatus());
        $ticked = new Card($this->project, 'item-2')->setChecklist([['t' => 'step-1'], ['t' => 'step-2', 'done' => true]])->markDone($day);
        $this->assertSame(CardStatus::Done, $ticked->toggleStep(0, $day)->getStatus());
    }

    // The steps gathered in runs of one group as they follow each other, those out of any group together at the end, the feedback left out, each step keeping its index
    public function testStepGroups(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 'g' => 'Book'], ['t' => 'step-2', 'g' => 'Book'], ['t' => 'step-3'], ['t' => 'step-4', 'g' => 'Film'], ['t' => 'step-5']])->addFeedback('feedback-1');
        $groups = $card->getStepGroups();

        $this->assertSame(['Book', 'Film', null], array_column($groups, 'group'));
        $this->assertSame([0, 1], array_keys($groups[0]['steps']));
        $this->assertSame([3], array_keys($groups[1]['steps']));
        $this->assertSame([2, 4], array_keys($groups[2]['steps']));
    }

    // A step taken out of the middle of a group leaves it in one run, and a card without groups holds a single run without a name
    public function testStepGroupsNotCutByAnUngroupedStep(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 'g' => 'Book'], ['t' => 'step-2', 'g' => 'Book'], ['t' => 'step-3', 'g' => 'Book']])->setStepGroup(1, '');
        $groups = $card->getStepGroups();

        $this->assertSame(['Book', null], array_column($groups, 'group'));
        $this->assertSame([[0, 2], [1]], array_map(static fn (array $group): array => array_keys($group['steps']), $groups));
        $this->assertSame([null], array_column(new Card($this->project, 'item-2')->setChecklist([['t' => 'step-1'], ['t' => 'step-2']])->getStepGroups(), 'group'));
    }

    // A card following a checklist template keeps its order, each run of steps out of any group in its place
    public function testStepGroupsInPlaceOnTemplate(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1'], ['t' => 'step-2', 'g' => 'Book'], ['t' => 'step-3'], ['t' => 'step-4'], ['t' => 'step-5', 'g' => 'Book']]);
        $card->follow(new PlanTemplate('catalog-checklist', []));
        $groups = $card->getStepGroups();

        $this->assertSame([null, 'Book', null, 'Book'], array_column($groups, 'group'));
        $this->assertSame([[0], [1], [2, 3], [4]], array_map(static fn (array $group): array => array_keys($group['steps']), $groups));
    }

    // Ticked steps kept in their order: those the list starts with folded, a lone one or several further down left among the open ones
    public function testStepParts(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 'done' => true], ['t' => 'step-2', 'done' => true], ['t' => 'step-3'], ['t' => 'step-4', 'done' => true], ['t' => 'step-5', 'done' => true], ['t' => 'step-6'], ['t' => 'step-7', 'done' => true]]);
        $parts = $card->getStepGroups()[0]['parts'];

        $this->assertSame([true, false], array_column($parts, 'folded'));
        $this->assertSame([[0, 1], [2, 3, 4, 5, 6]], array_map(static fn (array $part): array => array_keys($part['steps']), $parts));
        $this->assertSame([false], array_column(new Card($this->project, 'item-3')->setChecklist([['t' => 'step-1', 'done' => true], ['t' => 'step-2'], ['t' => 'step-3', 'done' => true], ['t' => 'step-4', 'done' => true]])->getStepGroups()[0]['parts'], 'folded'));
        $this->assertSame([], new Card($this->project, 'item-2')->getStepGroups());
    }

    // A card following a checklist template keeps its ticked steps in sight, none folded
    public function testStepPartsUnfoldedOnTemplate(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 'done' => true], ['t' => 'step-2', 'done' => true], ['t' => 'step-3']]);
        $card->follow(new PlanTemplate('catalog-checklist', []));
        $parts = $card->getStepGroups()[0]['parts'];

        $this->assertSame([false], array_column($parts, 'folded'));
        $this->assertSame([0, 1, 2], array_keys($parts[0]['steps']));
    }

    // Screenshots set on a step or a feedback, listed, added up to the most allowed, taken off one by one, and never carried to a copy of the card
    public function testFeedbackImage(): void
    {
        $card = new Card($this->project, 'item-1')->addStep('step-1')->addFeedback('feedback-1');
        $card->setFeedbackImages(0, ['item-1.png'])->setFeedbackImages(1, ['item-2.png']);
        $this->assertSame(['item-1.png', 'item-2.png'], $card->getFeedbackImages());
        $this->assertSame([], $card->duplicate(' (copy)')->getFeedbackImages());
        $card->setFeedbackImages(0, []);

        $this->assertSame(Card::MAX_FEEDBACK_IMAGES - 1, $card->imageRoom(1));
        $card->addFeedbackImage(1, 'item-3.png')->addFeedbackImage(1, 'item-4.png');
        $this->assertSame(['item-2.png', 'item-3.png', 'item-4.png'], $card->getFeedbackImages());
        $this->assertSame(0, $card->imageRoom(1));
        try {
            $card->addFeedbackImage(1, 'item-5.png');
            $this->fail('A feedback took a fourth screenshot.');
        } catch (FlowException $exception) {
            $this->assertSame('flow.feedback_images_full', $exception->getMessage());
        }

        $card->removeFeedbackImage(1, 'item-3.png');
        $this->assertSame(['item-2.png', 'item-4.png'], $card->getFeedback()[1]['img']);
        $card->setFeedbackImages(1, []);
        $this->assertSame([], $card->getFeedbackImages());
        $this->assertArrayNotHasKey('img', $card->getChecklist()[1]);
    }

    // A single screenshot name kept before several were allowed read as a list of one, beside a list on the same card
    public function testLegacyFeedbackImage(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'feedback-1', 'feedback' => true, 'img' => 'item-1.png'], ['t' => 'feedback-2', 'feedback' => true, 'img' => ['item-2.png', 'item-3.png', 'item-4.png']]]);

        $this->assertSame(['item-1.png', 'item-2.png', 'item-3.png', 'item-4.png'], $card->getFeedbackImages());
        $this->assertSame(['item-1.png'], $card->getFeedback()[0]['img']);
        $this->assertSame(['item-1.png', 'item-5.png'], $card->addFeedbackImage(0, 'item-5.png')->getFeedback()[0]['img']);
    }

    // The ticked feedback the list starts with folded, a ticked one further down left in its place
    public function testFeedbackParts(): void
    {
        $card = new Card($this->project, 'item-1')->addStep('step-1')->setChecklist([['t' => 'step-1'], ['t' => 'feedback-1', 'feedback' => true, 'done' => true], ['t' => 'feedback-2', 'feedback' => true, 'done' => true], ['t' => 'feedback-3', 'feedback' => true], ['t' => 'feedback-4', 'feedback' => true, 'done' => true]]);

        $parts = $card->getFeedbackParts();

        $this->assertCount(2, $parts);
        $this->assertTrue($parts[0]['folded']);
        $this->assertSame([1, 2], array_keys($parts[0]['steps']));
        $this->assertFalse($parts[1]['folded']);
        $this->assertSame([3, 4], array_keys($parts[1]['steps']));
    }

    // The mark an old shared link left on a line goes once the line is renamed, and stays off a copy
    public function testOldSharedMarkDropped(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'step-1', 's' => true], ['t' => 'step-2', 's' => true]]);
        $this->assertArrayNotHasKey('s', $card->duplicate(' (copy)')->getChecklist()[1]);

        $card->renameStep(0, 'step-1', new \DateTimeImmutable('2026-11-24'));
        $this->assertArrayNotHasKey('s', $card->getChecklist()[0]);
    }

    // A card merged takes the other's note under its own, its steps after its own and its feedback after its own, the other left empty; a done card opens again
    public function testAbsorb(): void
    {
        $card = new Card($this->project, 'item-1')->setNote('note-1')->setChecklist([['t' => 'step-1', 'done' => true], ['t' => 'feedback-1', 'feedback' => true, 'done' => true]])->markDone(new \DateTimeImmutable('2026-11-20'));
        $other = new Card($this->project, 'item-2')->setNote('note-2')->setChecklist([['t' => 'step-2'], ['t' => 'feedback-2', 'feedback' => true, 'img' => 'shot.png']]);

        $card->absorb($other);

        $this->assertSame("note-1\n\nnote-2", $card->getNote());
        $this->assertSame(['step-1', 'step-2', 'feedback-1', 'feedback-2'], array_column($card->getChecklist(), 't'));
        $this->assertSame(['shot.png'], $card->getChecklist()[3]['img']);
        $this->assertSame([], $other->getChecklist());
        $this->assertFalse($card->isDone());
        $this->assertSame($card, $card->absorb($card));
    }

    // Two checklists that would pass the ceiling together are not merged, both left as they were
    public function testAbsorbKeepsToTheCeiling(): void
    {
        $lines = array_fill(0, Card::MAX_CHECKLIST / 2 + 1, ['t' => 'step-1']);
        $card = new Card($this->project, 'item-1')->setChecklist($lines);
        $other = new Card($this->project, 'item-2')->setChecklist($lines);

        $this->expectException(FlowException::class);
        try {
            $card->absorb($other);
        } finally {
            $this->assertCount(Card::MAX_CHECKLIST / 2 + 1, $card->getChecklist());
            $this->assertCount(Card::MAX_CHECKLIST / 2 + 1, $other->getChecklist());
        }
    }

    // A card goes only into a collection of its own space, leaves it and a file of the space it leaves when moved, a shared file staying
    public function testCollectionAndMove(): void
    {
        $other = new Project('other', 'Other');
        $set = new CardSet($this->project, 'Stories');
        $card = new Card($this->project, 'item-1')->setCardSet(new CardSet($other, 'Elsewhere'));
        $this->assertNull($card->getCardSet());

        $card->setCardSet($set)->setDoc(new Doc('catalog-file', 'File')->setProject($this->project));
        $this->assertSame($set, $card->duplicate(' (copy)')->getCardSet());
        $card->moveTo($other);
        $this->assertNull($card->getCardSet());
        $this->assertNull($card->getDoc());

        $shared = new Doc('shared-file', 'Shared');
        $this->assertSame($shared, $card->setDoc($shared)->moveTo($this->project)->getDoc());
    }

    // A full checklist takes no more step nor feedback, an empty text still adding nothing
    public function testChecklistCeiling(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist(array_fill(0, Card::MAX_CHECKLIST, ['t' => 'step-1']));

        $this->assertSame($card, $card->addStep(' '));
        foreach (['addStep', 'addFeedback'] as $method) {
            try {
                $card->{$method}('item-2');
                $this->fail($method . ' went past the ceiling.');
            } catch (FlowException $exception) {
                $this->assertSame('flow.checklist_full', $exception->getMessage());
            }
        }
        $this->assertCount(Card::MAX_CHECKLIST, $card->getChecklist());
    }

    // Each line gets a number of its own once written, kept whatever its place, never given again once its line is removed; a merged card's lines numbered after the card's
    public function testLinesNumbered(): void
    {
        $card = new Card($this->project, 'item-1')->addStep('step-1')->addStep('step-2')->addFeedback('feedback-1');
        $this->assertSame([1, 2, 3], array_column($card->getChecklist(), 'n'));

        $card->reorderSteps([1, 0]);
        $this->assertSame(['step-2', 'step-1'], array_column(array_values($card->getSteps()), 't'));
        $this->assertSame(0, $card->lineIndex(2));
        $card->renameStep(1, '', new \DateTimeImmutable());
        $this->assertSame(4, $card->addStep('step-3')->getChecklist()[1]['n']);
        $this->assertNull($card->lineIndex(1));

        $other = new Card($this->project, 'item-2')->addStep('step-9');
        $this->assertSame([2, 4, 5, 3], array_column($card->absorb($other)->getChecklist(), 'n'));
    }

    // Lines written before they were numbered get numbers in their order once the card is read
    public function testLegacyLinesNumberedOnLoad(): void
    {
        $card = new Card($this->project, 'item-1');
        new \ReflectionProperty(Card::class, 'checklist')->setValue($card, [['t' => 'step-1', 'n' => 4], ['t' => 'step-2'], ['t' => 'feedback-1', 'feedback' => true]]);
        $card->numberLines();

        $this->assertSame([4, 5, 6], array_column($card->getChecklist(), 'n'));
    }

    // A step given a day brings the card up on it when sooner than its own, the step named; a ticked step or a feedback counts for nothing
    public function testStepDue(): void
    {
        $card = new Card($this->project, 'item-1')->addStep('step-1')->addStep('step-2')->addFeedback('feedback-1');
        $card->setStepDue(1, new \DateTimeImmutable('2026-12-24'))->setStepDue(2, new \DateTimeImmutable('2026-12-01'));
        $this->assertSame('2026-12-24', $card->getPlannedDay()?->format('Y-m-d'));
        $this->assertSame(['t' => 'step-2', 'due' => '2026-12-24'], $card->getDatedStep());

        $card->setDue(new \DateTimeImmutable('2026-12-10'));
        $this->assertSame('2026-12-10', $card->getPlannedDay()->format('Y-m-d'));
        $this->assertNull($card->getDatedStep());

        $card->setDue(null)->toggleStep(1, new \DateTimeImmutable());
        $this->assertNull($card->getStepDue());
        $this->assertNull($card->getPlannedDay());
        $this->assertSame('2026-12-24', $card->getChecklist()[1]['due']);
    }

    // A step put in a group joins its last step, an empty name taking it out, a template's step or a feedback changing nothing
    public function testStepGroup(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b'], ['t' => 'c'], ['t' => 'd'], ['t' => 'feedback-1', 'feedback' => true]]);
        $card->setStepGroup(3, ' Book ');
        $this->assertSame(['a', 'd', 'b', 'c'], array_column(array_values($card->getSteps()), 't'));
        $this->assertSame('Book', $card->getChecklist()[1]['g']);
        $card->setStepGroup(2, 'Book');
        $this->assertSame(['a', 'd', 'b', 'c'], array_column(array_values($card->getSteps()), 't'));

        $card->setStepGroup(2, '');
        $this->assertArrayNotHasKey('g', $card->getChecklist()[2]);
        $card->setStepGroup(4, 'Book');
        $this->assertArrayNotHasKey('g', $card->getChecklist()[4]);
        $card->follow(new PlanTemplate('catalog', [['title' => 'c']]))->setStepGroup(3, 'Book');
        $this->assertArrayNotHasKey('g', $card->getChecklist()[3]);
    }

    // A group taken apart leaves its steps out of any group; removed with its steps, their screenshots go and the runs of the others follow them, never while one of its runs is under way, nor on a card following a template
    public function testRemoveStepGroup(): void
    {
        $now = new \DateTimeImmutable('2026-12-03');
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b', 'g' => 'Book', 'img' => ['item-1.png']], ['t' => 'c'], ['t' => 'd', 'g' => 'Shop'], ['t' => 'feedback-1', 'feedback' => true]]);
        $run = new Run($card, 'action-1', [], 2);

        $card->removeStepGroup('Shop', false, $now);
        $this->assertArrayNotHasKey('g', $card->getChecklist()[3]);
        $card->removeStepGroup('Book', true, $now);
        $this->assertSame(['c', 'd', 'feedback-1'], array_column($card->getChecklist(), 't'));
        $this->assertSame([], $card->getFeedbackImages());
        $this->assertSame(0, $run->getStep());
        $card->removeStepGroup('missing', true, $now);
        $this->assertCount(3, $card->getChecklist());

        $card->setStepGroup(0, 'Book');
        try {
            $card->removeStepGroup('Book', true, $now);
            $this->fail('A group whose run is under way was removed');
        } catch (FlowException $exception) {
            $this->assertSame('flow.group_running', $exception->reason->getMessage());
        }
        $this->assertSame('Book', $card->getChecklist()[0]['g']);

        $this->expectException(FlowException::class);
        $card->follow(new PlanTemplate('catalog', []))->removeStepGroup('Book', false, $now);
    }

    // A step added in a group joins its last step, a new name starting a group at the end, none leaving it out
    public function testAddStepInGroup(): void
    {
        $card = new Card($this->project, 'item-1')->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b'], ['t' => 'feedback-1', 'feedback' => true]]);
        $card->addStep('c', 'Book')->addStep('d', ' Shop ')->addStep('e', '');
        $this->assertSame(['a', 'c', 'b', 'd', 'e'], array_column(array_values($card->getSteps()), 't'));
        $this->assertSame(['Book', 'Book', null, 'Shop', null], array_map(static fn (array $step): ?string => $step['g'] ?? null, array_values($card->getSteps())));
        $this->assertSame('feedback-1', $card->getChecklist()[5]['t']);
    }

    // A feedback made the last step, its screenshots kept and why the machine left it open dropped; refused on a card following a checklist template
    public function testFeedbackToStep(): void
    {
        $card = new Card($this->project, 'item-1')->addStep('step-1')->addFeedback('feedback-1')->addFeedback('feedback-2');
        $card->setFeedbackImages(1, ['item-1.png'])->setFeedbackReason(1, 'reason');
        $card->feedbackToStep(1)->feedbackToStep(0);

        $this->assertSame([['t' => 'step-1'], ['t' => 'feedback-1', 'img' => ['item-1.png']], ['t' => 'feedback-2', 'feedback' => true]], Lines::bare($card->getChecklist()));

        $card->follow(new PlanTemplate('catalog', [['title' => 'step-1']]));
        $this->expectException(FlowException::class);
        $card->feedbackToStep(2);
    }

    // A card tells whether it was laid from a template, and whether its steps are all ticked while it stays open
    public function testFromTemplateAndKeptOpen(): void
    {
        $card = new Card($this->project, 'item-1');
        $this->assertFalse($card->isFromTemplate());
        $this->assertFalse($card->isKeptOpen());
        $this->assertTrue($card->follow(new PlanTemplate('catalog', []))->isFromTemplate());

        $card->addFeedback('feedback-1')->setChecklist([['t' => 'step-1', 'done' => true], ['t' => 'feedback-1', 'feedback' => true]]);
        $this->assertTrue($card->isKeptOpen());
        $this->assertFalse($card->markDone(new \DateTimeImmutable())->isKeptOpen());
    }

    // A step or a feedback stays on one line, its breaks made spaces, so the card's markdown keeps it one item
    public function testLineBreaksMadeSpaces(): void
    {
        $card = new Card($this->project, 'item-1')->addStep("step-1\r\n  part-2")->addFeedback("feedback-1\npart-2");
        $card->renameStep(0, "step-2\n\npart-3", new \DateTimeImmutable());

        $this->assertSame(['step-2 part-3', 'feedback-1 part-2'], array_column($card->getChecklist(), 't'));
    }
}
