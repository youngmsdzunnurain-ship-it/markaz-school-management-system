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

function copyLiveFormControlState(source, clone) {
  const sourceControls = source.querySelectorAll("input, select, textarea");
  const clonedControls = clone.querySelectorAll("input, select, textarea");

  sourceControls.forEach((sourceControl, index) => {
    const clonedControl = clonedControls[index];
    if (!clonedControl) return;

    if (sourceControl.tagName === "SELECT") {
      Array.from(sourceControl.options).forEach((sourceOption, optionIndex) => {
        const clonedOption = clonedControl.options[optionIndex];
        if (clonedOption) clonedOption.selected = sourceOption.selected;
      });
      clonedControl.value = sourceControl.value;
    } else if (sourceControl.tagName === "INPUT") {
      clonedControl.value = sourceControl.value;
      clonedControl.checked = sourceControl.checked;
    } else if (sourceControl.tagName === "TEXTAREA") {
      clonedControl.value = sourceControl.value;
    }
  });
}

async function printAllEligibleStudents(classIdValue, studentIds, type = "conventional") {
  const uniqueStudentIds = Array.isArray(studentIds)
    ? Array.from(new Set(
        studentIds
          .filter(id => id !== null && id !== undefined && String(id).trim() !== "")
          .map(id => String(id).trim())
      ))
    : [];
  if (!Array.isArray(studentIds) || uniqueStudentIds.length === 0) {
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
<link rel="stylesheet" href="/css/website-image-polish.css">
<link rel="stylesheet" href="/css/standard-page-heading.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="/css/student-result.css?v=20261221-behaviour-scroll1" media="screen">
<link rel="stylesheet" href="/css/student-result-print.css?v=20261221-batch-page-fit1" media="print">
<style>
html,body{margin:0;min-height:100%;background:#eef3ef}
.batch-print-toolbar{position:sticky;top:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;background:#fff;border-bottom:1px solid #dbe7df;box-shadow:0 2px 12px rgba(15,23,42,.08);font:600 14px Figtree,Arial,sans-serif}
.batch-print-actions{display:flex;gap:8px;flex-wrap:wrap}
.batch-print-toolbar button{min-height:40px;border:0;border-radius:9px;padding:9px 15px;background:#166534;color:#fff;font-weight:700}
.batch-print-toolbar button.secondary{background:#e8eee9;color:#173b2a}
#batchResults{padding:18px}
.batch-loading-screen{min-height:calc(100vh - 70px);display:grid;place-items:center;padding:32px 18px;box-sizing:border-box;text-align:center;font-family:Figtree,Arial,sans-serif;color:#173b2a}
.batch-loading-content{width:min(100%,420px);display:flex;flex-direction:column;align-items:center;gap:16px;padding:30px 24px;border:1px solid #dce9df;border-radius:22px;background:rgba(255,255,255,.94);box-shadow:0 18px 50px rgba(22,101,52,.10)}
.batch-loading-logo{display:block;width:124px;height:124px;object-fit:contain;border-radius:50%;filter:drop-shadow(0 12px 18px rgba(22,101,52,.18));animation:markazLogoLift 2.8s ease-in-out infinite}
.batch-loading-title{margin:0;font-size:20px;font-weight:800;letter-spacing:.01em;color:#14532d}
.batch-loading-copy{margin:0;color:#587263;font-size:14px;line-height:1.6}
.batch-loading-track{width:min(100%,260px);height:6px;overflow:hidden;border-radius:99px;background:#e5eee7}
.batch-loading-track::after{content:"";display:block;width:42%;height:100%;border-radius:inherit;background:linear-gradient(90deg,#166534,#b48a2a,#166534);animation:markazLoadingSweep 1.8s ease-in-out infinite}
@keyframes markazLogoLift{0%,100%{transform:translateY(0) scale(1)}50%{transform:translateY(-10px) scale(1.035)}}
@keyframes markazLoadingSweep{0%{transform:translateX(-110%)}100%{transform:translateX(350%)}}
@media(prefers-reduced-motion:reduce){.batch-loading-logo,.batch-loading-track::after{animation:none!important}}
.batch-print-error{max-width:620px;margin:12vh auto;padding:24px;border:1px solid #f1c7c3;border-radius:16px;background:#fff8f7;color:#7f1d1d;font:500 15px/1.6 Figtree,Arial,sans-serif}
.batch-result-page{display:block;min-height:100vh;margin:0 auto 18px;background:#fff;break-after:page;page-break-after:always}
.batch-result-page:last-child{break-after:auto;page-break-after:auto}
@media print{html,body{height:100%!important;min-height:100%!important;overflow:visible!important;background:#fff!important}.batch-print-toolbar{display:none!important}#batchResults{height:100%!important;padding:0!important}:root{--k:.75!important}
/* Recompute derived print units on EACH cloned report. Setting --k on the page alone is insufficient because --u/--p are computed at :root. */
.batch-result-page{height:100%!important;min-height:100%!important;margin:0!important;break-after:page!important;page-break-after:always!important;--k:.79!important;--u:calc(1mm * var(--k));--p:calc(1pt * var(--k))!important}
.batch-result-page:has(.student-results-table tbody tr:nth-child(13)){--k:.74!important}
@media(max-height:283mm){.batch-result-page{--k:.75!important}.batch-result-page:has(.student-results-table tbody tr:nth-child(13)){--k:.71!important}}
.batch-result-page:last-child{break-after:auto!important;page-break-after:auto!important}
/* The 12-subject spacing rule must be evaluated per report, not once for the whole batch document. */
.batch-result-page:not(:has(.student-results-table tbody tr:nth-child(13))) #studentReportCard .student-results-table td{padding-top:calc(1.05 * var(--u))!important;padding-bottom:calc(1.05 * var(--u))!important}
/* The shared print stylesheet owns the only report-card watermark. Page boxes use the active paper area's full height. */
/* In batch output, center the watermark against the physical print page, not the report card's content box. This changes only the watermark layer; report content and alignment remain untouched. */
.batch-result-page #studentReportCard::before{position:fixed!important;top:50%!important;left:50%!important}
html::before,html body::before,html::after,html body::after{content:none!important;display:none!important}
.student-result-page::before,.student-result-page::after,.batch-result-page::before,.batch-result-page::after{content:none!important;display:none!important}.batch-result-page:last-child{break-after:auto;page-break-after:auto}}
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
<main id="batchResults">
  <section class="batch-loading-screen" role="status" aria-live="polite" aria-label="Preparing student results">
    <div class="batch-loading-content">
      <img class="batch-loading-logo" src="/assets/images/markaz-logo.jpg" alt="MARKAZ school logo">
      <h1 class="batch-loading-title">Preparing Class Results</h1>
      <p class="batch-loading-copy" id="batchLoadingMessage">Please wait while we carefully prepare each eligible student's report.</p>
      <span class="batch-loading-track" aria-hidden="true"></span>
    </div>
  </section>
</main>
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
    for (const sid of uniqueStudentIds) {
      const frame = document.createElement("iframe");
      // Size each hidden frame to exactly one Letter page (8.5in x 11in = 816 x 1056 px), so the
      // page is laid out the same way as the single-student print. Kept off-screen.
      frame.style.cssText = "position:fixed;left:-10000px;top:0;width:816px;height:1056px;border:0;visibility:hidden;";
      frame.setAttribute("aria-hidden", "true");
      frame.hidden = true;
      frame.setAttribute("aria-hidden", "true");
      const frameParams = new URLSearchParams({
        student_id: String(sid),
        class_id: String(classIdValue),
        class_type: "conventional",
        print: "1"
      });
      if (type === "arabic") frameParams.set("class_type", "arabic");
      // Attach load/ready observers BEFORE starting iframe navigation. Assigning
      // src can begin loading immediately, even before the iframe is inserted.
      const $ready = waitForResult(frame);
      frame.src = "./student-result-print.html?" + frameParams.toString();
      document.body.appendChild(frame);
      frames.push(frame);
      pendingResults.push($ready);
    }

    const status = printDocument.getElementById("batchPrintStatus");
    status.textContent = "Loading " + uniqueStudentIds.length + " eligible student results…";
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
      copyLiveFormControlState(source, page);
      page.classList.add("batch-result-page");
      // Remove on-screen controls (Go Back, Edit, Print buttons) from the print copy.
      page.querySelectorAll("header.result-page-header, .result-page-header, button, .screen-only").forEach(el => el.remove());
      page.querySelectorAll("img").forEach(img => { img.loading = "eager"; });
      target.appendChild(page);
    }

    await Promise.all(Array.from(target.querySelectorAll("img")).map(img =>
      img.complete ? Promise.resolve() : new Promise(resolve => {
        img.addEventListener("load", resolve, { once: true });
        img.addEventListener("error", resolve, { once: true });
      })
    ));
    if (printDocument.fonts?.ready) await printDocument.fonts.ready;

    const toolbar = printDocument.getElementById("batchPrintToolbar");
    const printButton = printDocument.getElementById("batchPrintButton");
    const closeButton = printDocument.getElementById("batchCloseButton");
    status.textContent = uniqueStudentIds.length + " eligible results ready · one student per page.";
    printButton.disabled = false;
    printButton.addEventListener("click", () => {
      toolbar.hidden = true;
      try {
        popup.focus();
        popup.print();
      } catch (error) {
        // Some mobile browsers reject scripted printing. Restore the preview
        // controls instead of leaving the user with a blank page.
        toolbar.hidden = false;
        status.textContent = "The print dialog could not be opened: " +
          (error?.message || "your browser blocked printing") +
          ". Use your browser menu to choose Print or Save as PDF.";
        status.setAttribute("role", "alert");
        console.error("Batch result print dialog failed:", error);
      }
    });
    popup.addEventListener("afterprint", () => {
      toolbar.hidden = false;
    });
    closeButton.addEventListener("click", () => popup.close());
    popup.focus();
  } catch (error) {
    const status = printDocument.getElementById("batchPrintStatus");
    if (status) status.textContent = error.message || "Unable to prepare all eligible results.";
    const target = printDocument.getElementById("batchResults");
    if (target) {
      const errorPanel = printDocument.createElement("section");
      errorPanel.className = "batch-print-error";
      errorPanel.setAttribute("role", "alert");
      const heading = printDocument.createElement("h2");
      heading.textContent = "We couldn't prepare the class preview";
      const message = printDocument.createElement("p");
      message.textContent = error.message || "Unable to prepare all eligible results. Please close this window and try again.";
      errorPanel.append(heading, message);
      target.replaceChildren(errorPanel);
    }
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
  const matching = Array.from(new Map(
    students
      .filter(item =>
        String(item.class_id ?? item.main_class_id ?? "") === id &&
        classType(item) === selectedType
      )
      .filter(item => studentId(item))
      .map(item => [studentId(item), item])
  ).values());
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
