/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
import { Controller } from "@hotwired/stimulus";
import { HOLD_DELAY } from "@c975l/ui-bundle/pointer-sort.js";

// Pixels a finger may drift while it is held still
const DRIFT = 8;

// Copies the text of a step or a feedback (data-pilot-hold-copy) to the clipboard when a finger held still on it is lifted where it was, the line turning green or red for a moment to tell whether it worked; held then moved, the line is dragged (pointer-sort.js) and nothing is copied
export default class extends Controller {
    connect() {
        this.onStart = (event) => this.start(event);
        this.onMove = (event) => this.move(event);
        this.onEnd = () => this.end();
        this.onStop = () => this.stop();
        this.onMenu = (event) => { if (event.target.closest("[data-pilot-hold-copy]")) event.preventDefault(); };
        this.element.addEventListener("touchstart", this.onStart, { passive: true });
        this.element.addEventListener("touchmove", this.onMove, { passive: true });
        this.element.addEventListener("touchend", this.onEnd, { passive: true });
        this.element.addEventListener("touchcancel", this.onStop, { passive: true });
        // The browser's own menu of a long press, which would cover the line, left out on it
        this.element.addEventListener("contextmenu", this.onMenu);
    }

    disconnect() {
        this.stop();
        this.element.removeEventListener("touchstart", this.onStart);
        this.element.removeEventListener("touchmove", this.onMove);
        this.element.removeEventListener("touchend", this.onEnd);
        this.element.removeEventListener("touchcancel", this.onStop);
        this.element.removeEventListener("contextmenu", this.onMenu);
    }

    // A finger put on a line's text starts the count, the line kept once it was held long enough
    start(event) {
        this.stop();
        const line = 1 === event.touches.length ? event.target.closest("[data-pilot-hold-copy]") : null;
        if (!line) return;

        this.origin = { x: event.touches[0].clientX, y: event.touches[0].clientY };
        this.timer = setTimeout(() => { this.held = line; }, HOLD_DELAY);
    }

    // Moved further than a drift, nothing is copied
    move(event) {
        if (!this.origin) return;

        const touch = event.touches[0];
        if (DRIFT < Math.abs(touch.clientX - this.origin.x) || DRIFT < Math.abs(touch.clientY - this.origin.y)) this.stop();
    }

    // Lifted where it was after the time, the line is copied, the lift being what lets the clipboard be written
    end() {
        const line = this.held;
        this.stop();
        if (line) this.copy(line);
    }

    stop() {
        clearTimeout(this.timer);
        this.timer = null;
        this.held = null;
        this.origin = null;
    }

    copy(line) {
        navigator.clipboard.writeText(line.textContent.trim()).then(() => this.flash(line, "pilot-copied"), () => this.flash(line, "pilot-copy-failed"));
    }

    flash(line, state) {
        line.classList.add(state);
        setTimeout(() => { line.classList.remove(state); }, 1500);
    }
}
