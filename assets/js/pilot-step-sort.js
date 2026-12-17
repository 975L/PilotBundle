/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
import { addSortGesture } from "@c975l/ui-bundle/pointer-sort.js";
import PilotListSort from "./pilot-list-sort.js";

// Orders a card's steps by dragging them, within their group or into another list of the card, taking its group, by their handle with the mouse, anywhere on the line with a finger held still on it, saved on the drop then read again, the indices the other forms carry having moved: in its dialog the card alone, its own page reloaded
export default class extends PilotListSort {
    // The list the step leaves kept beside the step it was before, to put it back or tell a move
    pickUp(item) {
        super.pickUp(item);
        this.originList = item.parentNode;
    }

    // A step goes beside the shown step nearest the pointer, before it above its middle, after it below, in whichever list holds it
    moveTo(dragged, y) {
        const near = this.nearest(dragged, y);
        if (!near) return;
        const box = near.getBoundingClientRect();
        near.parentNode.insertBefore(dragged, y < box.top + box.height / 2 ? near : near.nextElementSibling);
    }

    // The shown step whose middle is nearest the pointer, those of a folded group or a folded run of ticked steps left out
    nearest(dragged, y) {
        let best = null;
        let distance = Infinity;
        this.itemTargets.forEach((item) => {
            const box = item.getBoundingClientRect();
            const gap = Math.abs(y - (box.top + box.height / 2));
            if (item !== dragged && box.height > 0 && gap < distance) {
                best = item;
                distance = gap;
            }
        });

        return best;
    }

    // A step put back where it was picked up, in the same list, saves nothing
    drop(item) {
        item.classList.remove("pilot-faded");
        if (item.parentNode !== this.originList || item.nextElementSibling !== this.origin) this.save();
    }

    revert(item) {
        item.classList.remove("pilot-faded");
        this.originList.insertBefore(item, this.origin);
    }

    // Each step grabbed by its handle with the mouse, its text and buttons keeping their own click; by a finger held still on its line, a finger lifted where it was copying it instead (pilot-hold-copy.js)
    itemTargetConnected(item) {
        const handle = item.querySelector("[data-pilot-step-sort-handle]");
        if (!handle) return;

        addSortGesture(handle, this.gesture(item));
        addSortGesture(item, { ...this.gesture(item), hold: true, mouse: false, ignore: "input, textarea, button, a, .pilot-step-tools" });
    }

    // The indices in their new order, each with the group of the list it lies in, sent with the card's gesture token
    save() {
        const body = new FormData();
        body.append("_token", this.tokenValue);
        this.itemTargets.forEach((item) => {
            body.append("order[]", item.dataset.index);
            body.append("group[]", item.closest("[data-pilot-step-group]")?.dataset.pilotStepGroup ?? "");
        });
        fetch(this.urlValue, { method: "POST", headers: { "X-Pilot-Dialog": "1" }, body })
            .then((response) => (response.ok ? this.reread() : this.failed()))
            .catch(() => this.failed());
    }

    // The new order shown: the card read again by its dialog, which stays open, or the page reloaded
    reread() {
        const dialog = this.element.closest("dialog");
        if (dialog) dialog.dispatchEvent(new CustomEvent("pilot:reread"));
        else window.location.reload();
    }
}
