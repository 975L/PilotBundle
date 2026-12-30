/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

// Shows refusals in the layout's notice dialog or browser alert, resolving on close so reloads wait
export function notice(message) {
    const dialog = document.querySelector("dialog.pilot-notice");
    if (!dialog) {
        window.alert(message);

        return Promise.resolve();
    }
    dialog.querySelector("[data-pilot-notice-message]").textContent = message;
    if (!dialog.open) dialog.showModal();

    return new Promise((resolve) => { dialog.addEventListener("close", resolve, { once: true }); });
}
