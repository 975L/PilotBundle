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
use c975L\PilotBundle\Twig\PilotIconExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

class StepGroupsTemplateTest extends TestCase
{
    // The steps out of any group come last under their own heading, which offers neither to take it apart nor to delete it
    public function testUngroupedStepsHeadedLast(): void
    {
        $html = $this->render([['t' => 'step-1'], ['t' => 'step-2', 'g' => 'Book']]);

        $this->assertMatchesRegularExpression('/head">Book .*step-2.*<\/details>.*head">label\.steps_ungrouped .*step-1.*<\/details>/s', $html);
        $this->assertSame(1, substr_count($html, 'pilot-step-group-tools'));
        $this->assertSame(2, substr_count($html, 'pilot_card_gesture'));
    }

    // A card without groups lists its steps under no heading
    public function testNoHeadingWithoutGroups(): void
    {
        $html = $this->render([['t' => 'step-1'], ['t' => 'step-2']]);

        $this->assertStringNotContainsString('<details', $html);
        $this->assertStringNotContainsString('</details>', $html);
        $this->assertStringContainsString('step-1', $html);
    }

    // A group named "0" keeps its name and its tools
    public function testGroupNamedZero(): void
    {
        $html = $this->render([['t' => 'step-1', 'g' => '0']]);

        $this->assertStringContainsString('head">0 ', $html);
        $this->assertStringContainsString('pilot-step-group-tools', $html);
    }

    // The loop over the groups taken out of the card's template and rendered alone, each step reduced to its text
    /** @param list<array{t: string, g?: string}> $steps */
    private function render(array $steps): string
    {
        $card = new Card(new Project('catalog', 'Catalog'), 'item-1')->setChecklist($steps);
        $template = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/pilot/card.html.twig');
        $this->assertSame(1, preg_match('/\{% for run in step_groups %\}.*\{% if headed %\}<\/details>\{% endif %\}\s*\{% endfor %\}/s', $template, $match));

        $twig = new Environment(new ArrayLoader(['groups' => $match[0], '@c975LPilot/pilot/_step.html.twig' => '{{ step.t }}']), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addFunction(new TwigFunction('pilot_icon', new PilotIconExtension()->icon(...), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));

        return $twig->render('groups', ['step_groups' => $card->getStepGroups(), 'card' => $card, 'can' => ['edit' => true], 'token' => 'token']);
    }
}
