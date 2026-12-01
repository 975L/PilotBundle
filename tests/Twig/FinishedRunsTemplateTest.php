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
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Twig\PilotIconExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

class FinishedRunsTemplateTest extends TestCase
{
    // The steps finished lately fold under their count, each linking to its card with its state toned, nothing drawn when none
    public function testFinishedRunsFoldWithTheirCard(): void
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->addStep('step-1');
        $done = new Run($card, 'build', [], 0)->finish(RunStatus::Done, null, [], new \DateTimeImmutable('2026-11-30 10:00'));
        $failed = new Run($card, 'build', [], 0)->finish(RunStatus::Failed, 'error-1', [], new \DateTimeImmutable('2026-11-29 10:00'));

        $html = $this->render([$done, $failed]);
        $this->assertStringContainsString('<details class="pilot-mb-lg pilot-runs-finished">', $html);
        $this->assertStringContainsString('Finished 7 (2)', $html);
        $this->assertStringContainsString('href="/card/item-1"', $html);
        $this->assertStringContainsString('pilot-tag-success', $html);
        $this->assertStringContainsString('pilot-tag-danger', $html);
        $this->assertStringContainsString('error-1', $html);

        $this->assertSame('', trim($this->render([])));
    }

    // The fold rendered alone, the card's address and dates stubbed
    /** @param list<Run> $runs */
    private function render(array $runs): string
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['label.runs_finished' => 'Finished %days% (%count%)'], 'en', 'pilot');

        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'c975LPilot');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('pilot_icon', new PilotIconExtension()->icon(...), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('pilot_card_path', static fn (Card $card): string => '/card/' . $card->getTitle()));
        $twig->addFilter(new TwigFilter('format_datetime', static fn (\DateTimeInterface $date): string => $date->format('Y-m-d H:i')));

        return $twig->render('@c975LPilot/pilot/_runs_finished.html.twig', ['finished_runs' => $runs]);
    }
}
