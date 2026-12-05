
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
   AUTO HIDE ALERT
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const alerts = document.querySelectorAll(".alert");

    alerts.forEach(function (alert) {

        setTimeout(function () {

            alert.style.opacity = "0";

            setTimeout(function () {
                alert.remove();
            }, 500);

        }, 4000);

    });

});
