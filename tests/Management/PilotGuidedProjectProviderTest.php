<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Management;

use c975L\ConfigBundle\Service\VaultEncryptor;
use c975L\PilotBundle\Form\CreditType;
use c975L\PilotBundle\Form\MachineType;
use c975L\PilotBundle\Form\PlanTemplateType;
use c975L\PilotBundle\Form\ProjectType;
use c975L\PilotBundle\Service\CreditRefresher;
use c975L\PilotBundle\Tests\Fixtures\PilotTestStubs;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

class PilotGuidedProjectProviderTest extends TestCase
{
    use PilotTestStubs;

    // Every project sits in the 12000 block GuidedProjectProviderInterface reserves this bundle, in the "pilot" domain, the settings' ones for the admin alone
    public function testTheProjectsSitInTheirBlock(): void
    {
        $projects = $this->guidedProjects();

        $this->assertSame(['pilot-space', 'pilot-card', 'pilot-steps', 'pilot-number', 'pilot-machine', 'pilot-template', 'pilot-run', 'pilot-credits', 'pilot-agent', 'pilot-search'], array_column($projects, 'slug'));
        $this->assertSame([12010, 12020, 12030, 12040, 12050, 12060, 12070, 12080, 12090, 12100], array_column($projects, 'order'));
        foreach ($projects as $project) {
            $this->assertSame('pilot', $project['translation_domain']);
            $this->assertGreaterThanOrEqual(12000, $project['order']);
            $this->assertLessThan(13000, $project['order']);
        }
        $roles = array_column($projects, 'role', 'slug');
        foreach (['pilot-space', 'pilot-machine', 'pilot-template', 'pilot-credits'] as $slug) {
            $this->assertSame('ROLE_ADMIN', $roles[$slug], $slug);
        }
        foreach (['pilot-card', 'pilot-steps', 'pilot-number', 'pilot-run', 'pilot-agent'] as $slug) {
            $this->assertNull($roles[$slug], $slug);
        }
    }

    // Only the opening step sends the user somewhere, every other one pointing at something on the page they were sent to
    public function testOnlyTheOpeningStepCarriesAnUrl(): void
    {
        foreach ($this->guidedProjects() as $project) {
            $steps = $project['steps'];
            $this->assertStringStartsWith('/pilot', $steps[0]['url'], $project['slug']);
            foreach (\array_slice($steps, 1) as $step) {
                $this->assertArrayNotHasKey('url', $step);
                $this->assertNotEmpty($step['highlight'], $step['label']);
            }
        }
    }

    // A highlighted field the settings form no longer has leaves the step pointing at nothing, which no other test would see
    public function testEveryHighlightedFieldIsOnItsForm(): void
    {
        $fields = [
            'project' => $this->fields(new ProjectType()),
            'machine' => $this->fields(new MachineType()),
            'plan_template' => $this->fields(new PlanTemplateType()),
            'credit' => $this->fields(new CreditType($this->createStub(CreditRefresher::class), $this->createStub(VaultEncryptor::class))),
        ];
        $highlighted = 0;
        foreach ($this->guidedProjects() as $project) {
            foreach ($project['steps'] as $step) {
                if (1 !== preg_match('/^#(project|machine|plan_template|credit)_([a-zA-Z]+)$/', $step['highlight'] ?? '', $matches)) {
                    continue;
                }
                $this->assertContains($matches[2], $fields[$matches[1]], $step['label']);
                ++$highlighted;
            }
        }
        $this->assertSame(13, $highlighted);
    }

