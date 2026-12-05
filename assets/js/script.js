
/* =====================================
   CONFIRM DELETE
===================================== */

function confirmDelete() {
    return confirm(
        "Are you sure you want to delete this record?"
    );
}


/* =====================================
   CONFIRM LOGOUT
===================================== */

function confirmLogout() {
    return confirm(
        "Are you sure you want to logout?"
    );
}


/* =====================================
   SHOW / HIDE PASSWORD
===================================== */

function togglePassword(inputId) {

    const passwordInput = document.getElementById(inputId);

    if (!passwordInput) {
        return;
    }

    if (passwordInput.type === "password") {
        passwordInput.type = "text";
    } else {
        passwordInput.type = "password";
    }
}


/* =====================================
   FORM VALIDATION
===================================== */

function validatePassword() {

    const password = document.getElementById("password");
    const confirmPassword = document.getElementById("confirm_password");

    if (!password || !confirmPassword) {
        return true;
    }

    if (password.value !== confirmPassword.value) {

        alert("Passwords do not match!");

        return false;
    }

    return true;
}


/* =====================================
   ALERTS
   - Success messages fade out after 5 seconds.
   - Error messages stay until closed, so users don't miss them.
   - Every alert gets a close (x) button.
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const alerts = document.querySelectorAll(".alert");

    alerts.forEach(function (alert) {

        const closeButton = document.createElement("button");
        closeButton.type = "button";
        closeButton.className = "alert-close";
        closeButton.setAttribute("aria-label", "Close message");
        closeButton.innerHTML = "&times;";
        closeButton.addEventListener("click", function () {
            alert.remove();
        });
        alert.appendChild(closeButton);

        if (alert.classList.contains("alert-success")) {

            setTimeout(function () {

                alert.style.opacity = "0";

                setTimeout(function () {
                    alert.remove();
                }, 400);

            }, 5000);
        }

    });

});


/* =====================================
   SIDEBAR (mobile: slide-in menu)
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const toggle = document.querySelector(".nav-toggle");
    const sidebar = document.getElementById("sidebar");
    const backdrop = document.querySelector(".sidebar-backdrop");

    if (!toggle || !sidebar) {
        return;
    }

    function setOpen(isOpen) {
        document.body.classList.toggle("sidebar-open", isOpen);
        toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
        toggle.setAttribute("aria-label", isOpen ? "Close menu" : "Open menu");

        if (backdrop) {
            backdrop.hidden = !isOpen;
        }
    }

    toggle.addEventListener("click", function () {
        setOpen(!document.body.classList.contains("sidebar-open"));
    });

    if (backdrop) {
        backdrop.addEventListener("click", function () {
            setOpen(false);
        });
    }

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            setOpen(false);
        }
    });

});


/* =====================================
   CONFIRM POP-UP
   Replaces the browser's grey confirm() box.

   Usage in HTML (on a <form>, <button> or <a>):
     data-confirm="Are you sure?"        message (required)
     data-confirm-title="Delete Book"    title (optional)
     data-confirm-ok="Delete"            OK button text (optional)
     data-confirm-danger                 red OK button (optional)
===================================== */

const ConfirmDialog = (function () {

    let overlay = null;
    let onConfirm = null;
    let lastFocused = null;

    function build() {

        overlay = document.createElement("div");
        overlay.className = "modal-overlay";
        overlay.hidden = true;
        overlay.innerHTML =
            '<div class="modal" role="alertdialog" aria-modal="true" ' +
            'aria-labelledby="modal-title" aria-describedby="modal-message">' +
            '  <div class="modal-icon" aria-hidden="true"></div>' +
            '  <h3 id="modal-title"></h3>' +
            '  <p id="modal-message"></p>' +
            '  <div class="modal-actions">' +
            '    <button type="button" class="btn btn-secondary" data-modal-cancel>Cancel</button>' +
            '    <button type="button" class="btn" data-modal-ok>OK</button>' +
            '  </div>' +
            '</div>';

        document.body.appendChild(overlay);

        overlay.querySelector("[data-modal-cancel]").addEventListener("click", close);
        overlay.querySelector("[data-modal-ok]").addEventListener("click", function () {
            const callback = onConfirm;
            close();
            if (callback) {
                callback();
            }
        });

        // Click outside the box = cancel
        overlay.addEventListener("click", function (event) {
            if (event.target === overlay) {
                close();
            }
        });

        overlay.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                close();
            }

            // Keep Tab focus inside the pop-up
            if (event.key === "Tab") {
                const buttons = overlay.querySelectorAll("button");
                const first = buttons[0];
                const last = buttons[buttons.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });
    }

    function open(options) {

        if (!overlay) {
            build();
        }

        const danger = !!options.danger;
        const okButton = overlay.querySelector("[data-modal-ok]");

        overlay.querySelector("#modal-title").textContent = options.title || "Please confirm";
        overlay.querySelector("#modal-message").textContent = options.message || "Are you sure?";
        overlay.querySelector(".modal-icon").textContent = danger ? "!" : "?";
        overlay.querySelector(".modal").classList.toggle("is-danger", danger);

        okButton.textContent = options.ok || "OK";
        okButton.className = "btn " + (danger ? "btn-danger" : "btn-primary");

        onConfirm = options.onConfirm;
        lastFocused = document.activeElement;

        overlay.hidden = false;
        document.body.classList.add("modal-open");

        // Focus Cancel for dangerous actions, OK otherwise
        (danger ? overlay.querySelector("[data-modal-cancel]") : okButton).focus();
    }

    function close() {

        if (!overlay) {
            return;
        }

        overlay.hidden = true;
        document.body.classList.remove("modal-open");
        onConfirm = null;

        if (lastFocused && lastFocused.focus) {
            lastFocused.focus();
        }
    }

    return { open: open, close: close };

})();

