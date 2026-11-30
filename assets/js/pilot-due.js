/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
import { Controller } from "@hotwired/stimulus";

// Opens the browser's calendar of a card's day from its icon, the day picked being saved at once by its autosubmit field
export default class extends Controller {
    static targets = ["input"];

    // The calendar shown where the browser offers one, the field focused otherwise
    pick(event) {
        event.stopPropagation();
        try {
            this.inputTarget.showPicker();
        } catch {
            this.inputTarget.focus();
        }
    }
}
