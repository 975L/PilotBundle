<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Mcp;

use c975L\PilotBundle\Entity\CardSet;
use Mcp\Server\Exception\ToolCallException;

// MCP tools given the collections of a space by their names, for its cards and its files
trait CollectionTools
{
    // A collection by its name among those of a space, the names there given back when none matches
    /** @param list<CardSet> $collections */
    private function collection(array $collections, string $name): CardSet
    {
        foreach ($collections as $cardSet) {
            if (0 === strcasecmp($cardSet->getName(), trim($name))) {
                return $cardSet;
            }
        }

        throw new ToolCallException(sprintf('No collection "%s" in this space, only: %s.', $name, implode(', ', array_map(static fn (CardSet $cardSet): string => $cardSet->getName(), $collections))));
    }
}
