"use strict";

const $ = id => document.getElementById(id);
let classes = [];
let students = [];
let currentRole = "admin";

function listFrom(payload, key) {
    if (Array.isArray(payload)) return payload;
    if (!payload || typeof payload !== "object") return [];
    if (Array.isArray(payload[key])) return payload[key];
    if (Array.isArray(payload.data)) return payload.data;
    if (payload.data && Array.isArray(payload.data[key])) {
        return payload.data[key];
    }
    if (payload.success === false) {
        throw new Error(payload.message || "Unable to load records.");
    }
    return [];
}

async function getList(url, key) {
    const response = await fetch(url, {
        credentials: "same-origin",
        cache: "no-store"
    });
    const payload = await response.json();
    if (!response.ok || payload.success === false) {
        throw new Error(payload.message || "Request failed.");
    }
    return listFrom(payload, key);
}

function classBadge(label) {
    const words = String(label || "").replace(/[·].*$/, "").split(/[\s\-]+/).filter(Boolean);
    if (!words.length) return "•";
    if (/^[A-Z]{1,4}\d*$/.test(words[0])) {
        return (words[0] + (/^\d+$/.test(words[1] || "") ? words[1] : "")).slice(0, 4);
    }
    return words.map(w => /^\d+$/.test(w) ? w : w.charAt(0).toUpperCase()).join("").slice(0, 4);
}

function personInitials(name) {
    const parts = String(name || "").trim().split(/\s+/).filter(Boolean);
    return ((parts[0] || "").charAt(0) + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : "")).toUpperCase() || "•";
}

function classId(item) {
    return String(item.id ?? item.class_id ?? "");
}

function classType(item) {
    return item.class_type === "arabic" ? "arabic" : "conventional";
}

function displayClassLabel(item) {
    return displayClassName(item) +
        (classType(item) === "arabic" ? " · Arabic" : " · Conventional");
}

function className(item) {
    return item.class_name || item.name || item.title ||
           item.className || "Unnamed class";
}

function displayClassName(item) {
    const name = className(item);
    return /^ss\s*1$/i.test(String(name).trim()) ? "SS1 Science" : name;
}

function isConventionalClass(name) {
    const normalized = String(name || "")
        .trim()
        .replace(/[._-]+/g, " ")
        .replace(/\s+/g, " ");

    const compact = normalized.replace(/\s+/g, "").toLowerCase();

    if (/^(?:ss|sss)[1-3]$/.test(compact)) return true;
    if (/^seniorsecondary(?:school)?(?:1|2|3|one|two|three)$/i.test(compact)) return true;

    return /^(?:Pre\s*Nursery\s*[12]|KG(?:\s*[1-3])?|Kindergarten(?:\s*[1-3])?|Nursery\s*[1-3]?|Basic\s*[1-6]|Primary\s*[1-6]|JSS\s*[1-3]|Junior\s*Secondary\s*[1-3]|SSS?\s*[1-3]|Senior\s*Secondary(?:\s*School)?\s*(?:[1-3]|One|Two|Three))$/i.test(normalized);
}

function studentId(item) {
    return String(item.id ?? item.student_id ?? "");
}

function studentName(item) {
    return [item.first_name, item.middle_name, item.last_name]
        .filter(Boolean).join(" ") ||
        item.full_name || item.name || "Unnamed student";
}

function showClasses() {
    $("classesPanel").classList.remove("hidden");
    $("studentsPanel").classList.add("hidden");
    $("backToClasses").textContent = "← Go Back";
}

function renderClasses() {
    const container = $("classesList");
    container.replaceChildren();

    const availableClasses = currentRole === "teacher"
        ? classes
        : classes.filter(item => isConventionalClass(className(item)));

    if (!availableClasses.length) {
        $("classMessage").textContent = "No classes were found.";
        return;
    }

    $("classMessage").textContent = "Choose the class to print.";
    availableClasses.forEach(item => {
        const id = classId(item);
        if (!id) return;

        const button = document.createElement("button");
        button.type = "button";
        button.className = "class-button";

        const title = document.createElement("strong");
        title.textContent = displayClassName(item);
        if (currentRole === "teacher" && classType(item) === "arabic") {
            title.textContent += " · Arabic";
        }
        const hint = document.createElement("small");
        hint.textContent = "View students and print results";

        const badge = document.createElement("span");
        badge.className = "class-badge";
        badge.setAttribute("aria-hidden", "true");
        badge.textContent = classBadge(title.textContent);
        const copy = document.createElement("span");
        copy.className = "class-copy";
        copy.append(title, hint);

        button.append(badge, copy);
        button.addEventListener("click", () => showStudents(item));
        container.append(button);
    });
}

