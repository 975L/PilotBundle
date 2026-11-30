<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Fixtures;

// A checklist's lines without the number each one is given, for the tests about something else
final class Lines
{
    // The lines, keys kept, each one's or the single line's number taken off
    /**
     * @param array<int, array<string, mixed>>|array<string, mixed> $lines
     *
     * @return array<int, array<string, mixed>>|array<string, mixed>
     */
    public static function bare(array $lines): array
    {
        if (\array_key_exists('t', $lines)) {
            unset($lines['n']);

            return $lines;
        }

        return array_map(static function (array $line): array {
            unset($line['n']);

            return $line;
        }, $lines);
    }
}
