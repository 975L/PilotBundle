<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Twig;

use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Project;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// Where a space shows its references, and the collections ticked on the page of one, the parts around them left out
class ReferencesTemplateTest extends TestCase
{
    private Project $project;
    private CardSet $stories;
    private CardSet $replies;

    protected function setUp(): void
    {
        $this->project = new Project('catalog', 'Catalog');
        $this->stories = $this->withId(new CardSet($this->project, 'Stories'), 1);
        $this->replies = $this->withId(new CardSet($this->project, 'Replies'), 2);
    }

    // A reference shows in the tab of each of its collections, one without any at the bottom of the page, an archived one in the fold only
    public function testASpaceShowsAReferenceInItsCollections(): void
    {
        $html = $this->space([
            $this->doc('item-1')->setCardSets([$this->stories, $this->replies]),
            $this->doc('item-2')->setCardSets([$this->replies]),
            $this->doc('item-3'),
            $this->doc('item-4')->setCardSets([$this->stories])->setArchived(true),
        ]);
        [$before, $stories, $replies] = explode('role="tabpanel"', $html);
        [$replies, $bottom] = explode('data-pilot-fold="docs"', $replies);
        [$loose, $archived] = explode('pilot-references-archived', $bottom);

        $this->assertSame([[], ['item-1'], ['item-1', 'item-2'], ['item-3'], ['item-4']], array_map($this->tiles(...), [$before, $stories, $replies, $loose, $archived]));
    }

    // With every reference in a collection and none archived, the page ends on its tabs
    public function testASpaceWithoutLooseReferenceEndsOnItsTabs(): void
    {
        $this->assertStringNotContainsString('data-pilot-fold="docs"', $this->space([$this->doc('item-1')->setCardSets([$this->stories])]));
    }

    // The page of a reference lists the collections of its space, its own ticked, nothing for a space without any
    public function testAReferenceListsTheCollectionsOfItsSpace(): void
    {
        $doc = $this->doc('item-1')->setCardSets([$this->replies]);
        $html = $this->render('doc', ['doc' => $doc, 'cards' => [], 'card_sets' => [$this->stories, $this->replies]]);

        $this->assertMatchesRegularExpression('#name="collections\[\]" value="1" data-pilot-autosubmit>Stories#', $html);
        $this->assertMatchesRegularExpression('#name="collections\[\]" value="2" checked data-pilot-autosubmit>Replies#', $html);
        $this->assertStringNotContainsString('pilot-doc-collections', $this->render('doc', ['doc' => $doc, 'cards' => [], 'card_sets' => []]));
    }

    // The page of the space with these references and no card
    /** @param list<Doc> $references */
    private function space(array $references): string
    {
        return $this->render('project', ['project' => $this->project, 'references' => $references, 'card_sets' => [$this->stories, $this->replies]] + array_fill_keys(['templates', 'actions', 'cards', 'done', 'abandoned'], []));
    }

    // The titles of the reference tiles drawn by the stub, in order
    /** @return list<string> */
    private function tiles(string $html): array
    {
        preg_match_all('#<tile>([^<]+)</tile>#', $html, $matches);

        return $matches[1];
    }

    // A file of the space
    private function doc(string $title): Doc
    {
        return new Doc('catalog-' . $title, $title)->setProject($this->project);
    }

    // A collection given its number
    private function withId(CardSet $cardSet, int $id): CardSet
    {
        new \ReflectionProperty(CardSet::class, 'id')->setValue($cardSet, $id);

        return $cardSet;
    }

    // A page of the bundle, the parts it includes left empty but the reference's tile, its words given as keys
    /** @param array<string, mixed> $context */
    private function render(string $page, array $context): string
    {
        $parts = array_fill_keys(['_search', '_runs', '_runs_finished', '_reports', '_doc', '_card_new'], '') + ['_layout' => '{% block pilot %}{% endblock %}', '_reference' => '<tile>{{ doc.title }}</tile>'];
        $stubs = [];
        foreach ($parts as $name => $content) {
            $stubs['@c975LPilot/pilot/' . $name . '.html.twig'] = $content;
        }
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 2) . '/templates', 'c975LPilot');
        $twig = new Environment(new ChainLoader([new ArrayLoader($stubs), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new Translator('en')));
        foreach (['path', 'csrf_token', 'pilot_icon'] as $name) {
            $twig->addFunction(new TwigFunction($name, static fn (string $value): string => $value));
        }
        // The page's own filters are compiled even where these references never reach them
        $twig->registerUndefinedFilterCallback(static fn (string $name): TwigFilter => new TwigFilter($name, static fn (mixed $value): string => ''));

        return $twig->render('@c975LPilot/pilot/' . $page . '.html.twig', $context + ['can_edit' => false, 'can_delete' => false, 'can_manage' => false, 'pilot_admin' => false]);
    }
}