function printStudent(sid, cid, type = "conventional") {
    const params = new URLSearchParams({
        student_id: String(sid),
        class_id: String(cid),
        class_type: "conventional",
        print: "1",
        display_version: "20261106-targeted-student-display-fix"
    });
    if (type === "arabic") params.set("class_type", "arabic");
    window.location.href = "./student-result-print.html?" + params.toString();
}


async function getClassCompletion(classIdValue, classType = "conventional") {
  const response = await fetch(
    "./api/results/class-completion.php?class_type=" + encodeURIComponent(classType) +
      "&class_id=" + encodeURIComponent(classIdValue),
    { credentials: "same-origin", cache: "no-store" }
  );
  const payload = await response.json();

  if (!response.ok || payload.success === false) {
    throw new Error(payload.message || "Unable to verify result completion.");
  }

  return {
    threshold: Number(payload.threshold ?? 95),
    byStudent: new Map(
      (Array.isArray(payload.students) ? payload.students : [])
        .map(item => [String(item.student_id), item])
    )
  };
}

async function printAllEligibleStudents(classIdValue, studentIds, type = "conventional") {
  if (!Array.isArray(studentIds) || studentIds.length === 0) {
    alert("There are no eligible student results to prepare.");
    return;
  }

  // Open synchronously from the user's click so popup blockers do not reject it.
  const popup = window.open("", "_blank");
  if (!popup) {
    alert("Please allow pop-ups to preview and print the class results.");
    return;
  }

  const button = $("printAllEligibleButton");
  button.disabled = true;
  button.textContent = "Preparing results…";
  const frames = [];
  const printDocument = popup.document;
  printDocument.open();
  printDocument.write(`<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<base href="${location.origin}/">
<title>Class Results | MARKAZ</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Figtree:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="/css/app-watermark.css">
<link rel="stylesheet" href="/css/website-image-polish.css">
<link rel="stylesheet" href="/css/standard-page-heading.css">
<link rel="stylesheet" href="/css/student-result.css" media="screen">
<link rel="stylesheet" href="/css/student-result-print.css" media="print">
<style>
html,body{margin:0;min-height:100%;background:#eef3ef}
.batch-print-toolbar{position:sticky;top:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;background:#fff;border-bottom:1px solid #dbe7df;box-shadow:0 2px 12px rgba(15,23,42,.08);font:600 14px Figtree,Arial,sans-serif}
.batch-print-actions{display:flex;gap:8px;flex-wrap:wrap}
.batch-print-toolbar button{min-height:40px;border:0;border-radius:9px;padding:9px 15px;background:#166534;color:#fff;font-weight:700}
.batch-print-toolbar button.secondary{background:#e8eee9;color:#173b2a}
#batchResults{padding:18px}
.batch-result-page{display:block;min-height:100vh;margin:0 auto 18px;background:#fff;break-after:page;page-break-after:always}
.batch-result-page:last-child{break-after:auto;page-break-after:auto}
@media print{html,body{height:auto!important;min-height:0!important;overflow:visible!important;background:#fff!important}.batch-print-toolbar{display:none!important}#batchResults{padding:0!important}.batch-result-page{min-height:0!important;margin:0!important;break-after:page;page-break-after:always}.batch-result-page:last-child{break-after:auto;page-break-after:auto}}
</style>
</head>
<body>
<div class="batch-print-toolbar" id="batchPrintToolbar">
  <span id="batchPrintStatus">Preparing eligible student results…</span>
  <div class="batch-print-actions">
    <button type="button" id="batchPrintButton" disabled>Print / Save as PDF</button>
    <button type="button" class="secondary" id="batchCloseButton">Close</button>
  </div>
</div>
<main id="batchResults"><p>Loading student results. Please wait…</p></main>
</body>
</html>`);
  printDocument.close();

  const waitForResult = frame => new Promise((resolve, reject) => {
    let observer = null;
    let observedBody = null;
    let settled = false;
    const timeout = window.setTimeout(() => {
      finish(reject, new Error("A student's result did not finish loading. Please try again."));
    }, 45000);

    const finish = (callback, value) => {
      if (settled) return;
      settled = true;
      window.clearTimeout(timeout);
      observer?.disconnect();
      frame.removeEventListener("load", attachAndCheck);
      frame.removeEventListener("error", handleError);
      callback(value);
    };

    const check = () => {
      const body = frame.contentDocument?.body;
      if (!body) return;
      if (body.dataset.resultReady === "true") {
        finish(resolve);
        return;
      }
      // A navigation replaces the initial about:blank body. Observe the new body.
      if (observedBody !== body) {
        observer?.disconnect();
        observedBody = body;
        observer = new MutationObserver(check);
        observer.observe(body, {
          attributes: true,
          attributeFilter: ["data-result-ready"]
        });
      }
    };

    const attachAndCheck = () => check();
    const handleError = () => finish(reject, new Error("A student result page could not be loaded."));
    frame.addEventListener("load", attachAndCheck);
    frame.addEventListener("error", handleError);
    attachAndCheck();
  });

  try {
    const pendingResults = [];
    for (const sid of studentIds) {
      const frame = document.createElement("iframe");
      frame.hidden = true;
      frame.setAttribute("aria-hidden", "true");
      const frameParams = new URLSearchParams({
        student_id: String(sid),
        class_id: String(classIdValue),
        class_type: "conventional",
        print: "1"
      });
      if (type === "arabic") frameParams.set("class_type", "arabic");
      frame.src = "./student-result-print.html?" + frameParams.toString();

      // Attach load/ready observers BEFORE inserting the iframe. This closes the
      // fast-load race that could leave the popup empty while waiting on old body nodes.
      const $ready = waitForResult(frame);
      document.body.appendChild(frame);
      frames.push(frame);
      pendingResults.push($ready);
    }

    const status = printDocument.getElementById("batchPrintStatus");
    status.textContent = "Loading " + studentIds.length + " eligible student results…";
    await Promise.all(pendingResults);

    const blockedFrame = frames.find(frame =>
      frame.contentDocument?.body?.classList.contains("result-print-blocked")
    );
    if (blockedFrame) {
      throw new Error("At least one selected result is not eligible to print. Only students meeting the configured completion threshold can be printed.");
    }

    const target = printDocument.getElementById("batchResults");
    target.replaceChildren();
    for (const frame of frames) {
      const source = frame.contentDocument?.querySelector("main.student-result-page");
      if (!source) throw new Error("A rendered student result could not be found.");
      const page = source.cloneNode(true);
      page.classList.add("batch-result-page");
      page.querySelectorAll("img").forEach(img => { img.loading = "eager"; });
      target.appendChild(page);
    }

    await Promise.all(Array.from(target.images).map(img =>
      img.complete ? Promise.resolve() : new Promise(resolve => {
        img.addEventListener("load", resolve, { once: true });
        img.addEventListener("error", resolve, { once: true });
      })
    ));
    if (printDocument.fonts?.ready) await printDocument.fonts.ready;

    const toolbar = printDocument.getElementById("batchPrintToolbar");
    const printButton = printDocument.getElementById("batchPrintButton");
    const closeButton = printDocument.getElementById("batchCloseButton");
    status.textContent = studentIds.length + " eligible results ready · one student per page.";
    printButton.disabled = false;
    printButton.addEventListener("click", () => {
      toolbar.hidden = true;
      popup.focus();
      popup.print();
    });
    popup.addEventListener("afterprint", () => {
      toolbar.hidden = false;
    });
    closeButton.addEventListener("click", () => popup.close());
    popup.focus();
  } catch (error) {
    const status = printDocument.getElementById("batchPrintStatus");
    if (status) status.textContent = error.message || "Unable to prepare all eligible results.";
    console.error("Print all results failed:", error);
  } finally {
    frames.forEach(frame => frame.remove());
    button.disabled = false;
    button.textContent = "Print All Eligible";
  }
}

