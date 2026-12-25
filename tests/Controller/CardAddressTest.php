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
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Repository\DocRepository;
use c975L\PilotBundle\Security\PilotAccess;
use c975L\PilotBundle\Service\PilotUrls;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

// A card has one address a browser opens, its space's page with its dialog; its own page is read by the dialog alone, a guided project included
class CardAddressTest extends TestCase
{
    // The dialog's reading and a gesture made in it reach the card's own page, a browser opening it does not
    public function testOnlyTheDialogReadsTheCardPage(): void
    {
        $fromDialog = new \ReflectionMethod(PilotController::class, 'fromDialog');

        $this->assertTrue($fromDialog->invoke(null, $this->request(['X-Requested-With' => 'XMLHttpRequest'])));
        $this->assertTrue($fromDialog->invoke(null, $this->request([PilotController::DIALOG_HEADER => '1'])));
        $this->assertFalse($fromDialog->invoke(null, $this->request([])));
    }

    // A guided project no longer sends the card to its own page: the dialog opens without its backdrop, its panel left usable, and a failure is said rather than followed to the page
    public function testDialogOpensDuringAGuidedProject(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../assets/js/pilot-card-modal.js');

        $this->assertStringContainsString('if (document.querySelector(".guided-project-panel")) dialog.show();', $script);
        $this->assertStringContainsString('.catch(() => notice(this.failedLabelValue));', $script);
        $this->assertStringNotContainsString('window.location.href = url', $script);
    }

    // A number alone leads to its card or to its reference, nowhere when nothing has it
    public function testNumberLeadsToItsCardOrReference(): void
    {
        $this->assertSame('/pilot_project/catalog#card-12', $this->permalink(12));
        $this->assertSame('/pilot_doc/file-1', $this->permalink(13));

        $this->expectException(NotFoundHttpException::class);
        $this->permalink(14);
    }

    // A reference of a space the account does not see answers as if it did not exist
    public function testReferenceKeptFromAGuest(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->permalink(13, false);
    }

    // Where a number leads: 12 is a card, 13 a reference
    private function permalink(int $number, bool $allowed = true): string
    {
        $project = new Project('catalog', 'Catalog');
        $card = new Card($project, 'item-1');
        new \ReflectionProperty(Card::class, 'id')->setValue($card, 12);
        $cards = $this->createStub(CardRepository::class);
        $cards->method('find')->willReturnCallback(static fn (int $id): ?Card => 12 === $id ? $card : null);
        $docs = $this->createStub(DocRepository::class);
        $docs->method('find')->willReturnCallback(static fn (int $id): ?Doc => 13 === $id ? new Doc('file-1', 'File 1')->setProject($project) : null);
        $access = $this->createStub(PilotAccess::class);
        $access->method('can')->willReturn($allowed);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/' . $route . '/' . implode('/', $parameters));
        $container = new Container();
        $container->set('router', $router);
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $container->set('security.authorization_checker', $checker);
        $class = new \ReflectionClass(PilotController::class);
        $controller = $class->newInstanceWithoutConstructor();
        foreach (['cardRepository' => $cards, 'docRepository' => $docs, 'pilotAccess' => $access] as $name => $service) {
            $class->getProperty($name)->setValue($controller, $service);
        }
        $controller->setContainer($container);

        return $controller->permalink($number, new PilotUrls($router), $this->request([]))->getTargetUrl();
    }

    // A request carrying the given headers
    /** @param array<string, string> $headers */
    private function request(array $headers): Request
    {
        $request = Request::create('/pilot/catalog/12');
        $request->headers->add($headers);

        return $request;
    }
}
