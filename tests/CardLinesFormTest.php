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
use Twig\Environment;
use Twig\Loader\ArrayLoader;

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

    // The cross taking a screenshot off shows only to whoever may edit the card, the button adding one staying for a guest
    public function testScreenshotIsTakenOffByWhoeverEditsOnly(): void
    {
        $images = $this->template('_line_images');

        $this->assertSame(1, preg_match('/\{% if can\.edit %\}(.*?)\{% endif %\}/s', $images, $guarded));
        $this->assertStringContainsString('name="remove"', $guarded[1]);
        $this->assertStringNotContainsString('name="image[]"', $guarded[1]);
        $this->assertSame(1, substr_count($images, 'name="remove"'));
    }

    // Feedback carries index and handle, no make-step on templated cards or unaccepted lines, shared drag handle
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

    // The feedback's action stays to choose on a card already run, the last one selected, or taken up again under its step's name when it is not offered
    public function testFeedbackActionIsChosenAfterARun(): void
    {
        $card = $this->template('card');

        $this->assertSame(1, preg_match('/\{% if feedback_actions is not empty %\}.*?<select name="action".*?<\/select>/s', $card, $select));
        $select = strstr($select[0], '<select');
        $twig = new Environment(new ArrayLoader(['select' => str_replace("|trans({}, 'pilot')", '', '{% set last_run = card.feedbackRun %}' . $select)]), ['strict_variables' => true]);
        $actions = ['study' => 'Study', 'work' => 'Work'];
        $checklist = [['t' => 'Page 12']];

        $this->assertStringNotContainsString('selected', $twig->render('select', ['feedback_actions' => $actions, 'card' => ['feedbackRun' => null, 'checklist' => $checklist]]));
        $this->assertStringContainsString('<option value="study" selected>', $twig->render('select', ['feedback_actions' => $actions, 'card' => ['feedbackRun' => ['action' => 'study', 'step' => 0], 'checklist' => $checklist]]));
        $this->assertStringContainsString('<option value="">Page 12</option>', $twig->render('select', ['feedback_actions' => $actions, 'card' => ['feedbackRun' => ['action' => 'build', 'step' => 0], 'checklist' => $checklist]]));
    }

    // The source of one of the card's templates
    private function template(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../templates/pilot/' . $name . '.html.twig');
    }
}
