<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;

class StepDateTemplateTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        $this->locale = \Locale::getDefault();
    }

    protected function tearDown(): void
    {
        \Locale::setDefault($this->locale);
    }

    // The day a step was made follows the language, its time shown only when it was kept
    #[DataProvider('days')]
    public function testDayFollowsTheLanguage(string $locale, string $doneAt, string $expected): void
    {
        \Locale::setDefault($locale);

        $this->assertMatchesRegularExpression('#<span class="pilot-step-date">' . $expected . ' - AB</span>#u', $this->render($doneAt));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function days(): iterable
    {
        yield 'French, with its time' => ['fr', '2026-11-17 14:35', '17/11/2026,? 14:35'];
        yield 'French, day alone' => ['fr', '2026-11-17', '17/11/2026'];
        yield 'German, with its time' => ['de', '2026-11-17 14:35', '17\.11\.26, 14:35'];
        yield 'German, day alone' => ['de', '2026-11-17', '17\.11\.26'];
    }

    // The lines of the step's template writing its day, taken out and rendered alone
    private function render(string $doneAt): string
    {
        $template = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/pilot/_step.html.twig');
        $this->assertSame(1, preg_match('/\{% set run_made = .*?\{% if made_at %\}[^\n]*/s', $template, $match));

        $twig = new Environment(new ArrayLoader(['date' => $match[0]]), ['strict_variables' => true]);
        $twig->addExtension(new IntlExtension());

        return $twig->render('date', ['step_run' => null, 'step' => ['t' => 'step-1', 'done' => true, 'doneAt' => $doneAt, 'doneBy' => 'AB']]);
    }
}
