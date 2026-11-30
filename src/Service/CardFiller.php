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
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Project;

// A card added to a space, laid with the steps of its collection's checklist template, its {variables} filled with the card's title
class CardFiller
{
    public function __construct(
        private readonly PlanFactory $planFactory,
    ) {
    }

    // One card of the space, in the given collection of it, laid with the collection's template when it has one
    public function card(Project $project, string $title, ?CardSet $cardSet = null): Card
    {
        $cardSet = $cardSet?->getProject() === $project ? $cardSet : null;
        $card = new Card($project, mb_substr($title, 0, 500))->setCardSet($cardSet);
        $template = $cardSet?->getTemplate();
        if (null === $template) {
            return $card;
        }

        return $card->follow($template)->setChecklist($this->planFactory->steps($template, array_fill_keys($this->planFactory->variables($template), $card->getTitle())));
    }
}
