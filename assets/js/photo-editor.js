/* =========================================================
   PROFILE PHOTO EDITOR
   ---------------------------------------------------------
   - Click the profile photo: Upload / Edit / View / Remove
   - Drag & drop an image onto the photo
   - Editor: drag to move, zoom (slider, wheel, pinch),
     rotate 90 deg, straighten (-45..45 deg), flip H / V, reset
   - Saves a 512 x 512 JPEG in the background (no page reload)

   No libraries needed: everything is drawn on a <canvas>.
   Used only by profile.php.
   ========================================================= */

(function () {

    "use strict";

    const root = document.querySelector("[data-photo-uploader]");

    if (!root) {
        return;
    }

    /* ---------- Settings ---------- */

    const OUTPUT_SIZE = 512;                  // saved photo: 512 x 512 px
    const OUTPUT_QUALITY = 0.9;               // JPEG quality
    const MAX_INPUT_BYTES = 15 * 1024 * 1024; // biggest file we accept (15MB)
    const MAX_WORKING_SIZE = 2048;            // big photos are scaled down first
    const MIN_ZOOM = 0.2;                     // below 1 = picture smaller than the circle
    const MAX_ZOOM = 4;

    /* ---------- Elements ---------- */

    const $ = (selector, parent) => (parent || document).querySelector(selector);

    const trigger      = $("[data-photo-trigger]", root);
    const avatarImg    = $("[data-photo-img]", root);
    const avatarLetter = $("[data-photo-initial]", root);
    const busyOverlay  = $("[data-photo-busy]", root);
    const menu         = $("[data-photo-menu]", root);
    const fileInput    = $("[data-photo-input]", root);
    const csrfToken    = root.getAttribute("data-csrf");

    const editor       = $("[data-photo-editor]");
    const stage        = $("[data-editor-canvas]");
    const stageCtx     = stage.getContext("2d");
    const preview      = $("[data-editor-preview]");
    const zoomSlider   = $("[data-editor-zoom]");
    const angleSlider  = $("[data-editor-straighten]");
    const angleLabel   = $("[data-editor-angle-label]");
    const flipHButton  = $("[data-editor-flip-h]");
    const flipVButton  = $("[data-editor-flip-v]");
    const saveButton   = $("[data-editor-save]");

    const viewer       = $("[data-photo-viewer]");
    const viewerImg    = $("[data-viewer-img]");

    /* ---------- Editor state ---------- */

    // The crop circle sits in the middle of the stage canvas.
    const STAGE = stage.width;            // 640 (internal pixels)
    const CENTER = STAGE / 2;
    const RADIUS = STAGE * 0.42;          // crop circle radius

    let image = null;    // the photo being edited (canvas or img)
    let state = null;    // { zoom, rotate90, straighten, flipX, flipY, x, y }

    function freshState() {
        return { zoom: 1, rotate90: 0, straighten: 0, flipX: 1, flipY: 1, x: 0, y: 0 };
    }

    function hasPhoto() {
        return root.getAttribute("data-has-photo") === "1";
    }

    /* =====================================================
       MATHS
       The photo is drawn as:  move to centre + offset,
       rotate by the angle, flip, then scale.
       ===================================================== */

    function angleRadians() {
        return (state.rotate90 + state.straighten) * Math.PI / 180;
    }

    // Scale so the photo's shorter side exactly fills the circle at zoom 1.
    function currentScale() {
        const base = (RADIUS * 2) / Math.min(image.width, image.height);
        return base * state.zoom;
    }

    // Limit how far the photo can be moved.
    // - Photo bigger than the circle: the circle stays fully covered
    //   (no empty corners).
    // - Photo smaller than the circle (zoomed out): the photo stays
    //   inside the circle; the empty space becomes white.
    // Worked out in the photo's own (rotated) direction, where the limits
    // are simple: |half the photo size - circle radius|.
    function clampPosition() {
        const a = angleRadians();
        const cos = Math.cos(a);
        const sin = Math.sin(a);
        const s = currentScale();

        // Offset in the photo's direction
        let u = state.x * cos + state.y * sin;
        let v = -state.x * sin + state.y * cos;

        const halfW = (image.width * s) / 2;
        const halfH = (image.height * s) / 2;

        if (Math.hypot(halfW, halfH) <= RADIUS) {

            // Whole picture fits inside the circle: keep all 4 corners inside.
            const fits = (t) => Math.hypot(Math.abs(u * t) + halfW, Math.abs(v * t) + halfH) <= RADIUS;

            if (!fits(1)) {
                // Pull the picture back toward the centre just enough
                let low = 0;
                let high = 1;
                for (let i = 0; i < 20; i++) {
                    const mid = (low + high) / 2;
                    fits(mid) ? (low = mid) : (high = mid);
                }
                u *= low;
                v *= low;
            }

        } else {

            const limitU = Math.abs(halfW - RADIUS);
            const limitV = Math.abs(halfH - RADIUS);

            u = Math.max(-limitU, Math.min(limitU, u));
            v = Math.max(-limitV, Math.min(limitV, v));
        }

        // Back to screen direction
        state.x = u * cos - v * sin;
        state.y = u * sin + v * cos;
    }

    // Draw the photo onto any canvas. "factor" scales stage pixels to that
    // canvas, so the same code draws the stage, the previews and the output.
    function drawPhoto(ctx, size, factor) {
        const s = currentScale() * factor;

        ctx.save();
        ctx.translate(size / 2 + state.x * factor, size / 2 + state.y * factor);
        ctx.rotate(angleRadians());
        ctx.scale(state.flipX * s, state.flipY * s);
        ctx.drawImage(image, -image.width / 2, -image.height / 2);
        ctx.restore();
    }

    /* =====================================================
       RENDER
       ===================================================== */

    function render() {
        if (!image) {
            return;
        }

        clampPosition();

        // Stage: photo + dark mask outside the circle
        stageCtx.fillStyle = "#1b2433";
        stageCtx.fillRect(0, 0, STAGE, STAGE);

        // Inside the circle the background is white, like the saved photo
        stageCtx.beginPath();
        stageCtx.arc(CENTER, CENTER, RADIUS, 0, Math.PI * 2);
        stageCtx.fillStyle = "#ffffff";
        stageCtx.fill();

        drawPhoto(stageCtx, STAGE, 1);

        stageCtx.save();
        stageCtx.beginPath();
        stageCtx.rect(0, 0, STAGE, STAGE);
        stageCtx.arc(CENTER, CENTER, RADIUS, 0, Math.PI * 2, true);
        stageCtx.fillStyle = "rgba(10, 16, 28, 0.62)";
        stageCtx.fill("evenodd");

        // Circle border
        stageCtx.beginPath();
        stageCtx.arc(CENTER, CENTER, RADIUS, 0, Math.PI * 2);
        stageCtx.strokeStyle = "rgba(255, 255, 255, 0.9)";
        stageCtx.lineWidth = 3;
        stageCtx.stroke();

        // Rule-of-thirds guides inside the circle
        stageCtx.clip();
        stageCtx.strokeStyle = "rgba(255, 255, 255, 0.22)";
        stageCtx.lineWidth = 1.5;
        for (let i = 1; i <= 2; i++) {
            const p = CENTER - RADIUS + (RADIUS * 2 * i) / 3;
            stageCtx.beginPath();
            stageCtx.moveTo(p, CENTER - RADIUS);
            stageCtx.lineTo(p, CENTER + RADIUS);
            stageCtx.moveTo(CENTER - RADIUS, p);
            stageCtx.lineTo(CENTER + RADIUS, p);
            stageCtx.stroke();
        }
        stageCtx.restore();

        // Preview (shown as a circle by CSS)
        const previewCtx = preview.getContext("2d");
        previewCtx.fillStyle = "#ffffff";
        previewCtx.fillRect(0, 0, preview.width, preview.height);
        drawPhoto(previewCtx, preview.width, preview.width / (RADIUS * 2));

        // Controls
        zoomSlider.value = state.zoom;
        zoomSlider.setAttribute("aria-valuetext", Math.round(state.zoom * 100) + "%");
        angleSlider.value = state.straighten;
        angleLabel.textContent = state.straighten + "°";
        flipHButton.setAttribute("aria-pressed", state.flipX === -1 ? "true" : "false");
        flipVButton.setAttribute("aria-pressed", state.flipY === -1 ? "true" : "false");
    }

    /* =====================================================
       EDITOR ACTIONS
       ===================================================== */

    function setZoom(value) {
        state.zoom = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, value));
        render();
    }

    function rotate(degrees) {
        state.rotate90 = (state.rotate90 + degrees) % 360;
        render();
    }

    // Flipping mirrors the picture on screen, so the angle is mirrored too
    // (otherwise a rotated photo would flip the "wrong" way).
    function flip(axis) {
        if (axis === "x") {
            state.flipX *= -1;
        } else {
            state.flipY *= -1;
        }
        state.rotate90 = -state.rotate90;
        state.straighten = -state.straighten;
        state.x = axis === "x" ? -state.x : state.x;
        state.y = axis === "y" ? -state.y : state.y;
        render();
    }

    $("[data-editor-zoom-in]").addEventListener("click", () => setZoom(state.zoom + 0.2));
    $("[data-editor-zoom-out]").addEventListener("click", () => setZoom(state.zoom - 0.2));
    zoomSlider.addEventListener("input", () => setZoom(parseFloat(zoomSlider.value)));

    angleSlider.addEventListener("input", function () {
        state.straighten = parseInt(angleSlider.value, 10);
        render();
    });

    $("[data-editor-rotate-left]").addEventListener("click", () => rotate(-90));
    $("[data-editor-rotate-right]").addEventListener("click", () => rotate(90));
    flipHButton.addEventListener("click", () => flip("x"));
    flipVButton.addEventListener("click", () => flip("y"));

    $("[data-editor-reset]").addEventListener("click", function () {
        state = freshState();
        render();
    });

    /* ---------- Drag, pinch and wheel on the stage ---------- */

    const pointers = new Map();
    let pinchStart = null;

    // Convert screen pixels to the canvas's internal pixels
    function canvasRatio() {
        return STAGE / stage.getBoundingClientRect().width;
    }

    stage.addEventListener("pointerdown", function (event) {
        stage.setPointerCapture(event.pointerId);
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        stage.classList.add("dragging");

        if (pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            pinchStart = { distance: Math.hypot(a.x - b.x, a.y - b.y), zoom: state.zoom };
        }
    });

    stage.addEventListener("pointermove", function (event) {
        if (!pointers.has(event.pointerId)) {
            return;
        }

        const previous = pointers.get(event.pointerId);
        const current = { x: event.clientX, y: event.clientY };
        pointers.set(event.pointerId, current);

        if (pointers.size === 2 && pinchStart) {
            const [a, b] = [...pointers.values()];
            const distance = Math.hypot(a.x - b.x, a.y - b.y);
            setZoom(pinchStart.zoom * (distance / pinchStart.distance));
            return;
        }

        const ratio = canvasRatio();
        state.x += (current.x - previous.x) * ratio;
        state.y += (current.y - previous.y) * ratio;
        render();
    });

    function endPointer(event) {
        pointers.delete(event.pointerId);
        if (pointers.size < 2) {
            pinchStart = null;
        }
        if (pointers.size === 0) {
            stage.classList.remove("dragging");
        }
    }

    stage.addEventListener("pointerup", endPointer);
    stage.addEventListener("pointercancel", endPointer);

    stage.addEventListener("wheel", function (event) {
        event.preventDefault();
        setZoom(state.zoom * (event.deltaY < 0 ? 1.08 : 1 / 1.08));
    }, { passive: false });

    stage.addEventListener("keydown", function (event) {
        const step = event.shiftKey ? 40 : 10;
        const moves = {
            ArrowLeft: [-step, 0], ArrowRight: [step, 0],
            ArrowUp: [0, -step], ArrowDown: [0, step]
        };

        if (moves[event.key]) {
            event.preventDefault();
            state.x += moves[event.key][0];
            state.y += moves[event.key][1];
            render();
        } else if (event.key === "+" || event.key === "=") {
            setZoom(state.zoom + 0.1);
        } else if (event.key === "-") {
            setZoom(state.zoom - 0.1);
        }
    });

    /* =====================================================
       OPEN / CLOSE EDITOR
       ===================================================== */

    let lastFocus = null;

    function openEditor(sourceImage) {
        image = sourceImage;
        state = freshState();
        lastFocus = document.activeElement;

        editor.hidden = false;
        document.body.classList.add("modal-open");
        render();
        stage.focus();
    }

    function closeEditor() {
        editor.hidden = true;
        document.body.classList.remove("modal-open");
        image = null;
        if (lastFocus && lastFocus.focus) {
            lastFocus.focus();
        }
    }

    editor.querySelectorAll("[data-editor-close]").forEach(function (button) {
        button.addEventListener("click", closeEditor);
    });

    editor.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeEditor();
        }
    });

    editor.addEventListener("click", function (event) {
        if (event.target === editor) {
            closeEditor();
        }
    });

    $("[data-editor-change]").addEventListener("click", () => fileInput.click());

    /* ---------- Load an image ---------- */

    function loadImage(src) {
        return new Promise(function (resolve, reject) {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () => reject(new Error("This image could not be opened."));
            img.src = src;
        });
    }

    // Very large photos are scaled down first so editing stays smooth.
    function shrink(img) {
        const biggest = Math.max(img.naturalWidth, img.naturalHeight);

        if (biggest <= MAX_WORKING_SIZE) {
            return img;
        }

        const ratio = MAX_WORKING_SIZE / biggest;
        const canvas = document.createElement("canvas");
        canvas.width = Math.round(img.naturalWidth * ratio);
        canvas.height = Math.round(img.naturalHeight * ratio);
        canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function openFile(file) {
        if (!file) {
            return;
        }

        if (!/^image\/(jpeg|png|webp|gif|bmp)$/i.test(file.type)) {
            toast("Please choose a JPG, PNG or WEBP image.", false);
            return;
        }

        if (file.size > MAX_INPUT_BYTES) {
            toast("That image is too large (max 15MB).", false);
            return;
        }

        const url = URL.createObjectURL(file);

        loadImage(url)
            .then(function (img) {
                openEditor(shrink(img));
            })
            .catch(function (error) {
                toast(error.message, false);
            })
            .finally(function () {
                URL.revokeObjectURL(url);
            });
    }

    fileInput.addEventListener("change", function () {
        openFile(fileInput.files[0]);
        fileInput.value = "";   // allow choosing the same file again
    });

    /* =====================================================
       SAVE / REMOVE (background requests)
       ===================================================== */

    function setBusy(isBusy) {
        busyOverlay.hidden = !isBusy;
        saveButton.disabled = isBusy;
        saveButton.classList.toggle("is-busy", isBusy);
    }

    function send(formData) {
        formData.append("csrf_token", csrfToken);

        return fetch("profile.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" }
        }).then(function (response) {
            return response.json().catch(function () {
                throw new Error("Your session may have expired. Please refresh the page.");
            });
        });
    }

    // Show the new photo (or the initial letter) on the page and in the header.
    function showPhoto(url) {
        const headerAvatar = document.querySelector("[data-header-avatar]");

        if (url) {
            const fresh = url + "?t=" + Date.now();
            avatarImg.src = fresh;
            avatarImg.hidden = false;
            avatarLetter.hidden = true;
            root.setAttribute("data-has-photo", "1");

            if (headerAvatar) {
                headerAvatar.innerHTML = "";
                const img = document.createElement("img");
                img.src = fresh;
                img.alt = "";
                headerAvatar.appendChild(img);
            }
        } else {
            avatarImg.hidden = true;
            avatarImg.removeAttribute("src");
            avatarLetter.hidden = false;
            root.setAttribute("data-has-photo", "0");

            if (headerAvatar) {
                headerAvatar.textContent = headerAvatar.getAttribute("data-initials") || "?";
            }
        }
    }

    saveButton.addEventListener("click", function () {
        if (!image) {
            return;
        }

        // Draw the final square photo
        const output = document.createElement("canvas");
        output.width = OUTPUT_SIZE;
        output.height = OUTPUT_SIZE;

        const ctx = output.getContext("2d");
        ctx.fillStyle = "#ffffff";               // background for transparent PNGs
        ctx.fillRect(0, 0, OUTPUT_SIZE, OUTPUT_SIZE);
        ctx.imageSmoothingQuality = "high";
        drawPhoto(ctx, OUTPUT_SIZE, OUTPUT_SIZE / (RADIUS * 2));

        setBusy(true);

        output.toBlob(function (blob) {
            const formData = new FormData();
            formData.append("photo_action", "upload");
            formData.append("profile_picture", blob, "profile.jpg");

            send(formData)
                .then(function (result) {
                    if (!result.ok) {
                        throw new Error(result.message);
                    }
                    showPhoto(result.url);
                    closeEditor();
                    toast(result.message, true);
                })
                .catch(function (error) {
                    toast(error.message || "Upload failed. Please try again.", false);
                })
                .finally(function () {
                    setBusy(false);
                });
        }, "image/jpeg", OUTPUT_QUALITY);
    });

    function removePhoto() {
        setBusy(true);

        const formData = new FormData();
        formData.append("photo_action", "remove");

        send(formData)
            .then(function (result) {
                if (!result.ok) {
                    throw new Error(result.message);
                }
                showPhoto(null);
                toast(result.message, true);
            })
            .catch(function (error) {
                toast(error.message || "Could not remove the photo.", false);
            })
            .finally(function () {
                setBusy(false);
            });
    }

    /* =====================================================
       PHOTO MENU (click the photo)
       ===================================================== */

    function openMenu() {
        menu.querySelectorAll("[data-needs-photo]").forEach(function (item) {
            item.hidden = !hasPhoto();
        });
        menu.hidden = false;
        trigger.setAttribute("aria-expanded", "true");
        menu.querySelector("button:not([hidden])").focus();
    }

    function closeMenu() {
        menu.hidden = true;
        trigger.setAttribute("aria-expanded", "false");
    }

    trigger.addEventListener("click", function () {
        // No photo yet: go straight to choosing a file
        if (!hasPhoto()) {
            fileInput.click();
            return;
        }
        menu.hidden ? openMenu() : closeMenu();
    });

    document.addEventListener("click", function (event) {
        if (!menu.hidden && !root.contains(event.target)) {
            closeMenu();
        }
    });

    menu.addEventListener("keydown", function (event) {
        const items = [...menu.querySelectorAll("button:not([hidden])")];
        const index = items.indexOf(document.activeElement);

        if (event.key === "Escape") {
            closeMenu();
            trigger.focus();
        } else if (event.key === "ArrowDown") {
            event.preventDefault();
            items[(index + 1) % items.length].focus();
        } else if (event.key === "ArrowUp") {
            event.preventDefault();
            items[(index - 1 + items.length) % items.length].focus();
        }
    });

    $("[data-photo-upload]", menu).addEventListener("click", function () {
        closeMenu();
        fileInput.click();
    });

    $("[data-photo-edit]", menu).addEventListener("click", function () {
        closeMenu();
        loadImage(avatarImg.src)
            .then((img) => openEditor(shrink(img)))
            .catch((error) => toast(error.message, false));
    });

    $("[data-photo-view]", menu).addEventListener("click", function () {
        closeMenu();
        viewerImg.src = avatarImg.src;
        viewer.hidden = false;
        document.body.classList.add("modal-open");
        $("[data-viewer-close]").focus();
    });

    $("[data-photo-remove]", menu).addEventListener("click", function () {
        closeMenu();

        // Styled confirm pop-up from script.js (falls back to the browser box)
        if (typeof ConfirmDialog !== "undefined") {
            ConfirmDialog.open({
                title: "Remove Photo",
                message: "Remove your profile photo? Your initial will be shown instead.",
                ok: "Remove",
                danger: true,
                onConfirm: removePhoto
            });
        } else if (window.confirm("Remove your profile photo?")) {
            removePhoto();
        }
    });

    /* ---------- Viewer ---------- */

    function closeViewer() {
        viewer.hidden = true;
        document.body.classList.remove("modal-open");
        trigger.focus();
    }

    $("[data-viewer-close]").addEventListener("click", closeViewer);
    viewer.addEventListener("click", function (event) {
        if (event.target === viewer) {
            closeViewer();
        }
    });
    viewer.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeViewer();
        }
    });

    /* ---------- Drag & drop onto the photo ---------- */

    ["dragenter", "dragover"].forEach(function (type) {
        trigger.addEventListener(type, function (event) {
            event.preventDefault();
            trigger.classList.add("drop-target");
        });
    });

    ["dragleave", "drop"].forEach(function (type) {
        trigger.addEventListener(type, function () {
            trigger.classList.remove("drop-target");
        });
    });

    trigger.addEventListener("drop", function (event) {
        event.preventDefault();
        openFile(event.dataTransfer.files[0]);
    });

    /* =====================================================
       SMALL MESSAGE (toast)
       ===================================================== */

    function toast(message, success) {
        const box = document.createElement("div");
        box.className = "toast " + (success ? "toast-success" : "toast-error");
        box.setAttribute("role", success ? "status" : "alert");
        box.textContent = message;
        document.body.appendChild(box);

        requestAnimationFrame(() => box.classList.add("show"));

        setTimeout(function () {
            box.classList.remove("show");
            setTimeout(() => box.remove(), 300);
        }, success ? 3000 : 5000);
    }

})();
