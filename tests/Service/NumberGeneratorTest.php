<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Service;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Number;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Service\NumberGenerator;
use c975L\PilotBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Cards and references take their numbers from one sequence, so that a number names a single thing
class NumberGeneratorTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create(true);
    }

    // Cards and references persisted together each take the next number, the one of a deleted card never given again
    public function testOneSequenceForCardsAndReferences(): void
    {
        $project = new Project('catalog', 'Catalog');
        $entities = [new Card($project, 'item-1'), new Doc('file-1', 'File 1'), new Card($project, 'item-2')];
        $this->entityManager->persist($project);
        array_map($this->entityManager->persist(...), $entities);
        $this->entityManager->flush();
        $this->assertSame([1, 2, 3], array_map(static fn (Card | Doc $entity): ?int => $entity->getId(), $entities));

        $this->entityManager->remove($entities[2]);
        $this->entityManager->flush();
        $this->assertSame(4, new NumberGenerator()->generateId($this->entityManager, null));
    }

    // The first number follows the cards and references written before the sequence existed
    public function testFollowsTheNumbersOlderThanTheSequence(): void
    {
        $this->entityManager->getConnection()->insert('pilot_doc', ['id' => 40, 'slug' => 'file-1', 'title' => 'File 1', 'kind' => 'file', 'updatedAt' => '2026-12-25 10:00:00']);

        $this->assertSame(41, new NumberGenerator()->generateId($this->entityManager, null));
    }

    // A number another request took meanwhile is left to it, the next free one taken, and the search given up after a while
    public function testTakesTheNextOneWhenJustTaken(): void
    {
        $late = new class extends NumberGenerator {
            // What was read before the other requests took their numbers
            protected function last(EntityManagerInterface $em): int
            {
                return 0;
            }
        };
        foreach (range(1, 19) as $number) {
            $this->entityManager->getConnection()->insert(NumberGenerator::TABLE, ['id' => $number]);
        }
        $this->assertSame(20, $late->generateId($this->entityManager, null));

        $this->expectException(UniqueConstraintViolationException::class);
        $late->generateId($this->entityManager, null);
    }

    // The number read in what is typed or copied from a page
    #[DataProvider('words')]
    public function testNumberInWords(int $number, string $words): void
    {
        $this->assertSame($number, Number::in($words));
    }

    /** @return iterable<string, array{int, string}> */
    public static function words(): iterable
    {
        yield 'alone' => [2100, '2100'];
        yield 'hash' => [2100, ' #2100 '];
        yield 'card' => [1772, 'Card no. 1772'];
        yield 'reference' => [2100, 'Référence n° 2100'];
        yield 'spanish' => [2100, 'Referencia n.º 2100'];
        yield 'line' => [1772, '1772.12'];
        yield 'words' => [0, 'version 2100'];
        yield 'slug' => [0, 'catalog-2100'];
    }
}
