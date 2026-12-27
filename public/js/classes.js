const classesTableBody = document.getElementById("classesTableBody");
const classCount = document.getElementById("classCount");
const classSearch = document.getElementById("classSearch");
const classStatusFilter = document.getElementById("classStatusFilter");

const classModal = document.getElementById("classModal");
const classForm = document.getElementById("classForm");

let classRecords = [];
let editingClassType = "conventional";


/* ================================
   LOAD CLASSES
================================ */

async function loadClasses() {
    try {
        const response = await fetch("./api/classes/list.php", {
            credentials: "same-origin"
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(
                data.message || "Unable to load classes."
            );
        }

        classRecords = data.classes || [];

        const totalClassesStat = document.getElementById("totalClassesStat");
        const activeClassesStat = document.getElementById("activeClassesStat");
        const totalStudentsStat = document.getElementById("totalStudentsStat");

        const totalClasses = classRecords.length;
        const activeClasses = classRecords.filter(
            classItem => Number(classItem.is_active) === 1
        ).length;
        const totalStudents = Number.isFinite(Number(data.total_students))
            ? Number(data.total_students)
            : classRecords.reduce(
                (sum, classItem) => sum + Number(classItem.student_count || 0),
                0
            );

        if (totalClassesStat) totalClassesStat.textContent = totalClasses;
        if (activeClassesStat) activeClassesStat.textContent = activeClasses;
        if (totalStudentsStat) totalStudentsStat.textContent = totalStudents;

        renderClasses();

    } catch (error) {

        classesTableBody.innerHTML = `
            <tr>
                <td colspan="6" class="empty-state">
                    ${escapeHtml(error.message)}
                </td>
            </tr>
        `;

        classCount.textContent = "0 Classes";
    }
}


/* ================================
   RENDER CLASSES
================================ */

function renderClasses() {

    const searchTerm =
        classSearch.value.trim().toLowerCase();

    const status =
        classStatusFilter.value;

    const filtered =
        classRecords.filter(classItem => {

            const name =
                String(classItem.name || "")
                    .toLowerCase();

            const group =
                String(classItem.level_group || "")
                    .toLowerCase();

            const matchesSearch =
                !searchTerm ||
                name.includes(searchTerm) ||
                group.includes(searchTerm);

            const matchesStatus =
                status === "" ||
                String(classItem.is_active) === status;

            return matchesSearch && matchesStatus;
        });


    classCount.textContent =
        `${filtered.length} ${
            filtered.length === 1
                ? "Class"
                : "Classes"
        }`;


    if (!filtered.length) {

        classesTableBody.innerHTML = `
            <tr>
                <td colspan="6" class="empty-state">
                    No classes found.
                </td>
            </tr>
        `;

        return;
    }


    classesTableBody.innerHTML =
        filtered.map(classItem => {

            const active =
                Number(classItem.is_active) === 1;
            const classType = classItem.class_type === "arabic"
                ? "arabic"
                : "conventional";
            const isArabicClass = classType === "arabic";
            const actions =
                '<button type="button" class="class-action-button edit-class-button" data-class-id="' + classItem.id + '" data-class-type="' + classType + '">Edit</button>'
                + '<button type="button" class="class-action-button class-toggle-button" data-class-id="' + classItem.id + '" data-class-type="' + classType + '">' + (active ? "Deactivate" : "Activate") + '</button>'
                + '<details class="record-more-actions"><summary aria-label="More class actions">⋯</summary><div class="record-more-actions-menu"><button type="button" class="delete-class-button" data-class-id="' + classItem.id + '" data-class-type="' + classType + '">Delete</button></div></details>';

            return `
                <tr>

                    <td>
                        <a
                            href="./class.html?id=${encodeURIComponent(classItem.id)}&class_type=${classType}"
                            class="class-name class-name-link">
                            ${escapeHtml(classItem.name)}
                        </a>
                    </td>

                    <td>
                        <span class="class-group">
                            ${escapeHtml(
                                classItem.level_group || (isArabicClass ? "Arabic" : "—")
                            )}
                        </span>
                    </td>

                    <td>
                        ${escapeHtml(classItem.sort_order)}
                    </td>

                    <td>
                        <span class="student-count-badge">
                            ${escapeHtml(classItem.student_count ?? 0)}
                        </span>
                    </td>

                    <td>
                        <span class="class-status ${
                            active ? "active" : "inactive"
                        }">
                            ${active ? "Active" : "Inactive"}
                        </span>
                    </td>

                    <td><div class="class-actions">${actions}</div></td>

                </tr>
            `;

        }).join("");
}


/* ================================
   OPEN CLASS MODAL
================================ */

function openClassModal(classItem = null) {

    classForm.reset();
    editingClassType = classItem?.class_type === "arabic" ? "arabic" : "conventional";
    const levelGroupField = document.getElementById("classLevelGroup")?.closest(".form-field");
    if (levelGroupField) levelGroupField.hidden = editingClassType === "arabic";

    document.getElementById("classId").value =
        classItem?.id || "";

    document.getElementById("className").value =
        classItem?.name || "";

    document.getElementById("classLevelGroup").value =
        classItem?.level_group || "";

        classItem?.memorization_portion || "";

    document.getElementById("classSortOrder").value =
        classItem?.sort_order ?? 0;

    document.getElementById("classStatus").value =
        String(classItem?.is_active ?? 1);


    const editing = Boolean(classItem);

    document.getElementById("classModalTitle").textContent =
        editing ? "Edit Class" : "Add Class";

    document.getElementById("classModalDescription").textContent =
        editing
            ? "Update the class information."
            : "Create a new academic class.";


    classModal.hidden = false;

    document.body.style.overflow = "hidden";

    document.getElementById("className").focus();
}


/* ================================
   CLOSE MODAL
================================ */

function closeClassModalWindow() {

    classModal.hidden = true;

    document.body.style.overflow = "";
}


document
    .getElementById("addClassButton")
    .addEventListener("click", () => {
        openClassModal();
    });


document
    .getElementById("closeClassModal")
    .addEventListener("click", closeClassModalWindow);


document
    .getElementById("cancelClassButton")
    .addEventListener("click", closeClassModalWindow);


classModal.addEventListener("click", event => {

    if (event.target === classModal) {
        closeClassModalWindow();
    }

});


document.addEventListener("keydown", event => {

    if (
        event.key === "Escape" &&
        !classModal.hidden
    ) {
        closeClassModalWindow();
    }

});


/* ================================
   SAVE CLASS
================================ */

classForm.addEventListener("submit", async event => {

    event.preventDefault();

    const saveButton =
        document.getElementById("saveClassButton");

    const id =
        document.getElementById("classId").value;

    const formData =
        new FormData(classForm);

    const endpoint = id
        ? (editingClassType === "arabic"
            ? "./api/arabic-classes/update.php"
            : "./api/classes/update.php")
        : "./api/classes/create.php";


    saveButton.disabled = true;

    saveButton.textContent =
        id ? "Saving..." : "Creating...";


    try {

        const response =
            await fetch(endpoint, {
                method: "POST",
                body: formData,
                credentials: "same-origin"
            });


        const data =
            await response.json();


        if (!response.ok || !data.success) {
            throw new Error(
                data.message ||
                "Unable to save class."
            );
        }


        closeClassModalWindow();

        await loadClasses();


    } catch (error) {

        alert(error.message);


    } finally {

        saveButton.disabled = false;

        saveButton.textContent =
            id ? "Save Changes" : "Save Class";
    }

});


/* ================================
   TABLE ACTIONS
================================ */

classesTableBody.addEventListener("click", event => {

    const editButton =
        event.target.closest(".edit-class-button");

    const toggleButton =
        event.target.closest(".class-toggle-button");
    const deleteButton =
        event.target.closest(".delete-class-button");


    if (editButton) {

        const classItem =
            classRecords.find(item =>
                String(item.id) === String(editButton.dataset.classId)
                && (item.class_type === "arabic" ? "arabic" : "conventional") === editButton.dataset.classType
            );


        if (classItem) {
            openClassModal(classItem);
        }

        return;
    }


    if (toggleButton) {
        toggleClassStatus(
            toggleButton.dataset.classId,
            toggleButton.dataset.classType
        );
        return;
    }

    if (deleteButton) {
        deleteClassRecord(deleteButton.dataset.classId, deleteButton.dataset.classType);
    }

});


/* ================================
   TOGGLE STATUS
================================ */

async function deleteClassRecord(classId, classType = "conventional") {
    const classItem = classRecords.find(item =>
        String(item.id) === String(classId)
        && (item.class_type === "arabic" ? "arabic" : "conventional") === classType
    );
    if (!classItem) return;

    const studentCount = Number(classItem.student_count || 0);
    const detail = studentCount > 0
        ? ` This class currently has ${studentCount} active students; their profiles and historical records will remain preserved.`
        : " Historical academic records linked to this class will remain preserved.";
    if (!window.confirm(`Remove "${classItem.name}" from active class management?${detail}`)) return;

    const formData = new FormData();
    formData.append("id", classId);
    formData.append("class_type", classType);
    try {
        const response = await fetch("./api/classes/delete.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin"
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || "Unable to delete class.");
        await loadClasses();
        window.alert(data.message);
    } catch (error) {
        window.alert(error.message || "Unable to delete class.");
    }
}

async function toggleClassStatus(classId, classType = "conventional") {

    const classItem =
        classRecords.find(item =>
            String(item.id) === String(classId)
            && (item.class_type === "arabic" ? "arabic" : "conventional") === classType
        );


    if (!classItem) {
        return;
    }


    const active =
        Number(classItem.is_active) === 1;

    const action =
        active ? "deactivate" : "activate";


    const confirmed =
        confirm(
            `Are you sure you want to ${action} ${classItem.name}?`
        );


    if (!confirmed) {
        return;
    }


    const formData =
        new FormData();

    formData.append("id", classId);


    try {

        const response =
            await fetch(
                classType === "arabic"
                    ? "./api/arabic-classes/toggle-status.php"
                    : "./api/classes/toggle-status.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin"
                }
            );


        const data =
            await response.json();


        if (!response.ok || !data.success) {
            throw new Error(
                data.message ||
                "Unable to change class status."
            );
        }


        await loadClasses();


    } catch (error) {

        alert(error.message);
    }

}


/* ================================
   FILTERS
================================ */

classSearch.addEventListener(
    "input",
    renderClasses
);


classStatusFilter.addEventListener(
    "change",
    renderClasses
);


/* ================================
   HTML ESCAPE
================================ */

function escapeHtml(value) {

    return String(value ?? "")
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;")
        .replaceAll("'", "&#039;");
}


/* ================================
   START
================================ */

loadClasses();

document.addEventListener("click", (event) => {
    const button = event.target.closest(".manage-subjects-button");

    if (!button) {
        return;
    }

    const classId = Number(button.dataset.classId);

    if (!classId) {
        return;
    }

    window.location.href =
        `./class-subjects/index.html?class_id=${encodeURIComponent(classId)}`;
});
