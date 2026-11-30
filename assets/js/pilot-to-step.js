/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
import { Controller } from "@hotwired/stimulus";
import { addSortGesture } from "@c975l/ui-bundle/pointer-sort.js";

// Makes a feedback a step by dragging it onto the card's steps, by its handle with the mouse, anywhere on the line with a finger held still on it: the steps lit while it is over them, its form sent on the drop
export default class extends Controller {
    static targets = ["steps", "line", "form"];

    lineTargetConnected(line) {
        const handle = line.querySelector("[data-pilot-to-step-handle]");
        if (!handle) return;

        const gesture = {
            item: line,
            onStart: () => line.classList.add("pilot-faded"),
            onMove: (_line, x, y) => this.over(x, y),
            onDrop: () => this.drop(line),
            onCancel: () => this.reset(line),
        };
        addSortGesture(handle, gesture);
        addSortGesture(line, { ...gesture, hold: true, mouse: false, ignore: "input, textarea, button, a, .pilot-step-tools" });
    }

    // The steps lit while the pointer is over them
    over(x, y) {
        if (!this.hasStepsTarget) return;

        const box = this.stepsTarget.getBoundingClientRect();
        this.inside = x >= box.left && x <= box.right && y >= box.top && y <= box.bottom;
        this.stepsTarget.classList.toggle("pilot-drop-over", this.inside);
    }

    // Dropped on the steps, the line's form is sent, the card's dialog reading the card again; elsewhere nothing changes
    drop(line) {
        const inside = this.inside;
        this.reset(line);
        if (inside) line.querySelector("[data-pilot-to-step-target='form']")?.requestSubmit();
    }

    reset(line) {
        this.inside = false;
        line.classList.remove("pilot-faded");
        if (this.hasStepsTarget) this.stepsTarget.classList.remove("pilot-drop-over");
    }
}
