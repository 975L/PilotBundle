<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests;

use PHPUnit\Framework\TestCase;

// The lines of a card take their pictures while they are added and are moved by their handle
class CardLinesFormTest extends TestCase
{
    // The forms adding a step and a feedback both send their pictures, pasted, dropped or chosen by their button
    public function testBothAddingFormsTakePictures(): void
    {
        $card = $this->template('card');

        foreach (['stepadd', 'feedbackadd'] as $gesture) {
            $this->assertSame(1, preg_match("/<form [^\n]*gesture: '" . $gesture . "'.*?<\/form>/s", $card, $form));
            $this->assertStringContainsString('enctype="multipart/form-data"', $form[0]);
            $this->assertStringContainsString('data-controller="pilot-paste-image"', $form[0]);
            $this->assertStringContainsString('paste->pilot-paste-image#paste', $form[0]);
            $this->assertStringContainsString('_line_image_add.html.twig', $form[0]);
        }
        $this->assertStringContainsString('name="image[]" multiple', $this->template('_line_image_add'));
    }

    // A feedback carries its index and a handle, the form making it a step left out on a card following a template or while the line waits to be accepted; steps and feedback share the handle the drag looks for
    public function testFeedbackIsMovedByItsHandle(): void
    {
        $feedback = $this->template('_feedback');

        $this->assertStringContainsString('{% set to_step = card.takesStepsByHand and not unaccepted %}', $feedback);
        $this->assertStringContainsString("gesture: 'feedbackorder'", $this->template('card'));
        $this->assertStringContainsString('data-pilot-to-step-target="item" data-index="{{ index }}"', $feedback);
        $this->assertMatchesRegularExpression("/pilot-step-handle.*\{% if to_step %\}\s*<form [^\n]*gesture: 'tostep'/s", $feedback);
        $this->assertStringContainsString('pilot-step-handle', $this->template('_step'));
        $this->assertStringContainsString('querySelector(".pilot-step-handle")', (string) file_get_contents(__DIR__ . '/../assets/js/pilot-step-sort.js'));
    }

    // The source of one of the card's templates
    private function template(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../templates/pilot/' . $name . '.html.twig');
    }
}
