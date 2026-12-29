<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Mcp;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Number;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Repository\CardSetRepository;
use c975L\PilotBundle\Repository\DocRepository;
use c975L\PilotBundle\Repository\ProjectRepository;
use c975L\PilotBundle\Security\PilotAccess;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// The files of the piloting as MCP tools, written on two floors (a short summary for a human, the detail for an agent), with the rights of the agent token's account
class PilotDocTools
{
    use AccountTools;
    use CollectionTools;

    // Files a list gives at most
    public const int LIMIT = 50;

    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly DocRepository $docRepository,
        private readonly CardRepository $cardRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly PilotAccess $pilotAccess,
        private readonly CardSetRepository $cardSetRepository,
    ) {
    }

    // Files whose title or text holds the words, else those of a space, else every file served, each with its collections, the archived ones said so
    /**
     * @param ?string $space  slug of a space, to list its files
     * @param ?string $search words looked for in the titles and texts, or the number of a file
     *
     * @return list<array{number: ?int, slug: string, title: string, space: ?string, collections: list<string>, updated: string, archived: bool}>
     */
    public function docs(?string $space = null, ?string $search = null): array
    {
        $docs = null === $this->text($space) || null !== $this->text($search)
            ? $this->docRepository->search((string) $this->text($search), $this->scope(), self::LIMIT)
            : $this->docRepository->findFiles($this->space((string) $space, PilotAccess::EDIT));
        $docs = \array_slice($docs, 0, self::LIMIT);
        $this->docRepository->loadCardSets($docs);

        return array_map(fn (Doc $doc): array => [
            'number' => $doc->getId(),
            'slug' => $doc->getSlug(),
            'title' => $doc->getTitle(),
            'space' => $doc->getProject()?->getSlug(),
            'collections' => $this->collectionNames($doc),
            'updated' => $doc->getUpdatedAt()->format('Y-m-d'),
            'archived' => $doc->isArchived(),
        ], $docs);
    }

    // A file as markdown: its title, its summary under its heading, then its detail
    /**
     * @param string $doc slug or number of the file
     *
     * @return array{number: ?int, url: string, collections: list<string>, markdown: string}
     */
    public function doc(string $doc): array
    {
        $found = $this->served($doc);

        return ['number' => $found->getId(), 'url' => $this->url($found), 'collections' => $this->collectionNames($found), 'markdown' => $found->toMarkdown()];
    }

    // A file written: a new one in a space when no slug is given, else the one named, only the floors given changing, shown in the tabs of its collections, archived out of its space's references or brought back
    /**
     * @param ?string       $space       slug of the space of a new file
     * @param ?string       $title       title of the file, needed for a new one
     * @param ?string       $summary     short summary for a human, markdown
     * @param ?string       $detail      detail for an agent, markdown
     * @param ?string       $doc         slug or number of the file to rewrite, none to add one
     * @param ?bool         $archived    true to archive it out of its space's references, false to bring it back
     * @param ?list<string> $collections names of the collections of its space whose tab shows it, replacing those it has, an empty list for none
     *
     * @return array{number: ?int, slug: string, url: string, collections: list<string>}
     */
    public function writeDoc(?string $space = null, ?string $title = null, ?string $summary = null, ?string $detail = null, ?string $doc = null, ?bool $archived = null, ?array $collections = null): array
    {
        $found = null === $this->text($doc) ? $this->newDoc((string) $space, $title) : $this->served((string) $doc);
        if (null !== $this->text($title)) {
            $found->setTitle(mb_substr((string) $this->text($title), 0, 200));
        }
        $this->rewrite($found, $summary, $detail, $archived, $collections);
        $this->entityManager->flush();

        return ['number' => $found->getId(), 'slug' => $found->getSlug(), 'url' => $this->url($found), 'collections' => $this->collectionNames($found)];
    }

    // The floors given written, the date following, the file archived or brought back and its collections replaced; these two alone leave its text and date
    /** @param ?list<string> $collections */
    private function rewrite(Doc $doc, ?string $summary, ?string $detail, ?bool $archived, ?array $collections): void
    {
        if (null !== $collections) {
            $doc->setCardSets($this->collections($doc->getProject(), $collections));
        }
        if (null !== $archived) {
            $doc->setArchived($archived);
        }
        if (null !== $summary || null !== $detail || (null === $archived && null === $collections)) {
            $doc->write(null === $summary ? $doc->getSummary() : $this->text($summary), null === $detail ? $doc->getDetail() : $this->text($detail));
        }
    }

    // The collections of a space by their names, refused for a file of no space
    /**
     * @param list<string> $names
     *
     * @return list<CardSet>
     */
    private function collections(?Project $project, array $names): array
    {
        if (!$project instanceof Project) {
            throw new ToolCallException('A file of no space has no collection.');
        }

        $collections = $this->cardSetRepository->findOfProject($project);

        return array_map(fn (string $name): CardSet => $this->collection($collections, $name), $names);
    }

    // The names of a file's collections, in the order of their tabs
    /** @return list<string> */
    private function collectionNames(Doc $doc): array
    {
        return array_values($doc->getCardSets()->map(static fn (CardSet $cardSet): string => $cardSet->getName())->toArray());
    }

    // The repository the spaces are found in
    private function projects(): ProjectRepository
    {
        return $this->projectRepository;
    }

    // The account's rights on the piloting
    private function access(): PilotAccess
    {
        return $this->pilotAccess;
    }

    // A new file of a space served, refused without a title
    private function newDoc(string $space, ?string $title): Doc
    {
        $project = $this->space($space, PilotAccess::EDIT);
        if (null === $this->text($title)) {
            throw new ToolCallException('A new file needs a title.');
        }

        return $this->docRepository->newFile($project, (string) $this->text($title));
    }

    // A file by its slug or number, as its page guards it: one of a space for a contributor there at least, a guest seeing only its cards, one of no space for the admin only; any other refused as unknown, the number of a card the account sees told as such
    private function served(string $slug): Doc
    {
        $doc = $this->docRepository->findByKey($slug);
        if (!$doc instanceof Doc || !$this->pilotAccess->can($doc, PilotAccess::EDIT)) {
            $card = $this->cardRepository->find(Number::in($slug));
            if ($card instanceof Card && $this->pilotAccess->can($card, PilotAccess::VIEW)) {
                throw new ToolCallException(sprintf('%d is a card, not a file: read it with pilot_card.', $card->getId()));
            }

            throw new ToolCallException(sprintf('No file "%s".', $slug));
        }

        return $doc;
    }

    // A file's page as an absolute address, for the agent to hand it on
    private function url(Doc $doc): string
    {
        return $this->urlGenerator->generate('pilot_doc', ['slug' => $doc->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