    // Every other highlight names a class or an attribute the bundle's templates still carry, a step pointing at nothing otherwise
    public function testEveryHighlightIsInTheTemplates(): void
    {
        $templates = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../templates', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $templates .= file_get_contents((string) $file);
        }
        foreach ($this->guidedProjects() as $project) {
            foreach (\array_slice($project['steps'], 1) as $step) {
                preg_match_all('/\.([a-z][a-z-]+)|\[([a-z-]+)="([^"]+)"\]|\[([a-z-]+)\$="([^"]+)"\]/', $step['highlight'], $matches, \PREG_SET_ORDER);
                foreach ($matches as $match) {
                    if ('' !== $match[1]) {
                        $this->assertSame(1, preg_match('/(?<![\w-])' . preg_quote($match[1], '/') . '(?![\w-])/', $templates), $step['label'] . ': ' . $match[1]);
                    } elseif ('' !== ($match[2] ?? '')) {
                        $this->assertTrue(str_contains($templates, $match[2] . '="' . $match[3] . '"'), $step['label'] . ': ' . $match[0]);
                    }
                }
            }
        }
    }

    // Every word a project and its steps need is translated in the three locales, the narration in its own domain
    public function testEveryKeyIsTranslated(): void
    {
        foreach (['fr', 'en', 'es'] as $locale) {
            $words = $this->sources('pilot', $locale);
            $narrations = $this->sources('pilot_narration', $locale);
            foreach ([...$this->guidedProjects(), ...$this->guidedProjects(false)] as $project) {
                $this->assertContains($project['label'], $words, $locale);
                $this->assertContains($project['description'], $words, $locale);
                foreach ($project['steps'] as $step) {
                    $this->assertContains($step['label'], $words, $locale);
                    $this->assertContains($step['description'], $words, $locale);
                    $this->assertContains($step['narration'], $narrations, $locale);
                }
            }
        }
    }

    // Without the back office's AI key, the search project leaves out Donovan's step and its words
    public function testSearchWithoutDonovan(): void
    {
        $with = array_column($this->guidedProjects(), null, 'slug')['pilot-search'];
        $without = array_column($this->guidedProjects(false), null, 'slug')['pilot-search'];

        $this->assertSame(['open', 'words', 'ask'], array_map(static fn (array $step): string => substr($step['label'], \strlen('label.guided_step_pilot_search_')), $with['steps']));
        $this->assertSame('label.guided_project_pilot_search', $with['label']);
        $this->assertSame(['open', 'words'], array_map(static fn (array $step): string => substr($step['label'], \strlen('label.guided_step_pilot_search_')), $without['steps']));
        $this->assertSame('label.guided_project_pilot_search_cards', $without['label']);
        $this->assertSame('description.guided_project_pilot_search_cards', $without['description']);
        $this->assertSame(12100, $without['order']);
    }

    // Every word a step needs is named after its project and its key
    public function testTheKeysFollowTheProject(): void
    {
        $step = $this->guidedProjects()[3]['steps'][6];

        $this->assertSame('label.guided_step_pilot_number_number', $step['label']);
        $this->assertSame('description.guided_step_pilot_number_number', $step['description']);
        $this->assertSame('narration.guided_step_pilot_number_number', $step['narration']);
        $this->assertSame('.pilot-card-number', $step['highlight']);
    }

    // The number project points to a reference's number on its tile, before opening a card
    public function testTheNumberProjectShowsAReferenceNumber(): void
    {
        $step = $this->guidedProjects()[3]['steps'][2];

        $this->assertSame('label.guided_step_pilot_number_reference', $step['label']);
        $this->assertSame('.pilot-reference-number:not([hidden] *)', $step['highlight']);
    }

    // The number project then ticks a reference's collections, on its page once open, else from its tile, never one of a hidden tab
    public function testTheNumberProjectPutsAReferenceInACollection(): void
    {
        $step = $this->guidedProjects()[3]['steps'][3];

        $this->assertSame('label.guided_step_pilot_number_collection', $step['label']);
        $this->assertSame('.pilot-doc-collections, body:not(:has(.pilot-doc-archive)) .pilot-reference:not([hidden] *)', $step['highlight']);
    }

    // The card's number project ends on the arrow going to the card beside
    public function testTheNumberProjectEndsOnTheNextArrow(): void
    {
        $steps = $this->guidedProjects()[3]['steps'];
        $step = $steps[array_key_last($steps)];

        $this->assertSame('label.guided_step_pilot_number_next', $step['label']);
        $this->assertSame('.pilot-dialog-next', $step['highlight']);
    }

    // The run project ends on the steps a machine finished lately, folded under the runs under way
    public function testTheRunProjectEndsOnTheFinishedSteps(): void
    {
        $steps = $this->guidedProjects()[6]['steps'];
        $step = $steps[array_key_last($steps)];

        $this->assertSame('label.guided_step_pilot_run_finished', $step['label']);
        $this->assertSame('.pilot-runs-finished', $step['highlight']);
    }

    // The keys a translation file carries
    /** @return list<string> */
    private function sources(string $domain, string $locale): array
    {
        preg_match_all('#<source>([^<]+)</source>#', (string) file_get_contents(__DIR__ . '/../../translations/' . $domain . '.' . $locale . '.xlf'), $matches);

        return $matches[1];
    }

    // The names of the fields a settings form adds, read off its builder without the entity types' Doctrine
    /** @return list<string> */
    private function fields(AbstractType $type): array
    {
        $names = [];
        $builder = $this->createStub(FormBuilderInterface::class);
        $builder->method('add')->willReturnCallback(static function (string $name) use (&$names, $builder): FormBuilderInterface {
            $names[] = $name;

            return $builder;
        });
        $type->buildForm($builder, []);

        return $names;
    }
}
