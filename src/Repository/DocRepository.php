<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Repository;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Number;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Security\PilotScope;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * @extends ServiceEntityRepository<Doc>
 */
class DocRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Doc::class);
    }

    // A file by its number, the one its page shows, else by its slug, an imported or ingested slug of digits alone still found when no file has that number
    public function findByKey(string $key): ?Doc
    {
        return $this->findNumbered($key) ?? $this->findOneBy(['slug' => ltrim(trim($key), '#')]);
    }

    // The file whose number the words are, typed alone or as its page copies it, null when they name none
    public function findNumbered(string $words): ?Doc
    {
        $number = Number::in($words);

        return 0 < $number ? $this->find($number) : null;
    }

    // Files whose title or text holds the words, or whose number they are, among those of the spaces the account works in whole
    /**
     * @return list<Doc>
     */
    public function search(string $words, PilotScope $scope, int $limit = 20): array
    {
        return $scope->restrictProjects($this->createQueryBuilder('d'), 'IDENTITY(d.project)')
            ->andWhere('d.title LIKE :words OR d.summary LIKE :words OR d.detail LIKE :words OR d.id = :number')
            ->setParameter('number', Number::in($words))
            ->setParameter('words', '%' . addcslashes($words, '%_') . '%')
            ->orderBy('d.title', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Files holding any of the stems in their title, summary or detail, those holding the most first, for Donovan to answer from
    /**
     * @param list<string> $stems
     *
     * @return list<Doc>
     */
    public function findHolding(array $stems, PilotScope $scope, int $limit = 20): array
    {
        if ([] === $stems) {
            return [];
        }

        $builder = $scope->restrictProjects($this->createQueryBuilder('d'), 'IDENTITY(d.project)');
        $holding = [];
        foreach ($stems as $index => $stem) {
            $holding[] = sprintf('d.title LIKE :stem%1$d OR d.summary LIKE :stem%1$d OR d.detail LIKE :stem%1$d', $index);
            $builder->setParameter('stem' . $index, '%' . addcslashes($stem, '%_\\') . '%');
        }

        return $builder->addSelect('(' . implode(' + ', array_map(static fn (string $one): string => 'CASE WHEN ' . $one . ' THEN 1 ELSE 0 END', $holding)) . ') AS HIDDEN hits')
            ->andWhere('(' . implode(') OR (', $holding) . ')')
            ->orderBy('hits', \SortDirection::Descending)
            ->addOrderBy('d.title', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // A project's references common to its work, with their collections: its files but the one of no collection that belongs to a single card, open or done (shown on that card, kept with it once done), by title, the archived ones among them
    /**
     * @return list<Doc>
     */
    public function findReferences(Project $project): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('s')
            ->leftJoin('d.cardSets', 's')
            ->where('d.project = :project')
            ->andWhere('s.id IS NOT NULL OR d.id NOT IN (SELECT IDENTITY(c.doc) FROM ' . Card::class . ' c WHERE c.doc IS NOT NULL GROUP BY c.doc HAVING COUNT(c.id) = 1)')
            ->setParameter('project', $project)
            ->orderBy('d.title', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    // Files of a project a card can be attached to, by title
    /**
     * @return list<Doc>
     */
    public function findFiles(Project $project): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.project = :project')
            ->setParameter('project', $project)
            ->orderBy('d.title', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    // The collections of the files given read in one query, instead of one per file
    /**
     * @param list<Doc> $docs
     */
    public function loadCardSets(array $docs): void
    {
        if ([] === $docs) {
            return;
        }

        $this->createQueryBuilder('d')
            ->addSelect('s')
            ->leftJoin('d.cardSets', 's')
            ->where('d IN (:docs)')
            ->setParameter('docs', $docs)
            ->getQuery()
            ->getResult();
    }

    // A new file of a project, its slug made from the project and the title and kept unique by a number
    public function newFile(Project $project, string $title): Doc
    {
        $base = mb_substr($project->getSlug() . '-' . new AsciiSlugger()->slug($title)->lower()->toString(), 0, 90);
        $slug = $base;
        for ($number = 2; null !== $this->findOneBy(['slug' => $slug]); ++$number) {
            $slug = $base . '-' . $number;
        }
        $doc = new Doc($slug, mb_substr($title, 0, 200))->setProject($project);
        $this->getEntityManager()->persist($doc);

        return $doc;
    }
}
