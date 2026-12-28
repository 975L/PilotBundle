<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Twig;

use c975L\PilotBundle\Twig\PilotIconExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

class CardTileTemplateTest extends TestCase
{
    // A card's tile shows its number, to name it to an agent without opening it
    public function testTileShowsNumber(): void
    {
        $this->assertStringContainsString('No. 7', $this->render(false));
    }

    // A sheet's tile shows its number under its title too
    public function testSheetTileShowsNumber(): void
    {
        $this->assertStringContainsString('No. 7', $this->render(true));
    }

    // In the credits outlook, a tile shows the steps that could spend a credit with their cost, then the first step awaited and how many more, all of them in its tooltip
    public function testTileShowsOffer(): void
    {
        $html = $this->render(false, ['steps' => [['index' => 1, 'amount' => 600, 'credit' => ['unit' => 'units', 'label' => 'Item 2']]], 'awaits' => ['step-a', 'step-b']]);

        $this->assertStringContainsString('step-2 <span class="pilot-tag">600 units · Item 2</span>', $html);
        $this->assertStringContainsString('title="step-a, step-b">First: step-a +1', $html);
    }

    // A tile names the step it comes up for when a step is dated sooner than the card, shows its tools, and marks a card laid from a template and one whose steps are all ticked while it stays open
    public function testTileShowsDatedStepToolsAndMarks(): void
    {
        $html = $this->render(false, null, ['t' => 'step-2', 'due' => '2026-12-01']);
        $this->assertStringContainsString('Next step-2', $html);
        $this->assertStringContainsString('pilot-card-step-due" title="step-2"', $html);
        foreach (['pilot-schedule', 'pilot-duplicate', 'pilot-card-markdown', 'pilot-card-print', 'data-pilot-card-drag-target="card"'] as $tool) {
            $this->assertStringContainsString($tool, $html);
        }
        $this->assertStringNotContainsString('pilot-card-kept', $html);

        $html = $this->render(false, null, null, true);
        $this->assertStringContainsString('pilot-card-kept', $html);
        $this->assertStringContainsString('pilot-card-from-template', $html);
        $this->assertStringContainsString('pilot-icon-lock', $html);
        $this->assertStringNotContainsString('https://example.com/result', $html);
    }

    // The page of a card offers a new pass once a step is ticked, never while a machine works on it nor on its tile
    public function testRelaunchOnThePage(): void
    {
        $tools = fn (bool $page, bool $relaunchable, string $status = 'ready'): string => $this->twig()->render('@c975LPilot/pilot/_card_tools.html.twig', ['tools_page' => $page, 'card' => ['id' => 7, 'due' => null, 'relaunchable' => $relaunchable, 'status' => ['value' => $status]]]);

        $this->assertStringContainsString('pilot-relaunch', $tools(true, true));
        $this->assertStringNotContainsString('pilot-relaunch', $tools(true, false));
        $this->assertStringNotContainsString('pilot-relaunch', $tools(true, true, 'running'));
        $this->assertStringNotContainsString('pilot-relaunch', $tools(false, true));
    }

    // An open tile offers the cross abandoning it beside the tick; an abandoned one is tinted, named so and only put back to do
    public function testTileAbandoned(): void
    {
        $html = $this->render(false);
        $this->assertStringContainsString('/pilot_card_gesture" class="pilot-card-gesture">', $html);
        $this->assertStringContainsString('pilot-btn-abandon', $html);
        $this->assertStringContainsString('pilot-btn-tick', $html);
        $this->assertStringNotContainsString('pilot-card-abandoned', $html);

        $html = $this->render(false, status: 'abandoned');
        $this->assertStringContainsString('pilot-card-abandoned', $html);
        $this->assertStringContainsString('pilot-tag pilot-tag-danger">status.abandoned', $html);
        $this->assertStringContainsString('pilot-card-reopen', $html);
        $this->assertStringNotContainsString('pilot-btn-abandon', $html);
        $this->assertStringNotContainsString('pilot-btn-tick', $html);
        $this->assertStringNotContainsString('data-pilot-card-drag-target', $html);
    }

    // The tile rendered alone, routes, tokens, dates and numbers stubbed, with its outlook offer when given
    /**
     * @param array<string, mixed>|null          $offer
     * @param array{t: string, due: string}|null $dated
     */
    private function render(bool $sheet, ?array $offer = null, ?array $dated = null, bool $kept = false, string $status = 'ready'): string
    {
        return $this->twig()->render('@c975LPilot/pilot/_card.html.twig', (null === $offer ? [] : ['offer' => $offer]) + ['card' => [
            'id' => 7,
            'title' => 'item-1',
            'sheet' => $sheet,
            'done' => 'done' === $status,
            'abandoned' => 'abandoned' === $status,
            'closed' => \in_array($status, ['done', 'abandoned'], true),
            'image' => null,
            'note' => null,
            'due' => null,
            'datedStep' => $dated,
            'keptOpen' => $kept,
            'fromTemplate' => $kept,
            'steps' => [],
            'checklist' => [['t' => 'step-1'], ['t' => 'step-2']],
            'feedback' => [],
            'waitingOn' => null,
            'resultUrl' => $kept ? 'https://example.com/result' : null,
            'status' => ['value' => $status, 'label' => 'status.' . $status],
            'project' => ['id' => 1, 'slug' => 'catalog', 'name' => 'Catalog'],
        ]]);
    }

    // The templates of the bundle, their words given as keys
    private function twig(): Environment
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['label.card_number_short' => 'No. %id%', 'label.outlook_awaits' => 'First: %steps%', 'label.next' => 'Next'], 'en', 'pilot');

        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'c975LPilot');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('pilot_icon', new PilotIconExtension()->icon(...), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token'));
        $twig->addFilter(new TwigFilter('format_date', static fn (mixed $date): string => 'date'));
        $twig->addFilter(new TwigFilter('format_number', static fn (int $number): string => (string) $number));
        $twig->addFunction(new TwigFunction('pilot_card_path', static fn (array $card): string => '/card/' . $card['id']));

        return $twig;
    }
}
