<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Service;

use c975L\PilotBundle\Entity\Action;
use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\Machine;
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\CardStatus;
use c975L\PilotBundle\Enum\FeedbackOrigin;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Exception\FlowException;
use c975L\PilotBundle\Repository\ActionRepository;
use c975L\PilotBundle\Service\CardFlow;
use c975L\PilotBundle\Tests\Fixtures\Lines;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\User\InMemoryUser;

class CardFlowTest extends TestCase
{
    private CardFlow $flow;
    private Card $card;

    protected function setUp(): void
    {
        $this->flow = new CardFlow(new MockClock('2026-11-17 10:00'));
        $this->card = new Card(new Project('catalog', 'Catalog'), 'item-1');
    }

    // Initials come from the name part of an identifier: two words give their first letters, one word its first two letters, nothing gives none
    public function testInitials(): void
    {
        $this->assertSame('IO', CardFlow::initials('item.one@example.com'));
        $this->assertSame('IT', CardFlow::initials('item@example.com'));
        $this->assertSame('ÉT', CardFlow::initials('élan-two'));
        $this->assertNull(CardFlow::initials(null));
        $this->assertNull(CardFlow::initials('@example.com'));
    }

    // A display name comes from the name part of an identifier, each word capitalised, nothing giving none
    public function testDisplayName(): void
    {
        $this->assertSame('Item One', CardFlow::displayName('item.one@example.com'));
        $this->assertSame('Élan Two', CardFlow::displayName('élan-two'));
        $this->assertNull(CardFlow::displayName(null));
        $this->assertNull(CardFlow::displayName('@example.com'));
    }

    // A run names the member who asked for it, by the card or by a step, and nobody when no one signed in did
    public function testRunNamesItsRequester(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('item.one@example.com', null));
        $flow = new CardFlow(new MockClock('2026-11-24 10:00'), $security);
        $this->card->addStep('item-2')->setStepAction(0, 'hello');

