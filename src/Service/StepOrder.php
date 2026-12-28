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
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Repository\CardRepository;
use Psr\Clock\ClockInterface;

// Keeps a checklist template and its open cards in step: the template alone orders the steps of the cards following it, a template saved lays its steps on its cards, each keeping its ticks and its own steps
class StepOrder
{
    public function __construct(
        private readonly CardRepository $cardRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    // Puts the card's steps in the given order of their current indices, each taking the group given beside it when groups are given; a card following a checklist template keeps the template's order, changed on the template only
    /**
     * @param list<int>    $order
     * @param list<string> $groups
     */
    public function reorder(Card $card, array $order, array $groups = []): Card
    {
        return self::templated($card) ? $card : $card->reorderSteps($order, $groups);
    }

    // Moves a step one place up, like any new order; a step and a feedback never swap
    public function up(Card $card, int $index): Card
    {
        $order = array_keys($card->getChecklist());
        if ($index < 1 || !isset($order[$index]) || $card->isFeedback($index) !== $card->isFeedback($index - 1)) {
            return $card;
        }
        [$order[$index - 1], $order[$index]] = [$order[$index], $order[$index - 1]];

        return $this->reorder($card, $order);
    }

    // After a rewrite that only moved the steps around (its runs already following their step), a card following a checklist template gets the template's order back; any other rewrite stays the card's own
    /** @param list<array{t: string, action?: string}> $before */
    public function follow(Card $card, array $before): Card
    {
        $after = self::keys($card->getChecklist());
        $previous = self::keys($before);
        $sorted = $after;
        sort($sorted);
        $known = $previous;
        sort($known);

        return $after === $previous || $sorted !== $known || !self::templated($card) ? $card : $card->reorderSteps(self::order($after, $previous));
    }

    // Whether the card follows a checklist template, which alone sets the order of its steps
    private static function templated(Card $card): bool
    {
        return null !== $card->getTemplate();
    }

    // A checklist template saved: each open card takes its steps in the template's order, gains the steps added, those it shares keeping their ticks, loses the ones removed and a second copy of one it lays unless ticked, its own steps kept after; the screenshots of the steps lost given back, for the caller to remove once written
    /**
     * @param list<array{title: string, action?: string, params?: array<string, string>, after?: list<int>, group?: string, cost?: array{credit: string, amount: int}}> $previous
     *
     * @return list<string>
     */
    public function fromTemplate(PlanTemplate $template, array $previous): array
    {
        $steps = $template->getSteps();
        $current = array_map(self::templateKey(...), $steps);
        $before = array_map(self::templateKey(...), $previous);
        $dropped = [];
        foreach ($this->cardRepository->findOpenOfTemplate($template) as $card) {
            $images = $card->getFeedbackImages();
            $this->relay($card, $steps, $current, $before, $previous);
            $dropped = [...$dropped, ...array_diff($images, $card->getFeedbackImages())];
        }

        return $dropped;
    }

    // A card following a checklist template given its steps as they are now, those added while it was closed included; one the template lost meanwhile stays as the card's own
    public function refresh(Card $card): Card
    {
        $steps = $card->getTemplate()?->getSteps() ?? [];
        if ([] !== $steps) {
            $keys = array_map(self::templateKey(...), $steps);
            $this->relay($card, $steps, $keys, $keys, $steps);
        }

        return $card;
    }

    // One card laid again after its template: shared steps as they were, one naming an action or whose text was changed in place on the template under its template step's title, in their template step's group and spending its cost (a title holding {variables} known by the text that fills it), new ones filled with the values the card's steps already give, or the card's title on a card laid outside any plan
    /**
     * @param list<array{title: string, action?: string, params?: array<string, string>, after?: list<int>, group?: string, cost?: array{credit: string, amount: int}}> $steps
     * @param list<string>                                                                                                                                              $current
     * @param list<string>                                                                                                                                              $before
     * @param list<array{title: string, action?: string, group?: string}>                                                                                               $previous
     */
    private function relay(Card $card, array $steps, array $current, array $before, array $previous): void
    {
        $own = $card->getChecklist();
        $keys = self::keys($own);
        $current = self::filled($current, $keys);
        $was = self::filled($before, $keys);
        $removed = array_diff($was, $current);
        $values = [...self::captured($previous, $was), ...array_merge([], ...array_map(static fn (array $step): array => $step['params'] ?? [], $own))];
        $title = null === $card->getPlan() ? $card->getTitle() : null;
        $free = $keys;
        $laid = [];
        $from = [];
        foreach ($steps as $position => $step) {
            $index = self::take($free, $current[$position]);
            $renamed = null === $index ? self::renamed($free, $removed, $was[$position] ?? null, $previous[$position] ?? null, $step) : null;
            $index ??= $renamed;
            $from[] = $index;
            $laid[] = self::costed(self::grouped(null === $index ? self::fresh($step, $values, $title) : self::retitled($own[$index], $step, $values, null !== $renamed), $step), $step);
        }
        foreach ($free as $index => $key) {
            if ((!\in_array($key, $removed, true) && !\in_array($key, $current, true)) || ($own[$index]['done'] ?? false)) {
                $from[] = $index;
                $laid[] = $own[$index];
            }
        }
        $card->restep(self::linkAfter($laid, $steps), $from, $this->clock->now());
    }

    // The template's "after" (numbers of its steps) laid on a card's steps, aligned with the template's first, as the keys of the steps they name; a step without it waits for the step before
    /**
     * @param list<array{t: string, action?: string, after?: list<string>}> $laid
     * @param list<array{after?: list<int>}>                                $steps
     *
     * @return list<array{t: string, action?: string, after?: list<string>}>
     */
    public static function linkAfter(array $laid, array $steps): array
    {
        foreach ($steps as $position => $step) {
            unset($laid[$position]['after']);
            if (isset($step['after'])) {
                $named = array_filter($step['after'], static fn (int $number): bool => $number >= 1 && $number <= \count($steps) && $number - 1 !== $position);
                $laid[$position]['after'] = array_values(array_map(static fn (int $number): string => Card::stepKey($laid[$number - 1]), $named));
            }
        }

        return $laid;
    }

    // A card's step spending what its template step costs, as an estimate; a template step without a cost leaves the card's own
    /**
     * @param array{t: string, cost?: array{credit: string, amount: int, guess?: bool}} $item
     * @param array{cost?: array{credit: string, amount: int}}                          $step
     *
     * @return array{t: string, cost?: array{credit: string, amount: int, guess?: bool}}
     */
    public static function costed(array $item, array $step): array
    {
        if (isset($step['cost'])) {
            $item['cost'] = ['credit' => $step['cost']['credit'], 'amount' => $step['cost']['amount'], 'guess' => true];
        }

        return $item;
    }

    // A card's step in the group its template step names, out of any when it names none
    /**
     * @param array{t: string, g?: string} $item
     * @param array{group?: string}        $step
     *
     * @return array{t: string, g?: string}
     */
    public static function grouped(array $item, array $step): array
    {
        unset($item['g']);
        if ('' !== ($step['group'] ?? '')) {
            $item['g'] = $step['group'];
        }

        return $item;
    }

    // A shared step known by its action, or whose text was changed in place on the template, taking the title its template step now gives, filled with its own values first, then those of the card's steps; a step known by its text, or whose new title keeps a {variable} unfilled, keeps its own
    /**
     * @param array{t: string, action?: string, params?: array<string, string>} $item
     * @param array{title: string, action?: string}                             $step
     * @param array<string, string>                                             $values
     *
     * @return array{t: string, action?: string, params?: array<string, string>}
     */
    private static function retitled(array $item, array $step, array $values, bool $renamed = false): array
    {
        $title = self::fresh($step, [...$values, ...$item['params'] ?? []])['t'];
        if (('' !== ($item['action'] ?? '') || $renamed) && 1 !== preg_match('/\{\w+\}/', $title)) {
            $item['t'] = $title;
        }

        return $item;
    }

    // Index of the card step the template step at the same place named before, when that one left the template and both are text steps of the same group: a step whose text was changed on the template, taken with its tick; null otherwise
    /**
     * @param array<int, string>                          $free
     * @param array<int, string>                          $removed
     * @param array{action?: string, group?: string}|null $old
     * @param array{action?: string, group?: string}      $step
     */
    private static function renamed(array &$free, array $removed, ?string $was, ?array $old, array $step): ?int
    {
        if (null === $was || null === $old || !\in_array($was, $removed, true) || '' !== ($old['action'] ?? '') . ($step['action'] ?? '') || ($old['group'] ?? '') !== ($step['group'] ?? '')) {
            return null;
        }

        return self::take($free, $was);
    }

    // Values of the {variables} the card's steps gave in their text, read against the titles of the template steps they were laid from; a {variable} no group can be named after is read as plain text
    /**
     * @param list<array{title: string}> $previous
     * @param list<string>               $was
     *
     * @return array<string, string>
     */
    private static function captured(array $previous, array $was): array
    {
        $values = [];
        foreach ($previous as $position => $step) {
            $key = $was[$position] ?? '';
            $pattern = '/^' . preg_replace('/\\\\\{([^\W\d]\w{0,31})\\\\\}/', '(?<$1>.+?)', preg_quote($step['title'], '/')) . '$/Jsu';
            if (str_starts_with($key, 'text:') && str_contains($step['title'], '{') && 1 === preg_match($pattern, substr($key, 5), $match)) {
                $values = [...array_filter($match, is_string(...), \ARRAY_FILTER_USE_KEY), ...$values];
            }
        }

        return $values;
    }

    // Index of the first step of the given key not taken yet, taken from now on, null when none is left
    /** @param array<int, string> $free */
    public static function take(array &$free, string $key): ?int
    {
        $index = array_search($key, $free, true);
        if (false === $index) {
            return null;
        }
        unset($free[$index]);

        return $index;
    }

    // A step the template added, its {variables} filled with the values the card's steps already give, else with the fallback given, else left as they are
    /**
     * @param array{title: string, action?: string, params?: array<string, string>} $step
     * @param array<string, string>                                                 $values
     *
     * @return array{t: string, action?: string, params?: array<string, string>}
     */
    private static function fresh(array $step, array $values, ?string $fallback = null): array
    {
        $fill = static fn (string $text): string => (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $match): string => $values[$match[1]] ?? $fallback ?? $match[0], $text);
        $item = ['t' => $fill($step['title'])];
        if (null !== ($step['action'] ?? null) && '' !== $step['action']) {
            $item['action'] = $step['action'];
            $item['params'] = array_map($fill, $step['params'] ?? []);
        }

        return $item;
    }

