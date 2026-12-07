(function ($) {
    "use strict";

    $(function () {
        const $profile = $("#profileData");
        if (!$profile.length) {
            return;
        }

        const personId = $profile.data("person-id");
        const endpoint = $profile.data("endpoint");
        const isAdmin = $profile.data("admin") === 1;
        let profileData = null;

        function showError(message) {
            window.showAppToast(message || "Unable to load profile data.", "error");
        }

        function displayValue(value) {
            return value === null || value === undefined || value === "" || value === "0000-00-00" ? "-" : value;
        }

        function cell(value) {
            return $("<td>").text(displayValue(value));
        }

        function removeButton(section, id) {
            return $("<button>", {
                type: "button",
                class: "btn btn-outline-danger btn-sm profile-remove-row",
                "data-section": section,
                "data-row-id": id,
                "aria-label": "Remove row",
                title: "Remove row"
            }).append($("<i>", { class: "bi bi-dash-lg", "aria-hidden": "true" }));
        }

        function addButton(section) {
            return $("<button>", {
                type: "button",
                class: "btn btn-outline-success btn-sm profile-add-row",
                "data-section": section,
                "aria-label": "Add row",
                title: "Add row"
            }).append($("<i>", { class: "bi bi-plus-lg", "aria-hidden": "true" }));
        }

        function actionCell(section, id) {
            const $actions = $("<div>", { class: "d-inline-flex gap-1 text-nowrap" });
            $actions.append(addButton(section));
            if (id !== undefined) {
                $actions.append(removeButton(section, id));
            }
            return $("<td>").append($actions);
        }

        function careerStatusCell(item) {
            const isActive = item.is_active === "Y";
            if (!isAdmin) {
                return $("<td>").append($("<span>", {
                    class: "badge " + (isActive ? "bg-success" : "bg-secondary")
                }).text(isActive ? "Active" : "Inactive"));
            }

            const inputId = "career-status-" + item.id;
            const $input = $("<input>", {
                type: "checkbox",
                class: "form-check-input profile-career-status",
                id: inputId,
                role: "switch",
                "data-row-id": item.id,
                "aria-label": "Toggle career row status"
            }).prop("checked", isActive);
            const $label = $("<label>", {
                class: "form-check-label",
                for: inputId
            }).text(isActive ? "Active" : "Inactive");

            return $("<td>").append(
                $("<div>", { class: "form-check form-switch mb-0" }).append($input, $label)
            );
        }

        function renderTable(section, rows, columns) {
            const $table = $('[data-profile-section="' + section + '"]');
            if (!$table.length) {
                return;
            }
            const $body = $table.find("tbody").empty();
            const labels = $table.find("thead th").map(function () {
                return $(this).text().trim();
            }).get();

            function labelCells($row) {
                $row.children("td").each(function (index) {
                    if (labels[index]) {
                        $(this).attr("data-label", labels[index]);
                    }
                });
            }

            if (!rows.length) {
                const colspan = $table.find("thead th").length - (isAdmin ? 1 : 0);
                const $emptyRow = $("<tr>", { class: "profile-empty-row" }).append(
                    $("<td>", { colspan: colspan, class: "text-center text-muted" }).text("No records found.")
                );
                if (isAdmin) {
                    $emptyRow.append(actionCell(section));
                }
                $body.append($emptyRow);
                labelCells($emptyRow);
            }

            rows.forEach(function (item) {
                const $row = $("<tr>");
                columns.forEach(function (column) {
                    $row.append(cell(column(item)));
                });
                if (section === "career") {
                    $row.append(careerStatusCell(item));
                }
                if (isAdmin) {
                    $row.append(actionCell(section, item.id));
                }
                labelCells($row);
                $body.append($row);
            });
        }

        function loadProfileData() {
            return $.ajax({
                url: endpoint,
                method: "GET",
                dataType: "json",
                data: { person_id: personId }
            }).done(function (response) {
                profileData = response.data;
                renderTable("career", profileData.career, [
                    function (item) { return item.sport_name; },
                    function (item) { return item.category_name; },
                    function (item) { return item.position || item.designation; },
                    function (item) { return item.qualification; },
                    function (item) { return item.team_name; },
                    function (item) { return item.organization_name; },
                    function (item) { return item.jersey_number; },
                    function (item) { return item.club_join_date; }
                ]);
                renderTable("achievements", profileData.achievements, [
                    function (item) { return item.sport_name; },
                    function (item) { return item.achievement_type; },
                    function (item) { return item.title; },
                    function (item) { return item.rank_or_position; },
                    function (item) { return item.event_name; },
                    function (item) { return item.category_or_division; },
                    function (item) { return item.achieved_date; }
                ]);
                renderTable("medical", profileData.medical, [
                    function (item) { return item.player_status; },
                    function (item) { return item.health_status; },
                    function (item) { return item.injury_type; },
                    function (item) { return item.injured_date; },
                    function (item) { return item.injured_body_part; },
                    function (item) { return item.expected_return_date; },
                    function (item) { return item.recovered_date; },
                    function (item) { return item.attachment_url; },
                    function (item) { return item.doctor_notes; }
                ]);
            }).fail(function (xhr) {
                showError(xhr.responseJSON && xhr.responseJSON.message);
            });
        }

        function inputControl(label, name, type, required) {
            const $input = $("<input>", {
                class: "form-control form-control-sm profile-row-input",
                type: type,
                name: name,
                placeholder: label,
                "aria-label": label
            });
            if (required) {
                $input.prop("required", true);
            }
            return $input;
        }

        function selectControl(label, name, required, options) {
            const $input = $("<select>", {
                class: "form-select form-select-sm profile-row-input",
                name: name,
                "aria-label": label
            });
            $input.append($("<option>", { value: "" }).text(label));
            options.forEach(function (option) {
                $input.append($("<option>", { value: option.value }).text(option.label));
            });
            if (required) {
                $input.prop("required", true);
            }
            return $input;
        }

        function fieldCell(control) {
            return $("<td>").append(control);
        }

        function selectOptions(items, valueKey, labelKey) {
            return items.map(function (item) {
                return { value: item[valueKey], label: item[labelKey] };
            });
        }

        function createDraft(section, $afterRow) {
            const $table = $('[data-profile-section="' + section + '"]');
            const $body = $table.find("tbody");
            const $insertAfter = $afterRow && !$afterRow.hasClass("profile-empty-row") ? $afterRow : null;
            const $existingDraft = $body.find(".profile-draft-row");
            if ($existingDraft.length) {
                $existingDraft.find(".profile-row-input").first().trigger("focus");
                return;
            }

            $body.find(".profile-empty-row").remove();
            const $row = $("<tr>", { class: "profile-draft-row" });
            let cells = [];

            if (section === "career") {
                cells = [
                    fieldCell(selectControl("Sport", "sport_id", true, selectOptions(profileData.options.sports, "id", "name"))),
                    fieldCell(selectControl("Category", "category_id", true, [])),
                    fieldCell(inputControl("Position / Role", "position", "text", false)),
                    fieldCell(inputControl("Qualification", "qualification", "text", false)),
                    fieldCell(selectControl("Team / Club", "team_ref", false, selectOptions(profileData.options.teams, "value", "name"))),
                    fieldCell(selectControl("Organization", "organization_id", false, selectOptions(profileData.options.organizations, "id", "name"))),
                    fieldCell(inputControl("Jersey Number", "jersey_number", "text", false)),
                    fieldCell(inputControl("Club Joining", "club_joining_date", "date", false))
                ];
            } else if (section === "achievements") {
                cells = [
                    fieldCell(selectControl("Sport", "sport_id", true, selectOptions(profileData.options.sports, "id", "name"))),
                    fieldCell(inputControl("Achievement Type", "achievement_type", "text", true)),
                    fieldCell(inputControl("Title", "title", "text", true)),
                    fieldCell(inputControl("Position / Rank", "rank_or_position", "text", false)),
                    fieldCell(inputControl("Event Name", "event_name", "text", false)),
                    fieldCell(inputControl("Event Category", "category_or_division", "text", false)),
                    fieldCell(inputControl("Achievement Date", "achieved_date", "date", true))
                ];
            } else {
                cells = [
                    fieldCell(selectControl("Player Status", "player_status", true, [
                        { value: "Available", label: "Available" },
                        { value: "Unavailable", label: "Unavailable" },
                        { value: "Other", label: "Other" }
                    ])),
                    fieldCell(selectControl("Health Status", "health_status", true, [
                        { value: "Active", label: "Active" },
                        { value: "Injured", label: "Injured" },
                        { value: "Other", label: "Other" }
                    ])),
                    fieldCell(selectControl("Injury Type", "injury_type", false, [
                        { value: "Minor", label: "Minor" },
                        { value: "Major", label: "Major" },
                        { value: "Surgical", label: "Surgical" },
                        { value: "Other", label: "Other" }
                    ])),
                    fieldCell(inputControl("Injured Date", "injured_date", "date", true)),
                    fieldCell(inputControl("Injured Body Part", "injured_body_part", "text", false)),
                    fieldCell(inputControl("Possible Return Date", "expected_return_date", "date", false)),
                    fieldCell(inputControl("Recovered Date", "recovered_date", "date", false)),
                    fieldCell(inputControl("Photo", "photo", "file", false)),
                    fieldCell(inputControl("Doctor Notes", "doctor_notes", "text", false))
                ];
            }

            cells.forEach(function ($cell) {
                $row.append($cell);
            });

            if (section === "career") {
                $row.append($("<td>").append(
                    $("<span>", { class: "badge bg-success" }).text("Active")
                ));
            }

            if (section === "career") {
                const $sport = $row.find('[name="sport_id"]');
                const $category = $row.find('[name="category_id"]');
                function updateCategories() {
                    const selectedSport = String($sport.val() || "");
                    const choices = profileData.options.categories.filter(function (option) {
                        return String(option.sport_id) === selectedSport;
                    }).map(function (option) {
                        return { value: option.id, label: option.name };
                    });
                    const previousValue = $category.val();
                    $category.empty().append($("<option>", { value: "" }).text("Category"));
                    choices.forEach(function (option) {
                        $category.append($("<option>", { value: option.value }).text(option.label));
                    });
                    if (choices.some(function (option) { return String(option.value) === previousValue; })) {
                        $category.val(previousValue);
                    }
                }
                $sport.on("change", updateCategories);
            }

            const $actions = $("<td>");
            const $buttons = $("<div>", { class: "d-inline-flex gap-1 text-nowrap" });
            $buttons.append($("<button>", {
                type: "button",
                class: "btn btn-primary btn-sm profile-save-row",
                "data-section": section,
                "aria-label": "Save row",
                title: "Save row"
            }).append($("<i>", { class: "bi bi-check-lg", "aria-hidden": "true" })));
            $buttons.append($("<button>", {
                type: "button",
                class: "btn btn-outline-secondary btn-sm profile-cancel-row",
                "aria-label": "Cancel row",
                title: "Cancel row"
            }).append($("<i>", { class: "bi bi-x-lg", "aria-hidden": "true" })));
            $actions.append($buttons);
            $row.append($actions);
            $row.children("td").each(function (index) {
                const label = $table.find("thead th").eq(index).text().trim();
                if (label) {
                    $(this).attr("data-label", label);
                }
            });
            if ($insertAfter && $insertAfter.length) {
                $insertAfter.after($row);
            } else {
                $body.prepend($row);
            }
            $row.find(".profile-row-input").first().trigger("focus");
        }

        $(document).on("click", ".profile-add-row", function () {
            if (!profileData) {
                return;
            }

            const section = $(this).data("section");
            if (section === "career" && profileData.career.some(function (item) {
                return item.is_active === "Y";
            })) {
                window.showAppToast(
                    "Deactivate or remove the current active row before adding another sport and category.",
                    "warning"
                );
                return;
            }

            createDraft(section, $(this).closest("tr"));
        });

        $(document).on("click", ".profile-cancel-row", function () {
            loadProfileData();
        });

        $(document).on("click", ".profile-save-row", function () {
            const $row = $(this).closest(".profile-draft-row");
            const fields = {};
            let valid = true;
            $row.find(".profile-row-input").each(function () {
                if (!this.checkValidity()) {
                    this.reportValidity();
                    valid = false;
                    return false;
                }
                fields[this.name] = this.value;
            });
            if (!valid) {
                return;
            }

            const section = $(this).data("section");
            const $button = $(this).prop("disabled", true);

            $.ajax({
                url: endpoint,
                method: "POST",
                dataType: "json",
                data: {
                    action: "add",
                    section: section,
                    person_id: personId,
                    csrf_token: $profile.data("csrf-token"),
                    fields: fields
                }
            }).done(function (response) {
                window.showAppToast(response.message, "success");
                loadProfileData();
            }).fail(function (xhr) {
                showError(xhr.responseJSON && xhr.responseJSON.message);
                $button.prop("disabled", false);
            });
        });

        $(document).on("click", ".profile-remove-row", function () {
            const $button = $(this);
            window.showAppAlert({
                title: "Remove this row?",
                text: "This profile data will be permanently removed.",
                icon: "warning",
                confirmButtonText: "Remove",
                confirmButtonColor: "#dc3545"
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }

                $button.prop("disabled", true);
                $.ajax({
                    url: endpoint,
                    method: "POST",
                    dataType: "json",
                    data: {
                        action: "delete",
                        section: $button.data("section"),
                        row_id: $button.data("row-id"),
                        person_id: personId,
                        csrf_token: $profile.data("csrf-token")
                    }
                }).done(function (response) {
                    window.showAppToast(response.message, "success");
                    loadProfileData();
                }).fail(function (xhr) {
                    showError(xhr.responseJSON && xhr.responseJSON.message);
                    $button.prop("disabled", false);
                });
            });
        });

        $(document).on("change", ".profile-career-status", function () {
            const $toggle = $(this);
            const requestedStatus = $toggle.prop("checked") ? "Y" : "N";
            const previousStatus = requestedStatus === "Y" ? "N" : "Y";
            const $label = $('label[for="' + $toggle.attr("id") + '"]');
            $toggle.prop("disabled", true);

            $.ajax({
                url: endpoint,
                method: "POST",
                dataType: "json",
                data: {
                    action: "toggle_status",
                    section: "career",
                    row_id: $toggle.data("row-id"),
                    status: requestedStatus,
                    person_id: personId,
                    csrf_token: $profile.data("csrf-token")
                }
            }).done(function (response) {
                window.showAppToast(response.message, "success");
                loadProfileData();
            }).fail(function (xhr) {
                $toggle.prop("checked", previousStatus === "Y");
                $label.text(previousStatus === "Y" ? "Active" : "Inactive");
                $toggle.prop("disabled", false);
                showError(xhr.responseJSON && xhr.responseJSON.message);
            });
        });

        loadProfileData();
    });
})(window.jQuery);
