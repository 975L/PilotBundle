<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Controller;

use c975L\PilotBundle\Controller\PilotController;
use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Machine;
use c975L\PilotBundle\Entity\Plan;
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Report;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Exception\FlowException;
use c975L\PilotBundle\Repository\ActionRepository;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Repository\CardSetRepository;
use c975L\PilotBundle\Repository\DocRepository;
use c975L\PilotBundle\Repository\MemberRepository;
use c975L\PilotBundle\Repository\ProjectRepository;
use c975L\PilotBundle\Repository\ReportRepository;
use c975L\PilotBundle\Security\PilotAccess;
use c975L\PilotBundle\Service\ActionOffer;
use c975L\PilotBundle\Service\CardFiller;
use c975L\PilotBundle\Service\CardFlow;
use c975L\PilotBundle\Service\CardImages;
use c975L\PilotBundle\Service\CardMarkdown;
use c975L\PilotBundle\Service\CreditRefresher;
use c975L\PilotBundle\Service\StepOrder;
use c975L\PilotBundle\Tests\Fixtures\Lines;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PilotControllerEditTest extends TestCase
{
    // A field edited in place posts alone: the others keep their value
    public function testOnlyThePostedFieldChanges(): void
    {
        $card = $this->card();

        $this->edit($card, ['note' => 'note-2']);

        $this->assertSame('item-1', $card->getTitle());
        $this->assertSame('note-2', $card->getNote());
        $this->assertSame('someone', $card->getWaitingOn());
        $this->assertSame('catalog-file', $card->getDoc()?->getSlug());
    }

    // An empty title keeps the one the card had, an emptied note or wait clears it
    public function testEmptiedFields(): void
    {
        $card = $this->card();

        $this->edit($card, ['title' => ' ', 'note' => '', 'waitingOn' => '']);

        $this->assertSame('item-1', $card->getTitle());
        $this->assertNull($card->getNote());
        $this->assertNull($card->getWaitingOn());
        $this->assertNotNull($card->getDoc());
    }

    // A link posted alone is kept when it is an http(s) one, cleared when emptied, refused otherwise
    public function testLinks(): void
    {
        $card = $this->card();

        $this->edit($card, ['sourceUrl' => ' https://example.com/item-1 ', 'resultUrl' => 'javascript:alert(1)']);
        $this->assertSame('https://example.com/item-1', $card->getSourceUrl());
        $this->assertNull($card->getResultUrl());
        $this->assertSame('note-1', $card->getNote());

        $this->edit($card, ['sourceUrl' => '']);
        $this->assertNull($card->getSourceUrl());
    }

    // The file posted empty leaves the card without one
    public function testFileCleared(): void
    {
        $card = $this->card();

        $this->edit($card, ['doc' => '', 'newDoc' => '']);

        $this->assertNull($card->getDoc());
        $this->assertSame('note-1', $card->getNote());
    }

    private function card(): Card
    {
        return new Card(new Project('catalog', 'Catalog'), 'item-1')->setNote('note-1')->setWaitingOn('someone')->setDoc(new Doc('catalog-file', 'File'));
    }

    // A step given a day from its line and cleared, given a group that moves it to its group's last step before its text is written, and a feedback made a step
    public function testStepDayGroupAndFeedbackToStep(): void
    {
        $controller = $this->controller();
        $apply = new \ReflectionMethod($controller, 'apply');
        $card = $this->card()->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b'], ['t' => 'c'], ['t' => 'feedback-1', 'feedback' => true]]);

        $apply->invoke($controller, $card, 'stepdue', new Request(request: ['index' => '1', 'due' => '2026-12-24']));
        $this->assertSame('2026-12-24', $card->getChecklist()[1]['due']);
        $apply->invoke($controller, $card, 'stepdue', new Request(request: ['index' => '1', 'due' => '']));
        $this->assertArrayNotHasKey('due', $card->getChecklist()[1]);

        $this->gesture($controller, 'stepEdit', $card, ['index' => '2', 'text' => 'c2', 'group' => 'Book']);
        $this->assertSame([['t' => 'a', 'g' => 'Book'], ['t' => 'c2', 'g' => 'Book'], ['t' => 'b']], Lines::bare(array_values($card->getSteps())));

        // A group split in two runs leaves a step renamed in place when its line posts the group it already has
        $card->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b'], ['t' => 'c', 'g' => 'Book'], ['t' => 'd']]);
        $this->gesture($controller, 'stepEdit', $card, ['index' => '0', 'text' => 'a2', 'group' => 'Book']);
        $this->assertSame(['a2', 'b', 'c', 'd'], array_column(array_values($card->getSteps()), 't'));

        $card->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'c2', 'g' => 'Book'], ['t' => 'b'], ['t' => 'feedback-1', 'feedback' => true]]);
        $apply->invoke($controller, $card, 'tostep', new Request(request: ['index' => '3']));
        $this->assertSame(['a', 'c2', 'b', 'feedback-1'], array_column(array_values($card->getSteps()), 't'));
        $this->assertSame([], $card->getFeedback());
    }

    // Steps reordered by dragging, one dropped from the steps out of any group into a group's list taking its group, the other groups kept
    public function testStepOrderTakesTheGroupOfItsList(): void
    {
        $controller = $this->controller();
        $apply = new \ReflectionMethod($controller, 'apply');
        $card = $this->card()->setChecklist([['t' => 'a'], ['t' => 'b', 'g' => 'Book'], ['t' => 'c']]);

        $apply->invoke($controller, $card, 'steporder', new Request(request: ['order' => ['2', '0', '1'], 'group' => ['', '', 'Book']]));
        $this->assertSame([['t' => 'c'], ['t' => 'a'], ['t' => 'b', 'g' => 'Book']], Lines::bare($card->getChecklist()));

        $apply->invoke($controller, $card, 'steporder', new Request(request: ['order' => ['0', '2', '1'], 'group' => ['', 'Book', 'Book']]));
        $this->assertSame([['t' => 'c'], ['t' => 'b', 'g' => 'Book'], ['t' => 'a', 'g' => 'Book']], Lines::bare($card->getChecklist()));
    }

    // A group taken apart by its heading, then another removed with its steps
    public function testGroupDelete(): void
    {
        $controller = $this->controller();
        $apply = new \ReflectionMethod($controller, 'apply');
        $card = $this->card()->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b', 'g' => 'Shop'], ['t' => 'c']]);

        $apply->invoke($controller, $card, 'groupdelete', new Request(request: ['group' => 'Book', 'steps' => '0']));
        $this->assertArrayNotHasKey('g', $card->getChecklist()[0]);
        $apply->invoke($controller, $card, 'groupdelete', new Request(request: ['group' => 'Shop', 'steps' => '1']));
        $this->assertSame(['a', 'c'], array_column($card->getChecklist(), 't'));
    }

    // A card moves to a space the account may write to, never to one it may not, and a card of a plan stays with it
    public function testMove(): void
    {
        $card = $this->card();
        $other = new Project('other', 'Other');
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('find')->willReturn($other);
        $access = $this->createStub(PilotAccess::class);
        $access->method('can')->willReturnOnConsecutiveCalls(true, false, true);
        $controller = $this->controller($projects, $access);
        $move = new \ReflectionMethod($controller, 'move');

        $move->invoke($controller, $card, 2);
        $this->assertSame($other, $card->getProject());

        $refused = 0;
        foreach ([$this->card(), $this->card()->placeIn(new Plan(new PlanTemplate('catalog', []), $other, 'item-1'), 1)] as $kept) {
            try {
                $move->invoke($controller, $kept, 2);
            } catch (FlowException) {
                ++$refused;
                $this->assertSame('catalog', $kept->getProject()->getSlug());
            }
        }
        $this->assertSame(2, $refused);
    }

    // A step's action and its parameters are edited on its line, the parameters typed as « name=value » split by « ; »
    public function testStepEditedWithItsParameters(): void
    {
        $controller = $this->controller($this->createStub(ProjectRepository::class), $this->createStub(PilotAccess::class));
        $card = $this->card()->setChecklist([['t' => 'step-1'], ['t' => 'step-2']]);

        $this->gesture($controller, 'stepEdit', $card, ['index' => '0', 'text' => 'step-1', 'action' => 'build', 'params' => 'item=item-1; size = 2;bad']);
        $this->assertSame(['t' => 'step-1', 'action' => 'build', 'params' => ['item' => 'item-1', 'size' => '2']], Lines::bare($card->getChecklist()[0]));

        $this->gesture($controller, 'stepEdit', $card, ['index' => '1', 'text' => 'step-2', 'action' => '', 'params' => 'item=item-1']);
        $this->assertSame(['t' => 'step-2'], Lines::bare($card->getChecklist()[1]));

        $card->setStepParams(0, ['item' => 'a;b']);
        $this->gesture($controller, 'stepEdit', $card, ['index' => '0', 'text' => 'step-3', 'action' => 'build', 'params' => 'item=a;b']);
        $this->assertSame(['t' => 'step-3', 'action' => 'build', 'params' => ['item' => 'a;b']], Lines::bare($card->getChecklist()[0]));
    }

    // A step laid by the card's checklist template keeps its text, action and parameters when its line posts others, and is never removed there
    public function testTemplateStepKeepsItsActionOnItsLine(): void
    {
        $controller = $this->controller($this->createStub(ProjectRepository::class), $this->createStub(PilotAccess::class));
        $card = $this->card()->setChecklist([['t' => 'step-1', 'action' => 'build']])->follow(new PlanTemplate('catalog', [['title' => 'step-1', 'action' => 'build']]));

        $this->gesture($controller, 'stepEdit', $card, ['index' => '0', 'text' => 'step-2', 'action' => 'publish', 'params' => 'item=item-1']);
        $this->assertSame(['t' => 'step-1', 'action' => 'build'], Lines::bare($card->getChecklist()[0]));
        $this->gesture($controller, 'stepEdit', $card, ['index' => '0', 'text' => '']);
        $this->assertSame('step-1', $card->getChecklist()[0]['t']);
    }

    // A machine action is handed only by a step, the card page no longer taking a free one
    public function testNoFreeActionGesture(): void
    {
        $route = new \ReflectionMethod(PilotController::class, 'gesture')->getAttributes(Route::class)[0]->getArguments();

        foreach (['entrust', 'launch', 'validate'] as $gesture) {
            $this->assertDoesNotMatchRegularExpression('/^(' . $route['requirements']['gesture'] . ')$/', $gesture);
        }
    }

    // A report's card goes to the page's space only when the report shows there the row, or for the whole table any row
    public function testReportProject(): void
    {
        $own = new Project('catalog', 'Catalog');
        $page = new Project('other', 'Other')->setSites(['site-1']);
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('find')->willReturn($page);
        $controller = $this->controller($projects);
        $method = new \ReflectionMethod($controller, 'reportProject');
        $request = new Request(request: ['project' => '2']);

        $this->assertSame($page, $method->invoke($controller, $this->report($own, ['site-2', 'site-1']), $request, 1));
        $this->assertSame($own, $method->invoke($controller, $this->report($own, ['site-2', 'site-1']), $request, 0));
        $this->assertSame($page, $method->invoke($controller, $this->report($own, ['site-2', 'site-1']), $request, null));
        $this->assertSame($own, $method->invoke($controller, $this->report($own, ['site-2']), $request, null));
    }

    // A feedback added with its screenshot keeps it under a random name; a picture refused adds nothing, an empty text keeps no file
    public function testFeedbackAddedWithItsScreenshot(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $controller = $this->controller(images: new CardImages($root));
        $card = $this->card();
        $this->gesture($controller, 'feedbackAdd', $card, ['text' => 'feedback-1'], $this->png());
        $this->assertMatchesRegularExpression('/^' . CardImages::FEEDBACK_NAME . '$/', $card->getFeedbackImages()[0]);
        $this->assertFileExists($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/' . $card->getFeedbackImages()[0]);

        $this->gesture($controller, 'feedbackAdd', $card, ['text' => ' '], $this->png());
        $this->assertCount(1, $card->getFeedback());

        $refused = false;
        try {
            $this->gesture($controller, 'feedbackAdd', $card, ['text' => 'feedback-2'], new UploadedFile(__FILE__, 'item-1.png', null, null, true));
        } catch (FlowException) {
            $refused = true;
        }
        $this->assertTrue($refused);
        $this->assertCount(1, $card->getFeedback());
        new Filesystem()->remove($root);
    }

    // Feedback reordered by dragging, the steps left where they are
    public function testFeedbackOrder(): void
    {
        $controller = $this->controller();
        $card = $this->card()->setChecklist([['t' => 'step-1'], ['t' => 'a', 'feedback' => true], ['t' => 'b', 'feedback' => true]]);

        new \ReflectionMethod($controller, 'apply')->invoke($controller, $card, 'feedbackorder', new Request(request: ['order' => ['2', '1']]));

        $this->assertSame(['step-1', 'b', 'a'], array_column($card->getChecklist(), 't'));
    }

    // A step added with its screenshots keeps them wherever its group places it, the other lines none; a picture refused adds no step, a card following a template refuses it before any file is kept
    public function testStepAddedWithItsScreenshots(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $controller = $this->controller(images: new CardImages($root));
        $card = $this->card()->setChecklist([['t' => 'a', 'g' => 'Book'], ['t' => 'b'], ['t' => 'feedback-1', 'feedback' => true]]);
        $files = static fn (): array => glob($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/*') ?: [];

        $this->gesture($controller, 'stepAdd', $card, ['text' => 'c', 'group' => 'Book'], [$this->png(), $this->png()]);
        $this->assertSame(['a', 'c', 'b', 'feedback-1'], array_column($card->getChecklist(), 't'));
        $this->assertCount(2, $card->getChecklist()[1]['img'] ?? []);
        $this->assertCount(1, array_column($card->getChecklist(), 'img'));

        $refusals = [];
        foreach ([new UploadedFile(__FILE__, 'item-1.png', null, null, true), $this->png()] as $file) {
            try {
                $this->gesture($controller, 'stepAdd', $card, ['text' => 'd'], $file);
            } catch (FlowException $exception) {
                $refusals[] = $exception->getMessage();
            }
            $card->follow(new PlanTemplate('catalog', [['title' => 'a']]));
        }
        $this->assertSame(['label.card_image_refused', 'flow.template_steps'], $refusals);
        $this->assertCount(4, $card->getChecklist());
        $this->assertCount(2, $files());
        new Filesystem()->remove($root);
    }

    // A full checklist refuses a feedback sent with its screenshot before the file is kept
    public function testFullChecklistKeepsNoScreenshot(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $controller = $this->controller(images: new CardImages($root));
        $card = $this->card()->setChecklist(array_fill(0, Card::MAX_CHECKLIST, ['t' => 'step-1']));

        try {
            $this->gesture($controller, 'feedbackAdd', $card, ['text' => 'feedback-1'], $this->png());
            $this->fail('A full checklist took a feedback.');
        } catch (FlowException $exception) {
            $this->assertSame('flow.checklist_full', $exception->getMessage());
        }
        $this->assertSame([], glob($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/*') ?: []);
        new Filesystem()->remove($root);
    }

    // A report's action the space is not offered makes no card, the page saying why
    public function testReportActionNotOfferedMakesNoCard(): void
    {
        $project = new Project('catalog', 'Catalog');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $controller = $this->routed($this->controller(entityManager: $entityManager, cardFlow: new CardFlow(new MockClock(), null, $this->createStub(ActionRepository::class))), true, new RequestStack([$request]));

        new \ReflectionMethod($controller, 'reportCard')->invoke($controller, $this->report($project, ['site-1']), $project, ['action' => 'build', 'label' => 'Build', 'params' => [], 'ask' => [], 'if' => null], null, $request);

        $this->assertCount(1, $session->getFlashBag()->peek('danger'));
    }

    // The feedback of a card already run is handed to any offered action asking for no value, none without feedback nor on a card following a template
    public function testFeedbackActions(): void
    {
        $card = $this->card();
        $offer = $this->createStub(ActionOffer::class);
        $offer->method('on')->willReturn([['key' => 'study', 'label' => 'Study', 'params' => []], ['key' => 'build', 'label' => 'Build', 'params' => ['item']]]);
        $controller = $this->controller();
        $feedbackActions = new \ReflectionMethod($controller, 'feedbackActions');

        $this->assertSame([], $feedbackActions->invoke($controller, $card, $offer));

        $card->addStep('Study')->addFeedback('Image 3');
        $now = new \DateTimeImmutable('2026-11-17 10:00');
        new Run($card, 'study', [], 0)->claim(new Machine('machine-1', str_repeat('a', 64)), $now)->finish(RunStatus::Done, null, [], $now);
        $this->assertNotNull($card->getFeedbackRun());
        $this->assertSame(['study' => 'Study'], $feedbackActions->invoke($controller, $card, $offer));

        $card->follow(new PlanTemplate('catalog-checklist', []));
        $this->assertSame([], $feedbackActions->invoke($controller, $card, $offer));
    }

    // The balances read again say so, a service that could not be read saying it instead
    public function testCreditsRefreshFlash(): void
    {
        foreach ([[[], 'success'], [['item-1'], 'danger']] as [$unread, $type]) {
            $refresher = $this->createStub(CreditRefresher::class);
            $refresher->method('refreshAll')->willReturn($unread);
            $access = $this->createStub(PilotAccess::class);
            $access->method('isAdmin')->willReturn(true);
            $session = new Session(new MockArraySessionStorage());
            $request = new Request(request: ['_token' => 't']);
            $request->setSession($session);
            $router = $this->createStub(UrlGeneratorInterface::class);
            $router->method('generate')->willReturn('/pilot');
            $controller = $this->routed($this->controller(access: $access), true, new RequestStack([$request]), $router);

            $controller->creditsRefresh($request, $refresher);

            $this->assertCount(1, $session->getFlashBag()->peek($type));
            $this->assertCount(1, $session->getFlashBag()->all());
        }
    }

    // A feedback's screenshots added one by one up to the most allowed, a fourth refused before its file is kept, the one named taken off by « remove », a step taking none
    public function testFeedbackImageSetAndRemoved(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $controller = $this->controller(images: new CardImages($root));
        $card = $this->card()->addStep('step-1')->addFeedback('feedback-1');
        $index = array_key_last($card->getChecklist());

        for ($sent = 0; $sent < Card::MAX_FEEDBACK_IMAGES; ++$sent) {
            $this->gesture($controller, 'feedbackImage', $card, ['index' => (string) $index], $this->png());
        }
        $this->assertCount(Card::MAX_FEEDBACK_IMAGES, $card->getFeedbackImages());
        try {
            $this->gesture($controller, 'feedbackImage', $card, ['index' => (string) $index], $this->png());
            $this->fail('A feedback took one screenshot too many.');
        } catch (FlowException $exception) {
            $this->assertSame('flow.feedback_images_full', $exception->getMessage());
        }
        $this->assertCount(Card::MAX_FEEDBACK_IMAGES, glob($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/*') ?: []);
        $this->gesture($controller, 'feedbackImage', $card, ['index' => '0'], $this->png());
        $this->assertCount(1, $card->getChecklist()[0]['img'] ?? []);

        [$step, $first, $second, $third] = $card->getFeedbackImages();
        $this->gesture($controller, 'feedbackImage', $card, ['index' => (string) $index, 'remove' => $second]);
        $this->assertSame([$step, $first, $third], $card->getFeedbackImages());
        new Filesystem()->remove($root);
    }

    // A guest working on a card takes no screenshot off, whoever may edit the card doing so
    public function testFeedbackImageTakenOffByWhoeverEditsOnly(): void
    {
        foreach ([[PilotAccess::VIEW, PilotAccess::WORK], [PilotAccess::VIEW, PilotAccess::WORK, PilotAccess::EDIT]] as $levels) {
            $access = $this->createStub(PilotAccess::class);
            $access->method('can')->willReturnCallback(static fn (Card $card, string $level): bool => \in_array($level, $levels, true));
            $card = $this->card()->addFeedback('feedback-1')->addFeedbackImage(0, 'item-1.png');
            $request = $this->dialogRequest();
            $request->request->add(['index' => '0', 'remove' => 'item-1.png']);

            $response = $this->routed($this->controller(access: $access), true)->gesture($card, 'feedbackimage', $request);

            $edits = \in_array(PilotAccess::EDIT, $levels, true);
            $this->assertSame($edits ? 204 : 422, $response->getStatusCode());
            $this->assertSame($edits ? [] : ['item-1.png'], $card->getFeedbackImages());
        }
    }

    // Several screenshots chosen together on a step kept up to the most allowed, written before the others are refused
    public function testFeedbackImageSeveralChosenTogether(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $controller = $this->controller(entityManager: $entityManager, images: new CardImages($root));
        $card = $this->card()->addStep('step-1');
        $this->gesture($controller, 'feedbackImage', $card, ['index' => '0'], [$this->png()]);

        try {
            $this->gesture($controller, 'feedbackImage', $card, ['index' => '0'], [$this->png(), $this->png(), $this->png()]);
            $this->fail('A step took one screenshot too many.');
        } catch (FlowException $exception) {
            $this->assertSame('flow.feedback_images_full', $exception->getMessage());
        }

        $this->assertCount(Card::MAX_FEEDBACK_IMAGES, $card->getChecklist()[0]['img'] ?? []);
        $this->assertCount(Card::MAX_FEEDBACK_IMAGES, glob($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/*') ?: []);
        new Filesystem()->remove($root);
    }

    // A feedback added with several screenshots keeps the most allowed, the others left aside
    public function testFeedbackAddedWithSeveralScreenshots(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $controller = $this->controller(images: new CardImages($root));
        $card = $this->card();

        $this->gesture($controller, 'feedbackAdd', $card, ['text' => 'feedback-1'], [$this->png(), $this->png(), $this->png(), $this->png()]);

        $this->assertCount(Card::MAX_FEEDBACK_IMAGES, $card->getFeedbackImages());
        $this->assertCount(Card::MAX_FEEDBACK_IMAGES, glob($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/*') ?: []);
        new Filesystem()->remove($root);
    }

    // A picture refused among several adds no feedback and takes the ones already kept off the disk
    public function testFeedbackRefusedAmongSeveralKeepsNoScreenshot(): void
    {
        $root = sys_get_temp_dir() . '/pilot-shot-' . bin2hex(random_bytes(4));
        $controller = $this->controller(images: new CardImages($root));
        $card = $this->card();

        try {
            $this->gesture($controller, 'feedbackAdd', $card, ['text' => 'feedback-1'], [$this->png(), new UploadedFile(__FILE__, 'item-1.png', null, null, true)]);
            $this->fail('A feedback took a file that is no picture.');
        } catch (FlowException $exception) {
            $this->assertSame('label.card_image_refused', $exception->getMessage());
        }

        $this->assertSame([], $card->getFeedback());
        $this->assertSame([], glob($root . '/' . Card::FEEDBACK_IMAGE_DIRECTORY . '/*') ?: []);
        new Filesystem()->remove($root);
    }

    // A private feedback gesture run on the posted fields and the pictures sent
    /**
     * @param array<string, string>                $fields
     * @param UploadedFile|list<UploadedFile>|null $file
     */
    private function gesture(PilotController $controller, string $method, Card $card, array $fields, UploadedFile | array | null $file = null): void
    {
        new \ReflectionMethod($controller, $method)->invoke($controller, $card, new Request(request: $fields, files: null === $file ? [] : ['image' => $file]));
    }

    // A one-pixel PNG sent as a pasted screenshot
    private function png(): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pilot');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true));

        return new UploadedFile($path, 'image.png', null, null, true);
    }

    // A report of the given space whose rows match these sites
    /** @param list<string> $sites */
    private function report(Project $project, array $sites): Report
    {
        $rows = array_map(static fn (string $site): array => ['site' => $site], $sites);

        return new Report('report-1', $project)->refresh(['label' => 'Report', 'project' => $project, 'match' => 'site', 'home' => false, 'columns' => [], 'rows' => $rows, 'actions' => [], 'globals' => []], new \DateTimeImmutable());
    }

    // A reference deleted from its page leaves the cards citing it without one, the dialog told it is gone
    public function testDocDeleted(): void
    {
        $card = $this->card();
        $card->getDoc()?->setProject($card->getProject());
        $doc = $card->getDoc();
        $cards = $this->createStub(CardRepository::class);
        $cards->method('findOfDoc')->willReturn([$card]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('remove')->with($doc);
        $entityManager->expects($this->once())->method('flush');
        $controller = $this->routed($this->controller(entityManager: $entityManager, access: $this->allowing(), cards: $cards), true);

        $response = $controller->docDelete($doc, $this->dialogRequest());

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('1', $response->headers->get(PilotController::GONE_HEADER));
        $this->assertNull($card->getDoc());
    }

    // A reference whose token expired stays, the dialog told why
    public function testDocKeptWithAnExpiredToken(): void
    {
        $card = $this->card();
        $card->getDoc()?->setProject($card->getProject());
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('remove');
        $controller = $this->routed($this->controller(entityManager: $entityManager, access: $this->allowing()), false);

        $this->assertSame(422, $controller->docDelete($card->getDoc(), $this->dialogRequest())->getStatusCode());
        $this->assertNotNull($card->getDoc());
    }

    // A reference archived from its page leaves the space's tiles, the cards citing it keeping it, then comes back; an expired token leaves it as it was
    public function testDocArchived(): void
    {
        $card = $this->card();
        $card->getDoc()?->setProject($card->getProject());
        $doc = $card->getDoc();
        $controller = $this->routed($this->controller(access: $this->allowing()), true);
        $request = $this->dialogRequest();
        $request->request->set('archived', '1');

        $this->assertSame(204, $controller->docArchive($doc, $request)->getStatusCode());
        $this->assertTrue($doc->isArchived());
        $this->assertSame($doc, $card->getDoc());

        $request->request->set('archived', '0');
        $controller->docArchive($doc, $request);
        $this->assertFalse($doc->isArchived());

        $request->request->set('archived', '1');
        $expired = $this->routed($this->controller(access: $this->allowing()), false);
        $this->assertSame(422, $expired->docArchive($doc, $request)->getStatusCode());
        $this->assertFalse($doc->isArchived());
    }

    // The collections of its space ticked on a reference's page are those it shows in, several at once, one of another space ignored; none ticked empties them, an expired token leaves them
    public function testDocCollections(): void
    {
        $card = $this->card();
        $doc = $card->getDoc()?->setProject($card->getProject());
        $sets = [];
        foreach ([3 => 'Stories', 4 => 'Replies', 5 => 'Pages'] as $id => $name) {
            $sets[$id] = new CardSet($card->getProject(), $name);
            new \ReflectionProperty(CardSet::class, 'id')->setValue($sets[$id], $id);
        }
        $cardSets = $this->createStub(CardSetRepository::class);
        $cardSets->method('findOfProject')->willReturn(array_values($sets));
        $controller = $this->routed($this->controller(access: $this->allowing(), cardSets: $cardSets), true);
        $request = $this->dialogRequest();
        $request->request->set('collections', ['3', '5', '99']);

        $this->assertSame(204, $controller->docCollections($doc, $request)->getStatusCode());
        $this->assertSame([$sets[3], $sets[5]], array_values($doc->getCardSets()->toArray()));

        $request->request->remove('collections');
        $expired = $this->routed($this->controller(access: $this->allowing(), cardSets: $cardSets), false);
        $this->assertSame(422, $expired->docCollections($doc, $request)->getStatusCode());
        $this->assertCount(2, $doc->getCardSets());

        $controller->docCollections($doc, $request);
        $this->assertCount(0, $doc->getCardSets());
    }

    // A card downloads as the markdown its steps are handed to an AI with, named after its number
    public function testCardMarkdown(): void
    {
        $card = $this->card();
        new \ReflectionProperty(Card::class, 'id')->setValue($card, 7);
        $cardMarkdown = new CardMarkdown($this->createStub(UrlGeneratorInterface::class));
        $controller = $this->routed($this->controller(access: $this->allowing()), true);

        $response = $controller->cardMarkdown($card, $cardMarkdown);

        $this->assertSame($cardMarkdown->write($card), $response->getContent());
        $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('card-7.md', (string) $response->headers->get('Content-Disposition'));
    }

    // An access granting every level
    private function allowing(): PilotAccess
    {
        $access = $this->createStub(PilotAccess::class);
        $access->method('can')->willReturn(true);

        return $access;
    }

    // A request sent from the card's dialog
    private function dialogRequest(): Request
    {
        $request = new Request(request: ['_token' => 't']);
        $request->headers->set(PilotController::DIALOG_HEADER, '1');

        return $request;
    }

    // The controller given a signed-in account, a router, a token checker answering as told, the requests when a test needs their session and the router when it follows a redirect
    private function routed(PilotController $controller, bool $validToken, ?RequestStack $requestStack = null, ?UrlGeneratorInterface $router = null): PilotController
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn($validToken);
        $container = new Container();
        $container->set('router', $router ?? $this->createStub(UrlGeneratorInterface::class));
        $container->set('security.authorization_checker', $checker);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('request_stack', $requestStack ?? new RequestStack());
        $controller->setContainer($container);

        return $controller;
    }

    // The private gesture run on the posted fields
    /** @param array<string, string> $fields */
    private function edit(Card $card, array $fields): void
    {
        $controller = $this->controller();
        new \ReflectionMethod($controller, 'edit')->invoke($controller, $card, new Request(request: $fields));
    }

    // The controller on stubs, the spaces, the access, the entity manager, the cards and the flow given when a test needs them
    private function controller(?ProjectRepository $projects = null, ?PilotAccess $access = null, ?EntityManagerInterface $entityManager = null, ?CardImages $images = null, ?CardRepository $cards = null, ?CardFlow $cardFlow = null, ?CardSetRepository $cardSets = null): PilotController
    {
        return new PilotController(
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            $cards ?? $this->createStub(CardRepository::class),
            $this->createStub(ReportRepository::class),
            $this->createStub(DocRepository::class),
            $projects ?? $this->createStub(ProjectRepository::class),
            new MockClock(),
            $cardFlow ?? new CardFlow(new MockClock()),
            $this->createStub(TranslatorInterface::class),
            $this->createStub(ActionRepository::class),
            new StepOrder($this->createStub(CardRepository::class), new MockClock()),
            $this->createStub(CardFiller::class),
            $access ?? $this->createStub(PilotAccess::class),
            $this->createStub(MemberRepository::class),
            $cardSets ?? $this->createStub(CardSetRepository::class),
            $images ?? new CardImages(sys_get_temp_dir()),
        );
    }
}