function confirmOptions(element, onConfirm) {
    return {
        message: element.getAttribute("data-confirm"),
        title: element.getAttribute("data-confirm-title"),
        ok: element.getAttribute("data-confirm-ok"),
        danger: element.hasAttribute("data-confirm-danger"),
        onConfirm: onConfirm
    };
}


/* =====================================
   CONFIRM ON LINKS AND BUTTONS
   e.g. Logout link, "Save changes" button
===================================== */

document.addEventListener("click", function (event) {

    const element = event.target.closest("a[data-confirm], button[data-confirm]");

    if (!element || element.dataset.confirmed === "yes") {
        return;
    }

    event.preventDefault();

    ConfirmDialog.open(confirmOptions(element, function () {

        if (element.tagName === "A") {
            window.location.href = element.href;
            return;
        }

        // A submit button: submit its form as if it was clicked
        element.dataset.confirmed = "yes";

        if (element.form) {
            submitForm(element.form, element);
        }

        delete element.dataset.confirmed;
    }));

});


/* =====================================
   FORMS: confirm + prevent double submit
   - Forms with data-confirm ask first.
   - After a POST form is sent, its buttons show "Processing..."
     and further clicks are ignored, so nothing is sent twice
     (e.g. paying twice, borrowing the same book twice).
===================================== */

function submitForm(form, submitter) {
    if (typeof form.requestSubmit === "function") {
        form.requestSubmit(submitter || undefined);
    } else {
        form.submit();
    }
}

document.addEventListener("submit", function (event) {

    const form = event.target;
    const submitter = event.submitter || null;

    // 1. Already sending: ignore extra clicks
    if (form.dataset.submitting === "yes") {
        event.preventDefault();
        return;
    }

    // 2. Ask for confirmation first
    if (form.hasAttribute("data-confirm") && form.dataset.confirmed !== "yes") {

        event.preventDefault();

        ConfirmDialog.open(confirmOptions(form, function () {
            form.dataset.confirmed = "yes";
            submitForm(form, submitter);
        }));

        return;
    }

    delete form.dataset.confirmed;

    // 3. Only POST forms change data; search (GET) forms are left alone
    if ((form.getAttribute("method") || "get").toLowerCase() !== "post") {
        return;
    }

    form.dataset.submitting = "yes";

    // Show a spinner on the clicked button. We do NOT disable buttons,
    // because a disabled button's name/value would not be sent to PHP.
    const buttons = form.querySelectorAll("button[type=submit], button:not([type]), input[type=submit]");

    buttons.forEach(function (button) {
        button.classList.add("is-busy");
        button.setAttribute("aria-disabled", "true");
    });

    const clicked = submitter || buttons[0];

    if (clicked && clicked.tagName === "BUTTON") {
        clicked.dataset.originalHtml = clicked.innerHTML;
        clicked.innerHTML = '<span class="spinner" aria-hidden="true"></span> Processing...';
    }

});

// When the user comes back with the browser's Back button,
// the page may be restored from cache: reset the buttons.
window.addEventListener("pageshow", function () {

    document.querySelectorAll("form[data-submitting]").forEach(function (form) {
        delete form.dataset.submitting;
    });

    document.querySelectorAll(".is-busy").forEach(function (button) {
        button.classList.remove("is-busy");
        button.removeAttribute("aria-disabled");

        if (button.dataset.originalHtml) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    });

});


/* =====================================
   PRINT RECEIPT
===================================== */

function printReceipt() {
    window.print();
}