    // The template's keys as a card names them: one whose title holds {variables} known by the first card step it fits, an exact key kept as it is, each card step taken once
    /**
     * @param list<string> $templateKeys
     * @param list<string> $cardKeys
     *
     * @return list<string>
     */
    private static function filled(array $templateKeys, array $cardKeys): array
    {
        $free = array_diff($cardKeys, $templateKeys);
        $filled = [];
        foreach ($templateKeys as $key) {
            $filled[] = self::fitting($key, $free) ?? $key;
        }

        return $filled;
    }

    // The first free card key a template key holding {variables}, or naming an action without values, fits, taken from now on; null when it holds none or none fits
    /** @param array<int, string> $free */
    private static function fitting(string $key, array &$free): ?string
    {
        if (1 !== preg_match('/\{\w+\}/', $key) && !Card::keyWithValues($key, $key . '?')) {
            return null;
        }
        foreach ($free as $index => $candidate) {
            if (Card::keyFits($key, $candidate)) {
                unset($free[$index]);

                return $candidate;
            }
        }

        return null;
    }

    // Key of a template's step
    /** @param array{title: string, action?: string, params?: array<string, string>} $step */
    private static function templateKey(array $step): string
    {
        return Card::stepKey(['t' => $step['title'], 'action' => $step['action'] ?? '', 'params' => $step['params'] ?? []]);
    }

    // Keys of a card's steps
    /**
     * @param list<array{t: string, action?: string, params?: array<string, string>}> $steps
     *
     * @return list<string>
     */
    private static function keys(array $steps): array
    {
        return array_map(Card::stepKey(...), $steps);
    }

    // Indices of the given keys put in the order of the reference ones, those the reference lacks kept after, in their own order
    /**
     * @param list<string> $keys
     * @param list<string> $reference
     *
     * @return list<int>
     */
    private static function order(array $keys, array $reference): array
    {
        $rank = array_flip($reference);
        $indices = array_keys($keys);
        usort($indices, static fn (int $a, int $b): int => [$rank[$keys[$a]] ?? \PHP_INT_MAX, $a] <=> [$rank[$keys[$b]] ?? \PHP_INT_MAX, $b]);

        return $indices;
    }
}
