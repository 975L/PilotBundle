<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Twig;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Enum\FeedbackOrigin;
use c975L\PilotBundle\Twig\PilotIconExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class FeedbackTemplateTest extends TestCase
{
    // A visitor's line is tagged, offered to be accepted and to nothing else before; once accepted it is handed on as any other
    public function testVisitorLine(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1');
        $card->addReport(FeedbackOrigin::Visitor, '1:1', '<b>words</b>');
        $html = $this->render($card);
        $this->assertStringContainsString('label.feedback_origin_visitor · label.feedback_unaccepted', $html);
        $this->assertStringContainsString('pilot-feedback-accept', $html);
        $this->assertStringContainsString('&lt;b&gt;words', $html);
        $this->assertStringNotContainsString('pilot-ai-share', $html);
        $this->assertStringNotContainsString('data-pilot-to-step-target="form"', $html);
        $this->assertStringNotContainsString('pilot-feedback-accept', $this->render($card, false));

        $html = $this->render($card->acceptReport(0));
        $this->assertStringNotContainsString('pilot-feedback-accept', $html);
        $this->assertStringContainsString('pilot-ai-share', $html);
        $this->assertStringContainsString('data-pilot-to-step-target="form"', $html);
    }

    // A member's line carries no tag
    public function testMemberLine(): void
    {
        $this->assertStringNotContainsString('pilot-feedback-origin', $this->render(new Card(new Project('catalog', 'Catalog'), 'item-1')->addFeedback('words')));
    }

    // The card's first line rendered alone, for an account that may run or not
    private function render(Card $card, bool $run = true): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'c975LPilot');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addFunction(new TwigFunction('pilot_icon', new PilotIconExtension()->icon(...), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));
        $twig->addFunction(new TwigFunction('url', static fn (string $route): string => 'https://example.com/' . $route));

        return $twig->render('@c975LPilot/pilot/_feedback.html.twig', ['card' => $card, 'index' => 0, 'step' => $card->getChecklist()[0], 'token' => 'token', 'can' => ['edit' => true, 'run' => $run, 'work' => true]]);
    }
}
