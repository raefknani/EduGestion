import "./stimulus_bootstrap.js";
import "./styles/app.css";
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */

console.log("This log comes from assets/app.js - welcome to AssetMapper! 🎉");

document.addEventListener("submit", (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirmMessage) {
        return;
    }

    if (form.dataset.confirmed === "true") {
        delete form.dataset.confirmed;
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    const modalElement = document.getElementById("confirmation-modal");
    const messageElement = document.getElementById("confirmation-message");
    const confirmButton = document.getElementById("confirmation-submit");

    if (
        !(modalElement instanceof HTMLElement)
        || !(messageElement instanceof HTMLElement)
        || !(confirmButton instanceof HTMLButtonElement)
        || !window.bootstrap?.Modal
    ) {
        if (window.confirm(form.dataset.confirmMessage)) {
            form.removeAttribute("onsubmit");
            form.dataset.confirmed = "true";
            form.requestSubmit();
            delete form.dataset.confirmed;
        }
        return;
    }

    form.removeAttribute("onsubmit");
    messageElement.textContent = form.dataset.confirmMessage;

    const modal = window.bootstrap.Modal.getOrCreateInstance(modalElement);
    confirmButton.onclick = () => {
        form.dataset.confirmed = "true";
        modal.hide();
        form.requestSubmit();
        delete form.dataset.confirmed;
    };

    modal.show();
}, true);
