<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Twig;

use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Twig\PilotIconExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// The results of a search holding the reference of the number typed
class SearchResultsTemplateTest extends TestCase
{
    // The reference is drawn as a tile opening its page, one of no space included, and nothing is said missing
    public function testReferenceDrawn(): void
    {
        $doc = new Doc('file-1', 'File 1');
        new \ReflectionProperty(Doc::class, 'id')->setValue($doc, 2100);
        $html = $this->render($doc);

        $this->assertStringContainsString('data-pilot-dialog="doc-file-1"', $html);
        $this->assertStringContainsString('File 1', $html);
        $this->assertStringNotContainsString('label.nothing_found', $html);
    }

    // Nothing found is told when neither a card nor a reference is
    public function testNothingFound(): void
    {
        $this->assertStringContainsString('label.nothing_found', $this->render(null));
    }

    private function render(?Doc $reference): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'c975LPilot');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addFunction(new TwigFunction('pilot_icon', new PilotIconExtension()->icon(...), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));
        $twig->addFilter(new TwigFilter('pilot_markdown', static fn (string $text): string => $text));

        return $twig->render('@c975LPilot/pilot/_search_results.html.twig', ['words' => '#2100', 'cards' => [], 'reference' => $reference]);
    }
}
