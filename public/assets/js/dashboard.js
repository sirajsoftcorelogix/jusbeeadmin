(() => {
    const showModal = (modal) => {
        if (typeof modal.showModal === "function") {
            if (!modal.open) {
                modal.showModal();
            }
            return;
        }

        modal.setAttribute("open", "");
    };

    const closeModal = (modal) => {
        if (typeof modal.close === "function" && modal.open) {
            modal.close();
            return;
        }

        modal.removeAttribute("open");
    };

    document.querySelectorAll(".modal-dialog").forEach((modal) => {
        if (modal.hasAttribute("data-modal-initial-open")) {
            showModal(modal);
        }
    });

    document.addEventListener("click", (event) => {
        const openButton = event.target.closest("[data-modal-open]");
        if (openButton) {
            const modal = document.querySelector(openButton.dataset.modalOpen);
            if (modal) {
                const formSelector = openButton.dataset.modalResetForm;
                if (formSelector) {
                    const form = modal.querySelector(formSelector);
                    if (form) {
                        form.querySelectorAll("input, textarea, select").forEach((field) => {
                            if (field.name === "_token" || field.type === "hidden") {
                                return;
                            }
                            if (field.type === "checkbox" || field.type === "radio") {
                                field.checked = false;
                            } else if (field.tagName === "SELECT") {
                                if (field.dataset.modalDefaultValue) {
                                    field.value = field.dataset.modalDefaultValue;
                                } else {
                                    Array.from(field.options).forEach((option) => {
                                        option.selected = false;
                                    });
                                }
                            } else {
                                field.value = "";
                            }
                        });
                        form.removeAttribute("data-slug-manual");
                        form.action = openButton.dataset.formAction;
                        form.querySelectorAll("[data-modal-edit-only], [data-modal-error]").forEach((element) => {
                            element.hidden = true;
                        });
                        const submitButton = form.querySelector('button[type="submit"]');
                        if (submitButton && openButton.dataset.submitLabel) {
                            submitButton.textContent = openButton.dataset.submitLabel;
                        }
                    }
                    const title = modal.querySelector(".modal-header h2");
                    if (title && openButton.dataset.modalTitle) {
                        title.textContent = openButton.dataset.modalTitle;
                    }
                }
                showModal(modal);
            }
            return;
        }

        const closeButton = event.target.closest("[data-modal-close]");
        if (closeButton) {
            const modal = closeButton.closest(".modal-dialog");
            if (modal) {
                closeModal(modal);
            }
            return;
        }

        const backdropModal = event.target.closest(".modal-dialog");
        if (backdropModal && event.target === backdropModal) {
            closeModal(backdropModal);
        }
    });

    document.querySelectorAll("form[data-slug-autofill]").forEach((form) => {
        const title = form.elements.namedItem("title");
        const slug = form.elements.namedItem("slug");
        if (!title || !slug) {
            return;
        }

        title.addEventListener("input", () => {
            if (form.hasAttribute("data-slug-manual")) {
                return;
            }

            slug.value = title.value
                .normalize("NFKD")
                .replace(/[\u0300-\u036f]/g, "")
                .toLowerCase()
                .replace(/&/g, " and ")
                .replace(/[^a-z0-9]+/g, "-")
                .replace(/^-+|-+$/g, "")
                .slice(0, 160)
                .replace(/-+$/g, "");
        });

        slug.addEventListener("input", () => {
            form.setAttribute("data-slug-manual", "");
        });
    });

    const toggle = document.getElementById("sidebarToggle");
    const sidebar = document.getElementById("sidebar");
    const backdrop = document.getElementById("sidebarBackdrop");

    if (!toggle || !sidebar || !backdrop) {
        return;
    }

    const closeSidebar = () => {
        sidebar.classList.remove("is-open");
        backdrop.classList.remove("is-visible");
    };

    toggle.addEventListener("click", () => {
        sidebar.classList.toggle("is-open");
        backdrop.classList.toggle("is-visible");
    });

    backdrop.addEventListener("click", closeSidebar);

    document.querySelectorAll("form[data-confirm]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
})();
