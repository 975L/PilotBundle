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
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Enum\CardStatus;
use c975L\PilotBundle\Security\PilotScope;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Card>
 */
class CardRepository extends ServiceEntityRepository
{
    // The day a card comes up on, as Card::getPlannedDay() reads it: its own, or its nearest open step's when sooner
    private const string PLANNED = 'CASE WHEN c.stepDue IS NOT NULL AND (c.due IS NULL OR c.stepDue < c.due) THEN c.stepDue ELSE c.due END';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

    // Open cards dated up to a day, every project, the oldest date first, with their project in one query; a card comes up on its own day or on its nearest open step's when sooner
    /**
     * @return list<Card>
     */
    public function findDatedUntil(\DateTimeImmutable $last, PilotScope $scope): array
    {
        return $this->dated($scope)
            ->andWhere(self::PLANNED . ' <= :last')
            ->setParameter('last', $last->format('Y-m-d'))
            ->getQuery()
            ->getResult();
    }

    // Open dated cards after a day, the ones « Plus tard » folds
    /** @return list<Card> */
    public function findDatedAfter(\DateTimeImmutable $first, PilotScope $scope): array
    {
        return $this->dated($scope)
            ->andWhere(self::PLANNED . ' > :first')
            ->setParameter('first', $first->format('Y-m-d'))
            ->getQuery()
            ->getResult();
    }

    // Open dated cards with their project, among those the account sees, by date - with their plan, template and collection too, which the dashboard reads of every card
    private function dated(PilotScope $scope): QueryBuilder
    {
        return $scope->restrictCards($this->createQueryBuilder('c'))
            ->addSelect('p', 'datedPlan', 'datedPlanTemplate', 'datedTemplate', 'datedCardSet')
            ->join('c.project', 'p')
            ->leftJoin('c.plan', 'datedPlan')
            ->leftJoin('datedPlan.template', 'datedPlanTemplate')
            ->leftJoin('c.template', 'datedTemplate')
            ->leftJoin('c.cardSet', 'datedCardSet')
            ->andWhere('c.due IS NOT NULL OR c.stepDue IS NOT NULL')
            ->andWhere('c.status NOT IN (:closed)')
            ->setParameter('closed', CardStatus::closedValues())
            ->orderBy(self::PLANNED, \SortDirection::Ascending)
            ->addOrderBy('c.rank', \SortDirection::Ascending)
            ->addOrderBy('c.position', \SortDirection::Ascending);
    }