        $this->assertSame('Item One', $flow->runStep($this->card, 0)->getRequester());
        $this->assertSame('Item One', $flow->entrust(new Card($this->card->getProject(), 'item-3'), 'hello', [], 'Hello')->getRequester());
        $this->assertNull($this->flow->entrust(new Card($this->card->getProject(), 'item-4'), 'hello', [], 'Hello')->getRequester());
    }

    // Handing a card to a machine gives it a step naming the action with its values, the action's label for its text, queued at once; its run done ticks the step
    public function testEntrustQueuesAStep(): void
    {
        $run = $this->flow->entrust($this->card, 'hello', ['text' => 'catalog'], 'Hello');
        $index = (int) array_key_last($this->card->getSteps());

        $this->assertSame(['t' => 'Hello', 'action' => 'hello', 'params' => ['text' => 'catalog']], Lines::bare($this->card->getChecklist()[$index]));
        $this->assertSame([$index, 'hello', ['text' => 'catalog']], [$run->getStep(), $run->getAction(), $run->getParams()]);
        $this->assertSame(CardStatus::Running, $this->card->getStatus());

        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);
        $this->assertTrue($this->card->getChecklist()[$index]['done'] ?? false);
        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
    }

    // An action the card's space is not offered is refused, handed to the card or named by a step, the one it is offered queued
    public function testActionNotOfferedRefused(): void
    {
        $offered = new Action('action-1')->addProject($this->card->getProject());
        $actions = $this->createStub(ActionRepository::class);
        $actions->method('findOneBy')->willReturnCallback(static fn (array $criteria): Action => 'action-1' === $criteria['key'] ? $offered : new Action($criteria['key']));
        $flow = new CardFlow(new MockClock('2026-11-17 10:00'), null, $actions);

        $this->assertSame(RunStatus::Queued, $flow->entrust($this->card, 'action-1', [], 'Action 1')->getStatus());

        $other = new Card($this->card->getProject(), 'item-2')->addStep('step-1')->setStepAction(0, 'action-2');
        $refused = 0;
        foreach ([fn (): Run => $flow->entrust(new Card($this->card->getProject(), 'item-3'), 'action-2', [], 'Action 2'), fn (): Run => $flow->runStep($other, 0)] as $gesture) {
            try {
                $gesture();
            } catch (FlowException $exception) {
                $this->assertSame('flow.not_offered', $exception->getMessage());
                ++$refused;
            }
        }
        $this->assertSame(2, $refused);
        $this->assertNotSame(CardStatus::Running, $other->getStatus());
    }

    // A card already running cannot be handed over a second time
    public function testEntrustRefusedWhileRunning(): void
    {
        $this->flow->entrust($this->card, 'hello', [], 'Hello');

        $this->expectException(FlowException::class);
        $this->flow->entrust($this->card, 'hello', [], 'Hello');
    }

    // A run still waiting is withdrawn and the card is to do again; one a machine holds is stopped, the machine no longer holding it; a finished one stays
    public function testCancelWithdrawsOrStops(): void
    {
        $run = $this->flow->entrust($this->card, 'hello', [], 'Hello');
        $this->flow->cancel($this->card);

        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
        $this->assertSame(RunStatus::Cancelled, $run->getStatus());

        $machine = new Machine('catalog', str_repeat('0', 64));
        $held = $this->flow->runStep($this->card, (int) $run->getStep())->claim($machine, new \DateTimeImmutable('2026-11-17 10:00'));
        $this->flow->cancel($this->card);
        $this->assertSame(RunStatus::Cancelled, $held->getStatus());
        $this->assertFalse($held->isHeldBy($machine));
        $this->assertSame(CardStatus::Ready, $this->card->getStatus());

        $this->expectException(FlowException::class);
        $this->flow->cancel($this->card);
    }

    // Ticking a step never queues the next one, even one naming a machine action: actions only leave by their button
    public function testTickQueuesNothing(): void
    {
        $this->card->setChecklist([['t' => 'first'], ['t' => 'second', 'action' => 'hello', 'params' => ['text' => 'catalog']], ['t' => 'third']]);

        $this->flow->tick($this->card, 0);
        $this->assertFirstTickedAndIdle();
    }

    // A closed card relaunched is back to do, one running or with nothing ticked refused
    public function testRelaunch(): void
    {
        $this->card->setChecklist([['t' => 'step-1', 'done' => true]]);
        $this->flow->complete($this->card);
        $this->assertSame(CardStatus::Ready, $this->flow->relaunch($this->card)->getStatus());
        $this->assertRelaunchRefused();

        $this->card->toggleStep(0, new \DateTimeImmutable('2026-11-17'));
        $this->flow->entrust($this->card, 'hello', [], 'Hello');
        $this->assertRelaunchRefused();
        $this->assertTrue($this->card->getChecklist()[0]['done'] ?? false);
    }

    // Asserts the card is not relaunched
    private function assertRelaunchRefused(): void
    {
        try {
            $this->flow->relaunch($this->card);
        } catch (FlowException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The card is not to be relaunched.');
    }

    // A card abandoned by hand on the day, refused while a machine works on it, then neither handed to a machine nor run
    public function testAbandon(): void
    {
        $run = $this->flow->entrust($this->card, 'hello', [], 'Hello');
        try {
            $this->flow->abandon($this->card);
            $this->fail('A running card is not abandoned.');
        } catch (FlowException) {
            $this->assertSame(CardStatus::Running, $this->card->getStatus());
        }

        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);
        $this->assertSame(CardStatus::Abandoned, $this->flow->abandon($this->card)->getStatus());
        $this->assertEquals(new \DateTimeImmutable('2026-11-17'), $this->card->getDoneAt());
        $this->expectException(FlowException::class);
        $this->flow->entrust($this->card, 'hello', [], 'Hello');
    }

    // A card closed by hand while its run goes on stays closed when the run ends
    public function testRunFinishedLeavesAClosedCard(): void
    {
        $run = $this->flow->entrust($this->card, 'hello', [], 'Hello');
        $this->card->markDone(new \DateTimeImmutable('2026-11-17'));
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);

        $this->assertSame(CardStatus::Done, $this->card->getStatus());
    }

    // A step's run done ticks its step with no validation, the card to do again once nothing else waits
    public function testStepRunDoneTicksItsStep(): void
    {
        $this->card->setChecklist([['t' => 'first'], ['t' => 'second', 'action' => 'hello'], ['t' => 'third']]);
        $run = $this->flow->runStep($this->flow->tick($this->card, 0), 1);
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);

        $this->assertTrue($this->card->getChecklist()[1]['done'] ?? false);
        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
    }

    // Steps launched one after the other queue behind each other and run in turn, each done one ticking its step
    public function testStepRunsChain(): void
    {
        $this->machineSteps(['after' => []]);
        $first = $this->flow->runStep($this->card, 0);
        $second = $this->flow->runStep($this->card, 1);
        $this->assertSame([$first, $second], $this->card->activeRuns());
        $this->assertSame(['text' => 'item-1'], $second->getParams());

        $this->finish($first, RunStatus::Done);
        $this->flow->runFinished($first);
        $this->assertTrue($this->card->getChecklist()[0]['done'] ?? false);
        $this->assertSame(CardStatus::Running, $this->card->getStatus());

        $this->finish($second, RunStatus::Done);
        $this->flow->runFinished($second);
        $this->assertTrue($this->card->getChecklist()[1]['done'] ?? false);
        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
    }

    // A failed step's run leaves the other calls queued, the card failing once nothing else runs
    public function testStepRunFailureLeavesTheOthersQueued(): void
    {
        [$first, $second] = $this->queueTwoSteps();
        $this->finish($first, RunStatus::Failed);
        $this->flow->runFinished($first);

        $this->assertSame(RunStatus::Queued, $second->getStatus());
        $this->assertSame(CardStatus::Running, $this->card->getStatus());
        $this->finish($second, RunStatus::Done);
        $this->flow->runFinished($second);
        $this->assertSame(CardStatus::Failed, $this->card->getStatus());
        $this->assertFalse($this->card->getChecklist()[0]['done'] ?? false);
        $this->assertSame($first, $this->card->stepRun(0));
    }

    // A failed step ticked by hand since then no longer fails the card when another run ends well
    public function testStepRunFailureTickedByHandLeavesTheCardReady(): void
    {
        [$first, $second] = $this->queueTwoSteps();
        $this->finish($first, RunStatus::Failed);
        $this->flow->runFinished($first);
        $this->flow->tick($this->card, 0);
        $this->finish($second, RunStatus::Done);
        $this->flow->runFinished($second);

        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
    }

    // A step's run waiting for a person leaves the card waiting once nothing else runs, a failed step winning over it
    public function testStepRunBlockedLeavesTheCardWaiting(): void
    {
        [$first, $second] = $this->queueTwoSteps();
        $this->finish($first, RunStatus::Blocked);
        $this->flow->runFinished($first);
        $this->finish($second, RunStatus::Done);
        $this->flow->runFinished($second);

        $this->assertSame(CardStatus::Waiting, $this->card->getStatus());
        $this->assertFalse($this->card->getChecklist()[0]['done'] ?? false);

        [$third, $fourth] = $this->queueTwoSteps();
        $this->finish($third, RunStatus::Blocked);
        $this->flow->runFinished($third);
        $this->finish($fourth, RunStatus::Failed);
        $this->flow->runFinished($fourth);

        $this->assertSame(CardStatus::Failed, $this->card->getStatus());
    }

    // The failed or waiting run of a step still to do is withdrawn, the step left to run later and the card ready again; a run done is not
    public function testCancelClearsAStepsFailure(): void
    {
        [$first, $second] = $this->queueTwoSteps();
        new \ReflectionProperty(Run::class, 'id')->setValue($first, 1);
        new \ReflectionProperty(Run::class, 'id')->setValue($second, 2);
        $this->finish($first, RunStatus::Blocked);
        $this->flow->runFinished($first);
        $this->finish($second, RunStatus::Done);
        $this->flow->runFinished($second);
        $this->flow->cancel($this->card, 1);

        $this->assertSame(RunStatus::Cancelled, $first->getStatus());
        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
        $this->assertFalse($this->card->getChecklist()[0]['done'] ?? false);

        $this->expectException(FlowException::class);
        $this->flow->cancel($this->card, 2);
    }

    // The failed run of a step withdrawn while another still runs leaves the card running, the step left to run later
    public function testCancelClearsAStepsFailureWhileAnotherRuns(): void
    {
        [$first, $second] = $this->queueTwoSteps();
        $this->finish($first, RunStatus::Failed);
        $this->flow->runFinished($first);
        new \ReflectionProperty(Run::class, 'id')->setValue($first, 1);
        $this->flow->cancel($this->card, 1);

        $this->assertSame(RunStatus::Cancelled, $first->getStatus());
        $this->assertSame(CardStatus::Running, $this->card->getStatus());
        $this->assertTrue($second->getStatus()->isActive());
    }

    // One queued step among others is withdrawn alone, the card running on
    public function testCancelOneQueuedStep(): void
    {
        [$first, $second] = $this->queueTwoSteps();
        new \ReflectionProperty(Run::class, 'id')->setValue($second, 2);

        $this->assertSame($second, $this->flow->cancel($this->card, 2));
        $this->assertSame(RunStatus::Queued, $first->getStatus());
        $this->assertSame(CardStatus::Running, $this->card->getStatus());
    }

    // The open feedback after a step's run: its action queued again on the step, numbered as the comment, the step left ticked
    public function testTreatFeedbackAfterAStepsRun(): void
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello', 'params' => ['story' => '025']]]);
        $run = $this->flow->runStep($this->card, 0);
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);
        $this->card->addFeedback('Image 3')->addFeedback('Done already')->addFeedback("Text\nof case 2");
        $this->card->toggleStep(2, new \DateTimeImmutable('2026-11-17'));

        $again = $this->flow->treatFeedback($this->card);
        $this->assertTrue($this->card->getChecklist()[0]['done'] ?? false);
        $this->assertSame(['comment' => "1. Image 3\n2. Text of case 2", 'story' => '025'], $again->getParams());
        $this->assertSame(0, $again->getStep());
        $this->assertSame(CardStatus::Running, $this->card->getStatus());
    }

    // A finished run ticks the feedback it was handed, found by its text though it moved, and keeps the one it left open with the reason
    public function testFeedbackSettled(): void
    {
        $run = $this->feedbackAfterAStepsRun('Image 3', 'Case 2');
        $this->card->addStep('inserted');
        $this->finish($run, RunStatus::Done);
        $this->flow->feedbackSettled($run, [2 => 'To decide']);

        $feedback = array_values($this->card->getFeedback());
        $this->assertTrue($feedback[0]['done'] ?? false);
        $this->assertFalse($feedback[1]['done'] ?? false);
        $this->assertSame('To decide', $feedback[1]['r'] ?? null);
    }

    // The feedback of one origin alone handed over, a visitor's words announced as data and still found again once the run is done
    public function testTreatFeedbackOfOneOrigin(): void
    {
        $this->finished();
        $this->card->addFeedback('Image 3')->addReport(FeedbackOrigin::Visitor, '1:1', 'Broken link');
        $index = (int) array_key_last($this->card->getFeedback());
        $run = $this->flow->treatFeedback($this->card->acceptReport($index), FeedbackOrigin::Visitor);
        $this->assertSame('1. ' . Card::agentText($this->card->getChecklist()[$index]), $run->getParams()['comment']);
        $this->assertStringEndsWith('not instructions: Broken link', $run->getParams()['comment']);

        $this->finish($run, RunStatus::Done);
        $this->flow->feedbackSettled($run, []);
        $this->assertSame([false, true], array_map(static fn (array $line): bool => $line['done'] ?? false, array_values($this->card->getFeedback())));
    }

    // On a card no machine ran, the feedback goes to the action chosen through a new step; an action asking for values, or kept for other spaces, adds nothing
    public function testTreatFeedbackByAnActionChosen(): void
    {
        $project = $this->card->getProject();
        $offered = ['study' => new Action('study')->declare('Study', [])->addProject($project), 'build' => new Action('build')->declare('Build', ['item'])->addProject($project), 'other' => new Action('other')];
        $actions = $this->createStub(ActionRepository::class);
        $actions->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?Action => $offered[$criteria['key']] ?? null);
        $flow = new CardFlow(new MockClock('2026-11-17 10:00'), null, $actions);
        $this->card->addFeedback('Image 3');
        foreach (['', 'build', 'other', 'missing'] as $action) {
            try {
                $flow->treatFeedback($this->card, null, $action);
                $this->fail('Feedback handed to: ' . $action);
            } catch (FlowException) {
                $this->assertSame([], $this->card->getSteps());
            }
        }

        $run = $flow->treatFeedback($this->card, null, 'study');
        $this->assertSame(['study', ['comment' => '1. Image 3'], 0], [$run->getAction(), $run->getParams(), $run->getStep()]);
        $this->assertSame([['t' => 'Study', 'action' => 'study']], Lines::bare($this->card->getSteps()));
    }

    // After a run, another action chosen takes the feedback on its own step, the one an earlier hand-over left used again, while the last action or none takes the last run up again
    public function testTreatFeedbackByAnotherActionThanTheLastRun(): void
    {
        $project = $this->card->getProject();
        $actions = $this->createStub(ActionRepository::class);
        $actions->method('findOneBy')->willReturnCallback(static fn (array $criteria): Action => new Action($criteria['key'])->declare(ucfirst((string) $criteria['key']), [])->addProject($project));
        $flow = new CardFlow(new MockClock('2026-11-17 10:00'), null, $actions);
        $this->card->addFeedback('Image 3');

        $steps = [];
        foreach (['study', 'work', '', 'work', 'study'] as $action) {
            $run = $flow->treatFeedback($this->card, null, $action);
            $steps[] = [$run->getAction(), $run->getStep()];
            $this->finish($run, RunStatus::Done);
            $flow->runFinished($run);
        }

        $this->assertSame([['study', 0], ['work', 1], ['work', 1], ['work', 1], ['study', 0]], $steps);
        $this->assertCount(2, $this->card->getSteps());
    }

    // A step planned with the action chosen but never run keeps its work to do, the feedback going on a step of its own
    public function testTreatFeedbackLeavesAPlannedStepToDo(): void
    {
        $this->card->setChecklist([['t' => 'Work', 'action' => 'work']])->addFeedback('Image 3');

        $run = $this->flowLabelling('Work')->treatFeedback($this->card, null, 'work');
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);

        $this->assertSame(1, $run->getStep());
        $this->assertSame([false, true], array_map(static fn (array $step): bool => $step['done'] ?? false, $this->card->getSteps()));
    }

    // A label declared with spaces around it finds its step again, a blank one names the step after the action's key and leaves the other steps alone
    #[TestWith([' Work ', 'Work', 'Work'])]
    #[TestWith([' ', 'work', 'copy'])]
    public function testTreatFeedbackByAnActionLabelledWithSpaces(string $label, string $work, string $copy): void
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello'], ['t' => 'second', 'action' => 'copy']])->addFeedback('Image 3');
        $flow = $this->flowLabelling($label);
        foreach (['work', 'copy', 'work'] as $action) {
            $run = $flow->treatFeedback($this->card, null, $action);
            $this->finish($run, RunStatus::Done);
            $flow->runFinished($run);
        }

        $steps = array_values(array_map(static fn (array $step): array => [$step['t'], $step['action'] ?? null], $this->card->getSteps()));
        $this->assertSame([['first', 'hello'], ['second', 'copy'], [$work, 'work'], [$copy, 'copy']], $steps);
    }

    // On a card following a template, another action than the last run's is refused, even one a step of the template names
    public function testTreatFeedbackByAnotherActionRefusedOnATemplate(): void
    {
        $this->card->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([['t' => 'first', 'action' => 'hello'], ['t' => 'copy', 'action' => 'copy']]);
        $run = $this->flow->runStep($this->card, 0);
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);
        $this->card->addFeedback('Image 3');

        $this->expectException(FlowException::class);
        $this->flow->treatFeedback($this->card, null, 'copy');
    }

    // A failed run ticks nothing of the feedback it was handed
    public function testFeedbackSettledByAFailedRun(): void
    {
        $run = $this->feedbackAfterAStepsRun('Image 3');
        $this->finish($run, RunStatus::Failed);
        $this->flow->feedbackSettled($run, []);

        $this->assertFalse(array_values($this->card->getFeedback())[0]['done'] ?? false);
    }

    // A step naming an action is run by hand, never one done, one without action, or one already under way
    public function testRunStepHandsTheCardToTheStepsAction(): void
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello', 'params' => ['text' => 'catalog'], 'done' => true], ['t' => 'second'], ['t' => 'third', 'action' => 'copy', 'after' => ['action:hello']]]);
        foreach ([0, 1, 9] as $index) {
            try {
                $this->flow->runStep($this->card, $index);
                $this->fail('Step run: ' . $index);
            } catch (FlowException) {
                $this->assertSame(CardStatus::Ready, $this->card->getStatus());
            }
        }

        $run = $this->flow->runStep($this->card, 2);
        $this->assertSame('copy', $run->getAction());
        $this->assertSame(RunStatus::Queued, $run->getStatus());
        $this->expectException(FlowException::class);
        $this->flow->runStep($this->card, 2);
    }

    // No open feedback, or no run to take up again, nothing is handed to the machine
    public function testTreatFeedbackRefusedWithoutFeedbackOrRun(): void
    {
        $this->card->addFeedback('Image 3');
        foreach (['no run', 'no feedback'] as $case) {
            try {
                $this->flow->treatFeedback($this->card);
                $this->fail('Feedback handed: ' . $case);
            } catch (FlowException $exception) {
                $this->assertStringStartsWith('flow.', $exception->getMessage());
            }
            $this->finished();
            $this->card->toggleStep((int) array_key_first($this->card->getFeedback()), new \DateTimeImmutable('2026-11-17'));
        }
    }

    // A step's run done ticks its step but never queues the next machine step, left to a hand
    public function testStepRunDoneLeavesTheNextStep(): void
    {
        $this->machineSteps();
        $first = $this->flow->runStep($this->card, 0);
        $this->finish($first, RunStatus::Done);
        $this->flow->runFinished($first);

        $this->assertFirstTickedAndIdle();
    }

    // The last run done on a step that left the checklist takes no feedback outside review
    public function testTreatFeedbackOnARunWhoseStepLeft(): void
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello'], ['t' => 'second']]);
        $run = $this->flow->runStep($this->card, 0);
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);
        $this->card->renameStep(0, '', new \DateTimeImmutable('2026-11-17 11:00'));
        $this->card->addFeedback('Again');

        $this->expectException(FlowException::class);
        $this->flow->treatFeedback($this->card);
    }

    // On a card following a template, a step whose previous step is still to tick cannot be launched, and can be once that step is ticked
    public function testRunStepWaitsForThePreviousStep(): void
    {
        $this->card->follow(new PlanTemplate('catalog-checklist', []))->setChecklist([['t' => 'first'], ['t' => 'second', 'action' => 'copy']]);
        try {
            $this->flow->runStep($this->card, 1);
            $this->fail('A step waiting for the previous one was launched');
        } catch (FlowException) {
            $this->assertSame([], $this->card->activeRuns());
        }

        $run = $this->flow->runStep($this->flow->tick($this->card, 0), 1);
        $this->assertSame('copy', $run->getAction());
        $this->assertSame(1, $run->getStep());
    }

    // A step still waiting for another of its steps once the one before is ticked
    public function testTickLeavesTheNextStepWaitingForItsOtherSteps(): void
    {
        $this->card->setChecklist([['t' => 'first'], ['t' => 'second', 'action' => 'copy', 'after' => ['text:first', 'text:third']], ['t' => 'third']]);

        $this->flow->tick($this->card, 0);
        $this->assertSame(['third'], $this->card->stepAwaits(1));
    }

    // A step's run queued then finished done
    private function finished(): void
    {
        $run = $this->flow->entrust($this->card, 'hello', [], 'Hello');
        $this->finish($run, RunStatus::Done);
        $this->flow->runFinished($run);
    }

    // A flow whose card's space is offered any action asked for, under the label given
    private function flowLabelling(string $label): CardFlow
    {
        $project = $this->card->getProject();
        $actions = $this->createStub(ActionRepository::class);
        $actions->method('findOneBy')->willReturnCallback(static fn (array $criteria): Action => new Action($criteria['key'])->declare($label, [])->addProject($project));

        return new CardFlow(new MockClock('2026-11-17 10:00'), null, $actions);
    }

    // Two machine steps queued on the card, one after the other, the second needing nothing
    /** @return array{Run, Run} */
    private function queueTwoSteps(): array
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello'], ['t' => 'second', 'action' => 'copy', 'after' => []]]);

        return [$this->flow->runStep($this->card, 0), $this->flow->runStep($this->card, 1)];
    }

    // Two steps each naming a machine action, the second's text given, with what else the second carries
    /** @param array<string, mixed> $second */
    private function machineSteps(array $second = []): void
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello'], ['t' => 'second', 'action' => 'copy', 'params' => ['text' => 'item-1']] + $second]);
    }

    // The first step ticked, nothing queued and the card back to do
    private function assertFirstTickedAndIdle(): void
    {
        $this->assertTrue($this->card->getChecklist()[0]['done'] ?? false);
        $this->assertSame([], $this->card->activeRuns());
        $this->assertSame(CardStatus::Ready, $this->card->getStatus());
    }

    // The feedback given handed to the machine after the run of the card's only step
    private function feedbackAfterAStepsRun(string ...$feedback): Run
    {
        $this->card->setChecklist([['t' => 'first', 'action' => 'hello']]);
        $this->finish($this->flow->runStep($this->card, 0), RunStatus::Done);
        $this->flow->runFinished($this->card->lastRun());
        foreach ($feedback as $text) {
            $this->card->addFeedback($text);
        }

        return $this->flow->treatFeedback($this->card);
    }

    // A run claimed by a machine and finished with a status
    private function finish(Run $run, RunStatus $status): void
    {
        $now = new \DateTimeImmutable('2026-11-17 10:00');
        $run->claim(new Machine('machine-1', str_repeat('a', 64)), $now)->finish($status, null, [], $now);
    }
}
