document.addEventListener("DOMContentLoaded", function () {

    const body = document.body;
    if (window.jQuery && window.jQuery.fn.select2) {
        window.jQuery("select").each(function () {
            const select = this;
            if (select.dataset.nativeSelect === "true") {
                return;
            }
            const $select = window.jQuery(select);
            const placeholderOption = Array.from(select.options).find(function (option) {
                return option.value === "";
            });
            const modal = select.closest(".modal");

            $select.select2({
                width: "100%",
                placeholder: select.dataset.placeholder || (placeholderOption ? placeholderOption.text : "Select an option"),
                allowClear: !select.required && Boolean(placeholderOption),
                dropdownParent: modal ? window.jQuery(modal) : window.jQuery(document.body)
            });
        });
    }

    const addUserTypeSelect = document.getElementById("addUserType");
    const addUserSportSelect = document.getElementById("addUserSport");
    const addUserSportReadonly = document.getElementById("addUserSportReadonly");
    const addUserSportLabel = document.getElementById("addUserSportLabel");
    const addUserSportReadonlyLabel = document.getElementById("addUserSportReadonlyLabel");
    if (addUserSportSelect && addUserSportReadonly) {
        function updateAddUserSportField() {
            const isSportsUser = !addUserTypeSelect || addUserTypeSelect.value === "3";
            addUserSportSelect.hidden = !isSportsUser;
            addUserSportReadonly.hidden = isSportsUser;
            if (addUserSportLabel) {
                addUserSportLabel.hidden = !isSportsUser;
            }
            if (addUserSportReadonlyLabel) {
                addUserSportReadonlyLabel.hidden = isSportsUser;
            }
            addUserSportSelect.required = isSportsUser;

            if (!isSportsUser) {
                addUserSportSelect.value = "";
                addUserSportSelect.removeAttribute("name");
            } else {
                addUserSportSelect.name = "sports_type";
            }

            if (window.jQuery) {
                const $sportSelect = window.jQuery(addUserSportSelect);
                $sportSelect.prop("required", isSportsUser);
                if ($sportSelect.hasClass("select2-hidden-accessible")) {
                    $sportSelect.trigger("change.select2");
                }
            }
        }

        if (addUserTypeSelect) {
            addUserTypeSelect.addEventListener("change", updateAddUserSportField);
        }
        if (window.jQuery && addUserTypeSelect) {
            window.jQuery(addUserTypeSelect).on("change select2:select", updateAddUserSportField);
        }
        updateAddUserSportField();
    }

    const teamOrganization = document.getElementById("teamOrganization");
    const otherOrganizationField = document.getElementById("otherOrganizationField");
    const teamOrganizationOther = document.getElementById("teamOrganizationOther");
    if (teamOrganization && otherOrganizationField && teamOrganizationOther) {
        function updateOtherOrganizationField() {
            const showOther = teamOrganization.value === "Others";
            otherOrganizationField.hidden = !showOther;
            teamOrganizationOther.required = showOther;
        }

        window.jQuery(teamOrganization).on("change", updateOtherOrganizationField);
        updateOtherOrganizationField();
    }

    window.showAppToast = function (message, type) {
        if (window.Swal) {
            window.Swal.mixin({
                toast: true,
                position: "top-end",
                showConfirmButton: false,
                timer: 3500,
                timerProgressBar: true
            }).fire({ icon: type || "success", title: message });
            return;
        }

        const toast = document.createElement("div");
        toast.className = "app-fallback-toast";
        toast.setAttribute("role", "status");
        toast.textContent = message;
        document.body.appendChild(toast);
        window.setTimeout(function () {
            toast.remove();
        }, 3500);
    };

    window.showAppAlert = function (options) {
        const settings = options || {};
        if (window.Swal) {
            return window.Swal.fire({
                title: settings.title || "Please confirm",
                text: settings.text || "",
                icon: settings.icon || "warning",
                showCancelButton: settings.showCancelButton !== false,
                confirmButtonText: settings.confirmButtonText || "Continue",
                cancelButtonText: settings.cancelButtonText || "Cancel",
                confirmButtonColor: settings.confirmButtonColor
            });
        }

        return Promise.resolve({
            isConfirmed: window.confirm([settings.title, settings.text].filter(Boolean).join("\n"))
        });
    };

    const appToastMessage = document.getElementById("appToastMessage");
    if (appToastMessage) {
        window.showAppToast(appToastMessage.dataset.toastMessage, appToastMessage.dataset.toastType);
    }

    const legacyToastMessages = {
        "sport-created": ["Sport added successfully.", "success"],
        "sport-updated": ["Sport updated successfully.", "success"],
        "sport-deleted": ["Sport deleted successfully.", "success"],
        "sport-has-teams": ["This sport cannot be deleted while teams are linked to it.", "warning"],
        "sport-delete-failed": ["Unable to delete the sport. Please try again.", "error"],
        "person-deleted": ["Person deleted successfully.", "success"],
        "person-created": ["Person added successfully.", "success"],
        "person-updated": ["Person updated successfully.", "success"],
        "user-created": ["User account created successfully.", "success"],
        "request-failed": ["The request could not be verified. Please try again.", "error"]
    };
    const query = new URLSearchParams(window.location.search);
    const legacyToast = legacyToastMessages[query.get("toast")]
        || (query.get("person_notice") === "created" ? ["Person added successfully.", "success"] : null)
        || (query.get("user_notice") === "created" ? ["User account created successfully.", "success"] : null);
    if (legacyToast) {
        window.showAppToast(legacyToast[0], legacyToast[1]);
        query.delete("toast");
        query.delete("person_notice");
        query.delete("user_notice");
        const queryString = query.toString();
        window.history.replaceState(
            {},
            "",
            window.location.pathname + (queryString ? "?" + queryString : "") + window.location.hash
        );
    }

    const legacySportNoticeMessages = {
        added: ["Sport added successfully.", "success"],
        deleted: ["Sport deleted successfully.", "success"],
        "has-teams": ["This sport cannot be deleted while teams are linked to it.", "warning"],
        "delete-failed": ["Unable to delete the sport. Please try again.", "error"],
        "invalid-token": ["The request could not be verified. Please try again.", "error"]
    };
    const legacySportNotice = legacySportNoticeMessages[query.get("sport_notice")];
    if (legacySportNotice) {
        window.showAppToast(legacySportNotice[0], legacySportNotice[1]);
        query.delete("sport_notice");
        const queryString = query.toString();
        window.history.replaceState(
            {},
            "",
            window.location.pathname + (queryString ? "?" + queryString : "") + window.location.hash
        );
    }

    document.addEventListener("submit", function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute("data-swal-confirm")) {
            return;
        }

        if (form.dataset.swalConfirmed === "true") {
            delete form.dataset.swalConfirmed;
            return;
        }

        event.preventDefault();
        const title = form.dataset.swalTitle || "Are you sure?";
        const text = form.dataset.swalText || "This action cannot be undone.";
        const submitter = event.submitter;

        window.showAppAlert({
            title: title,
            text: text,
            icon: "warning",
            confirmButtonText: form.dataset.swalConfirmText || "Delete",
            cancelButtonText: form.dataset.swalCancelText || "Cancel",
            confirmButtonColor: form.dataset.swalConfirmColor || "#dc3545"
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            form.dataset.swalConfirmed = "true";
            if (typeof form.requestSubmit === "function") {
                form.requestSubmit(submitter || undefined);
            } else {
                form.submit();
            }
        });
    });

    const sidebarToggle = document.querySelector('[data-widget="sidebar"]');
    const sidebarClose = document.querySelector('[data-widget="sidebar-close"]');
    const sidebarBackdrop = document.querySelector('[data-widget="sidebar-backdrop"]');
    const sidebar = document.getElementById("mainSidebar");
    const mobileLayout = window.matchMedia("(max-width: 991.98px)");

    function setSidebarState(isOpen, restoreFocus) {
        if (!sidebar || !sidebarToggle || !mobileLayout.matches) {
            return;
        }

        const shouldRestoreFocus = restoreFocus && sidebar.contains(document.activeElement);
        body.classList.toggle("sidebar-open", isOpen);
        sidebarToggle.setAttribute("aria-expanded", String(isOpen));
        sidebar.setAttribute("aria-hidden", String(!isOpen));
        sidebar.inert = !isOpen;

        if (sidebarBackdrop) {
            sidebarBackdrop.hidden = !isOpen;
        }

        if (isOpen && sidebarClose) {
            sidebarClose.focus();
        } else if (shouldRestoreFocus) {
            sidebarToggle.focus();
        }
    }

    function openSidebar() {
        setSidebarState(true, false);
    }

    function closeSidebar(restoreFocus) {
        if (mobileLayout.matches) {
            setSidebarState(false, restoreFocus);
        } else {
            body.classList.remove("sidebar-open");
            if (sidebarToggle) {
                sidebarToggle.setAttribute("aria-expanded", "false");
            }
            if (sidebar) {
                sidebar.removeAttribute("aria-hidden");
            }
            if (sidebar) {
                sidebar.inert = false;
            }
            if (sidebarBackdrop) {
                sidebarBackdrop.hidden = true;
            }
        }
    }

    function syncSidebarForViewport() {
        if (mobileLayout.matches) {
            if (!body.classList.contains("sidebar-open")) {
                if (sidebar) {
                    sidebar.setAttribute("aria-hidden", "true");
                }
                if (sidebar) {
                    sidebar.inert = true;
                }
                if (sidebarToggle) {
                    sidebarToggle.setAttribute("aria-expanded", "false");
                }
            }
            return;
        }

        body.classList.remove("sidebar-open");
        if (sidebarToggle) {
            sidebarToggle.setAttribute("aria-expanded", "false");
        }
        if (sidebar) {
            sidebar.removeAttribute("aria-hidden");
        }
        if (sidebar) {
            sidebar.inert = false;
        }
        if (sidebarBackdrop) {
            sidebarBackdrop.hidden = true;
        }
    }

    syncSidebarForViewport();
    mobileLayout.addEventListener("change", syncSidebarForViewport);

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener("click", function () {
            if (body.classList.contains("sidebar-open")) {
                closeSidebar(false);
            } else {
                openSidebar();
            }
        });
    }

    if (sidebarClose) {
        sidebarClose.addEventListener("click", function () {
            closeSidebar(true);
        });
    }

    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener("click", function () {
            closeSidebar(true);
        });
    }

    document.addEventListener("keydown", function (event) {
        if (!body.classList.contains("sidebar-open") || !mobileLayout.matches || !sidebar) {
            return;
        }

        if (event.key === "Escape") {
            closeSidebar(true);
            return;
        }

        if (event.key !== "Tab") {
            return;
        }

        const focusableElements = sidebar.querySelectorAll(
            'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'
        );
        if (!focusableElements.length) {
            event.preventDefault();
            return;
        }

        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];
        if (event.shiftKey && (document.activeElement === firstElement || !sidebar.contains(document.activeElement))) {
            event.preventDefault();
            lastElement.focus();
        } else if (!event.shiftKey && (document.activeElement === lastElement || !sidebar.contains(document.activeElement))) {
            event.preventDefault();
            firstElement.focus();
        }
    });

    document.querySelectorAll(".nav-sidebar .nav-link").forEach(function (link) {
        link.addEventListener("click", function () {
            if (mobileLayout.matches) {
                closeSidebar(false);
            }
        });
    });

    // Search sports on the dashboard
    const sportSearch = document.getElementById("sportSearch");
    if (sportSearch) {
        sportSearch.addEventListener("input", function () {
            const query = this.value.toLowerCase().trim();
            document.querySelectorAll(".sport-item").forEach(function (item) {
                const name = item.dataset.name || "";
                item.style.display = name.includes(query) ? "" : "none";
            });
        });
    }

    // Search records in category tables
    const tableSearch = document.getElementById("tableSearch");
    const statusFilter = document.getElementById("statusFilter");

    function filterRecords() {
        const query = tableSearch ? tableSearch.value.toLowerCase().trim() : "";
        const status = statusFilter ? statusFilter.value.toLowerCase() : "";

        document.querySelectorAll("#recordsTable tbody tr").forEach(function (row) {
            const text = row.textContent.toLowerCase();
            const rowStatus = row.dataset.status || "";
            const matchesSearch = text.includes(query);
            const matchesStatus = !status || rowStatus === status;
            row.style.display = matchesSearch && matchesStatus ? "" : "none";
        });
    }

    if (tableSearch) {
        tableSearch.addEventListener("input", filterRecords);
    }
    if (statusFilter) {
        statusFilter.addEventListener("change", filterRecords);
    }

    const addPersonModal = document.getElementById("addPersonModal");
    if (addPersonModal) {
        const sportSelect = addPersonModal.querySelector("#addPersonSport");
        const categorySelect = addPersonModal.querySelector("#addPersonCategory");

        if (sportSelect && categorySelect) {
            function updatePersonCategories() {
                const sportId = sportSelect.value;
                let selectedCategoryAvailable = false;

                Array.from(categorySelect.options).forEach(function (option) {
                    if (!option.value) {
                        option.hidden = false;
                        option.disabled = false;
                        return;
                    }

                    const sportIds = (option.dataset.sportIds || "").split(",");
                    const isAvailable = sportIds.includes(sportId);
                    option.hidden = !isAvailable;
                    option.disabled = !isAvailable;

                    if (option.selected && isAvailable) {
                        selectedCategoryAvailable = true;
                    }
                });

                if (!selectedCategoryAvailable) {
                    categorySelect.value = "";
                }
                if (window.jQuery && window.jQuery.fn.select2) {
                    window.jQuery(categorySelect).trigger("change.select2");
                }
            }

            sportSelect.addEventListener("change", updatePersonCategories);
            updatePersonCategories();
        }

    }

    if (window.bootstrap) {
        document.querySelectorAll(".modal[data-open-on-load=\"true\"]").forEach(function (modal) {
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    }

    const pageLoader = document.getElementById("page-loader");
    if (pageLoader) {
        function hidePageLoader() {
            pageLoader.classList.add("is-hidden");
            window.setTimeout(function () {
                pageLoader.remove();
            }, 300);
        }

        if (document.readyState === "complete") {
            hidePageLoader();
        } else {
            window.addEventListener("load", hidePageLoader, { once: true });
        }
    }
});


