<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Entity;

use c975L\PilotBundle\Service\NumberGenerator;
use Doctrine\ORM\Mapping as ORM;

// A number given to a card or a reference, both taking the next one of this single sequence (NumberGenerator), none given twice even once its card is deleted
#[ORM\Entity]
#[ORM\Table(name: NumberGenerator::TABLE)]
class Number
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        private int $id,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    // The number in the words, typed alone, after a # or as a page copies it ("Card no. 1772", "Reference no. 2100", "1772.12" for one of a card's lines), 0 when they name none
    public static function in(string $words): int
    {
        return 1 === preg_match('/^(?:(?:\p{L}+\s+)?(?:#|no?\.?[°º]?)\s*)?(\d{1,9})(?:\.\d+)?$/iu', trim($words), $match) ? (int) $match[1] : 0;
    }
}
