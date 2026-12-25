/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
import PilotStepSort from "./pilot-step-sort.js";

// Orders a card's feedback by dragging it as its steps are, or makes one a step by dropping it on the steps, on a card taking them by hand: the steps lit and the line back in its place while it is over them, its form sent on the drop
export default class extends PilotStepSort {
    static targets = ["steps", "form"];

    // The drag of a line, following the pointer across too, to tell when it is over the steps
    gesture(item) {
        return { ...super.gesture(item), onMove: (dragged, x, y) => this.follow(dragged, x, y) };
    }

    // Over the steps the line waits in its place, elsewhere it goes among the feedback
    follow(dragged, x, y) {
        this.light(this.toStepForm(dragged) && this.overSteps(x, y));
        if (this.inside) this.originList.insertBefore(dragged, this.origin);
        else this.moveTo(dragged, y);
    }

    // Whether the pointer is over the card's steps
    overSteps(x, y) {
        if (!this.hasStepsTarget) return false;
        const box = this.stepsTarget.getBoundingClientRect();

        return x >= box.left && x <= box.right && y >= box.top && y <= box.bottom;
    }

    // The form making a line a step, none on a card following a checklist template
    toStepForm(item) {
        return this.formTargets.find((form) => item.contains(form));
    }

    // The steps lit while a line that can become one is over them
    light(inside) {
        this.inside = Boolean(inside);
        if (this.hasStepsTarget) this.stepsTarget.classList.toggle("pilot-drop-over", this.inside);
    }

    // Dropped on the steps, the line's form is sent, the card's dialog reading the card again; among the feedback its order is saved
    drop(item) {
        const form = this.inside ? this.toStepForm(item) : null;
        this.light(false);
        super.drop(item);
        form?.requestSubmit();
    }

    // A drag given up puts the line back, the steps no longer lit
    revert(item) {
        this.light(false);
        super.revert(item);
    }
}