    // Open cards of a project: the dated ones first by date, then the backlog in its own order
    /**
     * @return list<Card>
     */
    public function findOpen(Project $project, PilotScope $scope): array
    {
        return $scope->restrictCards($this->createQueryBuilder('c'))
            ->andWhere('c.project = :project')
            ->andWhere('c.status NOT IN (:closed)')
            ->setParameter('project', $project)
            ->setParameter('closed', CardStatus::closedValues())
            ->addOrderBy('CASE WHEN c.due IS NULL THEN 1 ELSE 0 END', \SortDirection::Ascending)
            ->addOrderBy('c.due', \SortDirection::Ascending)
            ->addOrderBy('c.rank', \SortDirection::Ascending)
            ->addOrderBy('c.position', \SortDirection::Ascending)
            ->addOrderBy('c.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    // Cards pointing to a reference, its memory: the open ones first, then the closed ones, the latest first
    /**
     * @return list<Card>
     */
    public function findOfDoc(Doc $doc): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.doc = :doc')
            ->setParameter('doc', $doc)
            ->addOrderBy('CASE WHEN c.status IN (:closed) THEN 1 ELSE 0 END', \SortDirection::Ascending)
            ->setParameter('closed', CardStatus::closedValues())
            ->addOrderBy('c.doneAt', \SortDirection::Descending)
            ->addOrderBy('c.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    // Open cards following a template: the card of each of its plans, and those outside any plan laid from it
    /** @return list<Card> */
    public function findOpenOfTemplate(PlanTemplate $template): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.plan', 'p')
            ->where('p.template = :template OR (p.id IS NULL AND c.template = :template)')
            ->andWhere('c.status NOT IN (:closed)')
            ->setParameter('template', $template)
            ->setParameter('closed', CardStatus::closedValues())
            ->getQuery()
            ->getResult();
    }

    // Open cards waiting for an answer, or for a person a step's run asked for, the oldest first
    /**
     * @return list<Card>
     */
    public function findWaiting(PilotScope $scope): array
    {
        return $scope->restrictCards($this->createQueryBuilder('c'))
            ->andWhere('c.waitingOn IS NOT NULL OR c.status = :waiting')
            ->andWhere('c.status NOT IN (:closed)')
            ->setParameter('waiting', CardStatus::Waiting)
            ->setParameter('closed', CardStatus::closedValues())
            ->orderBy('c.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    // Closed cards of a project in one state, done or abandoned, in a collection, or in none when it is null, the latest first
    /**
     * @return list<Card>
     */
    public function findClosed(Project $project, PilotScope $scope, ?CardSet $set, CardStatus $status, int $limit = 1000): array
    {
        $builder = $this->closed($project, $scope, $status)
            ->orderBy('c.doneAt', \SortDirection::Descending)
            ->setMaxResults($limit);
        if (null === $set) {
            $builder->andWhere('c.cardSet IS NULL');
        } else {
            $builder->andWhere('c.cardSet = :set')->setParameter('set', $set);
        }

        return $builder->getQuery()->getResult();
    }

    // Closed cards of a project in one state by collection id, 0 for the ones in none
    /** @return array<int, int> */
    public function countClosed(Project $project, PilotScope $scope, CardStatus $status): array
    {
        $rows = $this->closed($project, $scope, $status)
            ->select('IDENTITY(c.cardSet) AS cardSet, COUNT(c.id) AS cards')
            ->groupBy('c.cardSet')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(static fn (array $row): array => ['set' => (int) $row['cardSet'], 'cards' => (int) $row['cards']], $rows), 'cards', 'set');
    }

    // The cards of a project in one state the account sees
    private function closed(Project $project, PilotScope $scope, CardStatus $status): QueryBuilder
    {
        return $scope->restrictCards($this->createQueryBuilder('c'))
            ->andWhere('c.project = :project')
            ->andWhere('c.status = :status')
            ->setParameter('project', $project)
            ->setParameter('status', $status);
    }

    // Cards whose title or note holds the words, or whose number they are, closed ones included, the one of that number first, then the open ones
    /**
     * @return list<Card>
     */
    public function search(string $words, PilotScope $scope, int $limit = 50): array
    {
        return $scope->restrictCards($this->createQueryBuilder('c'))
            ->addSelect('p')
            ->join('c.project', 'p')
            ->andWhere('c.title LIKE :words OR c.note LIKE :words OR c.id = :number')
            ->setParameter('words', '%' . addcslashes($words, '%_') . '%')
            ->setParameter('number', self::number($words))
            ->addOrderBy('CASE WHEN c.id = :number THEN 0 ELSE 1 END', \SortDirection::Ascending)
            ->addOrderBy('CASE WHEN c.status IN (:closed) THEN 1 ELSE 0 END', \SortDirection::Ascending)
            ->setParameter('closed', CardStatus::closedValues())
            ->addOrderBy('c.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // The card's number in the words, typed alone, after a # or as the page copies it ("Card no. 1772", "1772.12" for one of its lines), 0 when they name none
    private static function number(string $words): int
    {
        return 1 === preg_match('/^(?:(?:\p{L}+\s+)?(?:#|no?\.?[°º]?)\s*)?(\d{1,9})(?:\.\d+)?$/iu', trim($words), $match) ? (int) $match[1] : 0;
    }

    // Cards holding any of the stems in their title, description, steps or feedback, those holding the most first, then the open ones, for Donovan to answer from; the steps read lowercased (their JSON column compares bytes), a stem also looked for as that JSON writes it, its accents escaped
    /**
     * @param list<string> $stems
     *
     * @return list<Card>
     */
    public function findHolding(array $stems, PilotScope $scope, int $limit = 40): array
    {
        if ([] === $stems) {
            return [];
        }

        $builder = $scope->restrictCards($this->createQueryBuilder('c'))
            ->addSelect('p')
            ->join('c.project', 'p');
        $holding = [];
        foreach ($stems as $index => $stem) {
            $holding[] = sprintf('c.title LIKE :stem%1$d OR c.note LIKE :stem%1$d OR LOWER(c.checklist) LIKE :stem%1$d OR LOWER(c.checklist) LIKE :json%1$d', $index);
            $builder->setParameter('stem' . $index, '%' . addcslashes($stem, '%_\\') . '%')
                ->setParameter('json' . $index, '%' . addcslashes(mb_strtolower(trim((string) json_encode($stem), '"')), '%_\\') . '%');
        }

        return $builder->addSelect('(' . implode(' + ', array_map(static fn (string $one): string => 'CASE WHEN ' . $one . ' THEN 1 ELSE 0 END', $holding)) . ') AS HIDDEN hits')
            ->andWhere('(' . implode(') OR (', $holding) . ')')
            ->orderBy('hits', \SortDirection::Descending)
            ->addOrderBy('CASE WHEN c.status IN (:closed) THEN 1 ELSE 0 END', \SortDirection::Ascending)
            ->setParameter('closed', CardStatus::closedValues())
            ->addOrderBy('c.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Open cards of every project, by project id
    /** @return array<int, int> */
    public function countOpenByProject(PilotScope $scope): array
    {
        $rows = $scope->restrictCards($this->createQueryBuilder('c'))
            ->select('IDENTITY(c.project) AS project, COUNT(c.id) AS cards')
            ->andWhere('c.status NOT IN (:closed)')
            ->setParameter('closed', CardStatus::closedValues())
            ->groupBy('c.project')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(static fn (array $row): array => ['project' => (int) $row['project'], 'cards' => (int) $row['cards']], $rows), 'cards', 'project');
    }
}
