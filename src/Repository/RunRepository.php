<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Repository;

use c975L\PilotBundle\Entity\Machine;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Security\PilotScope;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Run>
 */
class RunRepository extends ServiceEntityRepository
{
    // Days the steps run by a machine stay listed once finished
    public const int FINISHED_DAYS = 7;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Run::class);
    }

    // Runs waiting in the queue or held by a machine, of one project or all, on the cards the account sees: those held first, then the queue in the order the machines take it
    /** @return list<Run> */
    public function findActive(PilotScope $scope, ?Project $project = null): array
    {
        $builder = $this->createQueryBuilder('r')
            ->addSelect('c')
            ->addSelect('CASE WHEN r.status = :held THEN 0 ELSE 1 END AS HIDDEN waiting')
            ->join('r.card', 'c')
            ->where('r.status IN (:active)')
            ->setParameter('active', [RunStatus::Queued, RunStatus::Claimed])
            ->setParameter('held', RunStatus::Claimed)
            ->orderBy('waiting', \SortDirection::Ascending)
            ->addOrderBy('r.priority', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Ascending);
        if (null !== $project) {
            $builder->andWhere('c.project = :project')->setParameter('project', $project);
        }

        return $scope->restrictCards($builder)->getQuery()->getResult();
    }

    // Runs finished by a machine over the last days, done, failed or blocked, of one project or all, on the cards the account sees, the latest first; a run withdrawn left out
    /** @return list<Run> */
    public function findFinished(PilotScope $scope, \DateTimeImmutable $now, ?Project $project = null): array
    {
        $builder = $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.card', 'c')
            ->where('r.status IN (:finished)')
            ->andWhere('r.finishedAt >= :since')
            ->setParameter('finished', [RunStatus::Done, RunStatus::Failed, RunStatus::Blocked])
            ->setParameter('since', $now->modify('-' . self::FINISHED_DAYS . ' days'))
            ->orderBy('r.finishedAt', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Descending);
        if (null !== $project) {
            $builder->andWhere('c.project = :project')->setParameter('project', $project);
        }

        return $scope->restrictCards($builder)->getQuery()->getResult();
    }

    // Claimed runs whose lease ended before now
    /** @return list<Run> */
    public function findExpired(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :claimed')
            ->andWhere('r.leaseUntil < :now')
            ->setParameter('claimed', RunStatus::Claimed)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    // Queued run ids, the highest ranked then the oldest, whose action the machine declared, of the spaces it serves, candidates for a claim: one run of a card at a time, the next one waiting until the one taken and those queued before it are gone
    /**
     * @param list<string> $actions
     * @param list<int>    $projects spaces the machine serves, empty for every space
     *
     * @return list<int>
     */
    public function queuedIds(array $actions, array $projects = [], int $limit = 5): array
    {
        if ([] === $actions) {
            return [];
        }
        $before = $this->createQueryBuilder('o')
            ->select('1')
            ->where('o.card = r.card')
            ->andWhere('o.status = :claimed OR (o.status = :queued AND o.id < r.id)');

        $builder = $this->createQueryBuilder('r')
            ->select('r.id')
            ->join('r.card', 'c')
            ->where('r.status = :queued')
            ->andWhere('r.action IN (:actions)')
            ->andWhere('NOT EXISTS (' . $before->getDQL() . ')')
            ->setParameter('queued', RunStatus::Queued)
            ->setParameter('claimed', RunStatus::Claimed)
            ->setParameter('actions', $actions)
            ->orderBy('r.priority', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Ascending)
            ->setMaxResults($limit);
        if ([] !== $projects) {
            $builder->andWhere('IDENTITY(c.project) IN (:projects)')->setParameter('projects', $projects);
        }

        return array_map(intval(...), $builder->getQuery()->getSingleColumnResult());
    }

    // Takes a queued run for a machine in one statement, false when another machine was faster
    public function take(int $id, Machine $machine, \DateTimeImmutable $now): bool
    {
        return 1 === $this->createQueryBuilder('r')
            ->update()
            ->set('r.status', ':claimed')
            ->set('r.machine', ':machine')
            ->set('r.leaseUntil', ':lease')
            ->set('r.progress', 0)
            ->where('r.id = :id')
            ->andWhere('r.status = :queued')
            ->setParameter('claimed', RunStatus::Claimed)
            ->setParameter('machine', $machine)
            ->setParameter('lease', $now->modify('+' . Run::LEASE_SECONDS . ' seconds'))
            ->setParameter('id', $id)
            ->setParameter('queued', RunStatus::Queued)
            ->getQuery()
            ->execute();
    }

    // How long the action usually lasts, in seconds: the median of its last runs a machine did, null before any; a run recorded without a machine (files found again) has no duration
    public function typicalSeconds(string $action, int $last = 7): ?int
    {
        $runs = $this->createQueryBuilder('r')
            ->where('r.action = :action')
            ->andWhere('r.status = :done')
            ->andWhere('r.finishedAt IS NOT NULL')
            ->andWhere('r.machine IS NOT NULL')
            ->setParameter('action', $action)
            ->setParameter('done', RunStatus::Done)
            ->orderBy('r.id', \SortDirection::Descending)
            ->setMaxResults($last)
            ->getQuery()
            ->getResult();
        $seconds = array_map(static fn (Run $run): int => (int) $run->getFinishedAt()?->getTimestamp() - $run->getStartedAt()->getTimestamp(), $runs);
        sort($seconds);

        return [] === $seconds ? null : max(1, $seconds[intdiv(\count($seconds), 2)]);
    }
}
