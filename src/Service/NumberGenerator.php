<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Service;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\Doc;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Id\AbstractIdGenerator;

// The id of a card or a reference, the next number of the one sequence they share, so that a number names a single thing
class NumberGenerator extends AbstractIdGenerator
{
    public const string TABLE = 'pilot_number';

    // Numbers tried before giving up, others taking them at the same moment
    private const int TRIES = 20;

    // The number after the greatest one given, kept at once in the sequence, the one after it tried when another request just took it
    public function generateId(EntityManagerInterface $em, ?object $entity): int
    {
        $connection = $em->getConnection();
        $number = $this->last($em);
        for ($try = 1;; ++$try) {
            ++$number;
            try {
                $connection->insert(self::TABLE, ['id' => $number]);

                return $number;
            } catch (UniqueConstraintViolationException $exception) {
                if (self::TRIES === $try) {
                    throw $exception;
                }
            }
        }
    }

    // The greatest number given: the sequence's, or a card's or a reference's older than the sequence
    protected function last(EntityManagerInterface $em): int
    {
        $tables = [self::TABLE, ...array_map(static fn (string $class): string => $em->getClassMetadata($class)->getTableName(), [Card::class, Doc::class])];
        $greatest = implode(' UNION ALL ', array_map(static fn (string $table): string => 'SELECT MAX(id) AS id FROM ' . $table, $tables));

        return (int) $em->getConnection()->fetchOne('SELECT MAX(numbers.id) FROM (' . $greatest . ') numbers');
    }
}
