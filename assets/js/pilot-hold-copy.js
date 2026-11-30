/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
import { Controller } from "@hotwired/stimulus";

// Time a finger stays on a line before it is copied
const HOLD = 600;

// Copies the text of a step or a feedback (data-pilot-hold-copy) to the clipboard by a long press of the finger, the line turning green or red for a moment to tell whether it worked
export default class extends Controller {
    connect() {
        this.onStart = (event) => this.start(event);
        this.onStop = () => this.stop();
        this.onMenu = (event) => { if (event.target.closest("[data-pilot-hold-copy]")) event.preventDefault(); };
        this.element.addEventListener("touchstart", this.onStart, { passive: true });
        for (const name of ["touchend", "touchmove", "touchcancel"]) this.element.addEventListener(name, this.onStop, { passive: true });
        // The browser's own menu of a long press, which would cover the line, left out on it
        this.element.addEventListener("contextmenu", this.onMenu);
    }

    disconnect() {
        this.stop();
        this.element.removeEventListener("touchstart", this.onStart);
        for (const name of ["touchend", "touchmove", "touchcancel"]) this.element.removeEventListener(name, this.onStop);
        this.element.removeEventListener("contextmenu", this.onMenu);
    }

    // A finger put on a line's text starts the count
    start(event) {
        const line = 1 === event.touches.length ? event.target.closest("[data-pilot-hold-copy]") : null;
        if (!line) return;

        this.timer = setTimeout(() => this.copy(line), HOLD);
    }

    // Lifted or moved before the time, nothing is copied
    stop() {
        clearTimeout(this.timer);
        this.timer = null;
    }

    copy(line) {
        this.timer = null;
        navigator.clipboard.writeText(line.textContent.trim()).then(() => this.flash(line, "pilot-copied"), () => this.flash(line, "pilot-copy-failed"));
    }

    flash(line, state) {
        line.classList.add(state);
        setTimeout(() => { line.classList.remove(state); }, 1500);
    }
}