async function showStudents(selectedClass) {
  $("classesPanel").classList.add("hidden");
  $("studentsPanel").classList.remove("hidden");
  $("backToClasses").textContent = "← Go Back";
  $("selectedClassTitle").textContent = displayClassLabel(selectedClass);

  const id = classId(selectedClass);
  const selectedType = classType(selectedClass);
  const matching = students.filter(item =>
    String(item.class_id ?? item.main_class_id ?? "") === id &&
    classType(item) === selectedType
  );
  const container = $("studentsList");
  container.replaceChildren();

  const countChip = $("studentCount");
  if (countChip) {
    countChip.textContent = matching.length + (matching.length === 1 ? " student" : " students");
    countChip.hidden = false;
  }
  const searchBox = $("studentSearch");
  if (searchBox) searchBox.value = "";

  $("studentMessage").textContent = matching.length
    ? "Checking each student's results and print eligibility…"
    : "No students were found for this class.";

  const rows = new Map();
  const printAllButton = $("printAllEligibleButton");
  printAllButton.hidden = true;
  printAllButton.disabled = true;

  matching.forEach(item => {
    const sid = studentId(item);
    if (!sid) return;

    const row = document.createElement("div");
    row.className = "student";

    const details = document.createElement("div");
    details.style.cssText = "display:flex;flex-direction:column;gap:5px;min-width:0;flex:1;";

    const name = document.createElement("span");
    name.className = "student-name";
    name.textContent = studentName(item);

    const status = document.createElement("span");
    status.style.cssText = "font-size:0.85rem;line-height:1.45;overflow-wrap:anywhere;";
    status.textContent = "Checking eligibility…";

    const missing = document.createElement("span");
    missing.style.cssText = "font-size:0.8rem;line-height:1.4;overflow-wrap:anywhere;";
    missing.textContent = "";

    const button = document.createElement("button");
    button.type = "button";
    button.textContent = "Checking…";
    button.disabled = true;
    button.addEventListener("click", () => {
      if (!button.disabled) printStudent(sid, id, selectedType);
    });

    details.append(name, status, missing);
    const avatar = document.createElement("span");
    avatar.className = "student-avatar";
    avatar.setAttribute("aria-hidden", "true");
    avatar.textContent = personInitials(name.textContent);
    row.dataset.state = "checking";

    row.append(avatar, details, button);
    container.append(row);
    rows.set(sid, { status, missing, button, row });
  });

  if (!matching.length) return;

  try {
    const completion = selectedType === "arabic"
      ? await getClassCompletion(id, "arabic")
      : await getClassCompletion(id, "conventional");

    // Ignore a late response if the user has navigated to another class.
    if ($("selectedClassTitle").textContent !== displayClassLabel(selectedClass)) return;

    const eligibleIds = [];
    rows.forEach(({ status, missing, button, row }, sid) => {
      const item = completion.byStudent.get(sid);

      if (!item) {
        status.textContent = "Eligibility could not be verified — printing disabled.";
        status.style.color = "#b42318";
        row.dataset.state = "error";
        button.textContent = "Unavailable";
        return;
      }

      const percentage = Number(item.percentage);
      const threshold = Number(item.threshold ?? completion.threshold);
      const eligible = item.eligible === true || item.eligible === 1 || item.eligible === "1";

      status.textContent = eligible
        ? `Eligible to print · Completion ${percentage}% (required ${threshold}%)`
        : `Not eligible to print · Completion ${percentage}% (required ${threshold}%)`;
      status.style.color = eligible ? "#18794e" : "#b42318";
      row.dataset.state = eligible ? "eligible" : "blocked";

      const missingFields = Array.isArray(item.missing_fields)
        ? item.missing_fields
        : [];

      missing.textContent = missingFields.length
        ? "Missing: " + missingFields.join(", ")
        : (eligible ? "All required fields are complete." : "Required fields remain incomplete.");

      button.disabled = !eligible;
      button.textContent = eligible ? "Print Results" : "Incomplete";
      if (eligible) eligibleIds.push(sid);
    });

    printAllButton.hidden = eligibleIds.length === 0;
    printAllButton.disabled = eligibleIds.length === 0;
    printAllButton.textContent = "Print All Eligible (" + eligibleIds.length + ")";
    printAllButton.onclick = () => selectedType === "arabic"
      ? printAllEligibleStudents(id, eligibleIds, "arabic")
      : printAllEligibleStudents(id, eligibleIds);
    $("studentMessage").textContent =
      "Only students meeting the configured result-entry completion threshold can be printed. Each eligible student will print on a separate page.";
  } catch (error) {
    rows.forEach(({ status, button, row }) => {
      row.dataset.state = "error";
      status.textContent = "Eligibility could not be verified — printing disabled.";
      status.style.color = "#b42318";
      button.disabled = true;
      button.textContent = "Unavailable";
    });
    $("studentMessage").textContent =
      "Could not verify completion. Students are still listed, but printing stays disabled until verification works.";
    console.error("Class completion check failed:", error);
  }
}

