/* ============================================================
   app.js — Application bootstrap and global chrome interactions
   ============================================================ */
(function (global) {
  "use strict";
  const DSS = global.DSS;
  const esc = DSS.escape;

  function openSidebar() {
    const sidebar = DSS.$("#sidebar");
    const overlay = DSS.$("#sidebarOverlay");
    const btn = DSS.$("#menuBtn");
    if (!sidebar) return;
    sidebar.classList.add("is-open");
    if (overlay) overlay.hidden = false;
    if (btn) btn.setAttribute("aria-expanded", "true");
  }

  function closeSidebar() {
    const sidebar = DSS.$("#sidebar");
    const overlay = DSS.$("#sidebarOverlay");
    const btn = DSS.$("#menuBtn");
    if (sidebar) sidebar.classList.remove("is-open");
    if (overlay) overlay.hidden = true;
    if (btn) btn.setAttribute("aria-expanded", "false");
  }

  function updateNavCounts() {
    const apply = function (students, evaluations) {
      const s = DSS.$('[data-nav-count="students"]');
      const e = DSS.$('[data-nav-count="evaluation"]');
      if (s) s.textContent = String(students.length);
      if (e) e.textContent = String(evaluations.length);
    };
    if (DSS.data.isMock()) {
      apply(DSS.storage.get("students", []), DSS.storage.get("evaluations", []));
    } else {
      Promise.all([DSS.data.students.list(), DSS.data.evaluations.list()])
        .then(function (values) { apply(values[0], values[1]); })
        .catch(function () {});
    }
  }

  async function showActivity() {
    let activity = DSS.data.activity().slice(0, 12);
    if (!DSS.data.isMock()) {
      try { activity = (await DSS.data.dashboard.get()).activity.slice(0, 12); }
      catch (error) { DSS.notify.error(error.message, "Could not load activity"); return; }
    }
    DSS.modal.open({
      title: "Recent activity",
      subtitle: DSS.data.isMock() ? "Local prototype activity log" : "Recent backend activity",
      size: "lg",
      hideFooter: true,
      body: activity.length
        ? '<div class="activity-list">' + activity.map(function (a) {
          return '<div class="activity-item"><span class="activity-item__icon">' + DSS.icon("activity") + "</span>" +
            '<div class="activity-item__body"><p>' + a.text + '</p><small>' + DSS.formatDateTime(a.at) + "</small></div></div>";
        }).join("") + "</div>"
        : DSS.ui.emptyState({ icon: "activity", title: "No activity", message: "Actions you perform will appear here." })
    });
  }

  function showProfile() {
    DSS.modal.open({
      title: "Project information",
      subtitle: DSS.config.organization,
      size: "sm",
      hideFooter: true,
      body: '<div class="eval-meta">' +
        '<div class="eval-meta__row"><span>Application</span><strong>Decision Support System</strong></div>' +
        '<div class="eval-meta__row"><span>Method</span><strong>Weighted Sum Model</strong></div>' +
        '<div class="eval-meta__row"><span>Data source</span><strong>' + esc(DSS.data.modeLabel()) + "</strong></div>" +
        '<div class="eval-meta__row"><span>Scope</span><strong>' + (DSS.data.isMock() ? "Frontend prototype" : "Frontend connected to PHP API") + '</strong></div></div>' +
        '<div class="note note--blue mt-4">' + DSS.icon("info") +
        (DSS.data.isMock() ? "<div>No PHP or database connection is active in this prototype.</div>" : "<div>Data requests are sent to the configured PHP API.</div>") + "</div>"
    });
  }

  async function resetDemo() {
    const ok = await DSS.modal.confirm({
      title: "Reset demo data?",
      message: "Restore all local sample students, specializations, criteria, weights, evaluations and activity to their original state? Your browser-stored changes will be lost.",
      confirmText: "Reset everything", danger: true
    });
    if (!ok) return;
    DSS.dom.loading(true, "Restoring demo data…");
    DSS.storage.reset();
    if (DSS.views.results && DSS.views.results.invalidate) DSS.views.results.invalidate();
    updateNavCounts();
    DSS.router.render();
    DSS.dom.loading(false);
    DSS.notify.success("Demo data restored to official defaults.", "Reset complete");
  }

  function bindGlobal() {
    const menu = DSS.$("#menuBtn");
    const close = DSS.$("#sidebarClose");
    const overlay = DSS.$("#sidebarOverlay");
    if (menu) menu.addEventListener("click", function () {
      const open = DSS.$("#sidebar").classList.contains("is-open");
      open ? closeSidebar() : openSidebar();
    });
    if (close) close.addEventListener("click", closeSidebar);
    if (overlay) overlay.addEventListener("click", closeSidebar);
    DSS.onEscape(closeSidebar);

    DSS.dom.on(document, "click", "[data-route]", function (e, btn) {
      DSS.router.navigate(btn.getAttribute("data-route"));
    });

    const refresh = DSS.$("#refreshBtn");
    if (refresh) refresh.addEventListener("click", function () {
      if (DSS.views.results && DSS.views.results.invalidate) DSS.views.results.invalidate();
      DSS.router.render();
      DSS.notify.info(
        DSS.data.isMock() ? "Current section reloaded from the local data layer." : "Current section reloaded from the backend API.",
        "Refreshed"
      );
    });

    const notification = DSS.$("#notificationBtn");
    if (notification) notification.addEventListener("click", showActivity);
    const user = DSS.$("#userBtn");
    if (user) user.addEventListener("click", showProfile);

    const reset = DSS.$("#resetDemoBtn");
    if (reset) {
      reset.hidden = !DSS.data.isMock();
      if (!DSS.data.isMock()) reset.style.display = "none";
      reset.addEventListener("click", resetDemo);
    }
    const modeChip = DSS.$(".mode-chip");
    if (modeChip && !DSS.data.isMock()) {
      modeChip.title = "Data is loaded from the backend API";
      modeChip.lastChild.textContent = " Live API";
    }
    const demoBadge = DSS.$(".demo-badge");
    if (demoBadge && !DSS.data.isMock()) {
      demoBadge.querySelector("strong").textContent = "Live backend mode";
      demoBadge.querySelector("span:not(.demo-badge__dot)").textContent = "PHP API + MySQL";
    }
    const footer = DSS.$(".app-footer");
    if (footer && !DSS.data.isMock()) {
      const spans = footer.querySelectorAll("span");
      if (spans[0]) spans[0].textContent = "DSS Web Application · University of Guelma · 3rd Year ISIL";
      if (spans[1]) spans[1].textContent = "Weighted Sum Model (WSM) · Connected to PHP + MySQL API";
    }

    DSS.storage.onChange(updateNavCounts);
    global.addEventListener("dss:data-changed", updateNavCounts);
  }

  function init() {
    DSS.data.init();
    DSS.hydrateIcons(document);
    bindGlobal();
    DSS.router.init();
    // Nav markup is created by router.init(), so counts are applied afterwards.
    updateNavCounts();
    console.info("[DSS] Application ready. Data source: " + DSS.data.modeLabel() + ".");
  }

  DSS.closeSidebar = closeSidebar;
  DSS.app = { init: init, resetDemo: resetDemo, closeSidebar: closeSidebar };

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})(window);
