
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
   MOBILE MENU
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const toggle = document.querySelector(".nav-toggle");
    const nav = document.getElementById("main-nav");

    if (!toggle || !nav) {
        return;
    }

    toggle.addEventListener("click", function () {

        const isOpen = nav.classList.toggle("open");

        toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
        toggle.setAttribute("aria-label", isOpen ? "Close menu" : "Open menu");
    });

});


/* =====================================
   PRINT RECEIPT
===================================== */

function printReceipt() {
    window.print();
}