const studentSearchBox = $("studentSearch");
if (studentSearchBox) {
    studentSearchBox.addEventListener("input", () => {
        const term = studentSearchBox.value.trim().toLowerCase();
        $("studentsList").querySelectorAll(".student").forEach(row => {
            row.hidden = Boolean(term) && !row.textContent.toLowerCase().includes(term);
        });
    });
}

$("backToClasses").addEventListener("click", () => {
    if (!$("studentsPanel").classList.contains("hidden")) {
        showClasses();
    } else {
        window.location.href = "./dashboard.html";
    }
});

async function initialize() {
    try {
        const identityResponse = await fetch("./api/auth/me.php", {
            credentials: "same-origin",
            cache: "no-store"
        });
        const identity = await identityResponse.json();
        if (!identityResponse.ok || !identity.success || !identity.admin) {
            throw new Error(identity.message || "Please sign in again.");
        }
        currentRole = identity.admin.role || "";

        const results = await Promise.all([
            getList("./api/classes/list.php", "classes"),
            getList("./api/students/list.php", "students")
        ]);
        classes = results[0];
        students = results[1];
        renderClasses();
    } catch (error) {
        $("classMessage").textContent =
            error.message || "Unable to load classes and students.";
    }
}

const directParams = new URLSearchParams(window.location.search);
if (directParams.get("student_id") && directParams.get("class_id")) {
    $("classesPanel").classList.add("hidden");
    $("studentsPanel").classList.add("hidden");
    printStudent(
        directParams.get("student_id"),
        directParams.get("class_id"),
        directParams.get("class_type") === "arabic" ? "arabic" : "conventional"
    );
} else {
    initialize();
}
