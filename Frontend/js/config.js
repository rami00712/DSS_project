/* ============================================================
   config.js — Application configuration
   The integrated build uses the local PHP API by default.
   ============================================================ */
(function (global) {
  "use strict";
  const DSS = global.DSS;

  DSS.config = {
    appName: "DSS — Specialization Decision Support System",
    organization: "University of Guelma · 3rd Year ISIL",

    /**
     * Data source switch.
     * false = use LocalStorage mock data (current prototype mode).
     * true  = use the centralized Fetch API service (backend integration).
     * The API is never called while USE_API is false.
     */
    USE_API: true,

    /** Base URL of the PHP backend, auto-detected for Apache or PHP dev server. */
    API_BASE_URL: global.DSS_API_BASE_URL || (function () {
      var loc = global.location;
      if (!loc || loc.protocol === "file:") return "http://localhost:8080/api";
      if (loc.port === "5500") return loc.protocol + "//" + loc.hostname + ":8080/api";
      var base = loc.pathname.replace(/\/Frontend(?:\/.*)?$/i, "");
      return loc.origin + base + "/Backend/public/api";
    })(),

    /** Configurable endpoint paths (relative to API_BASE_URL). */
    endpoints: {
      students: "/students",
      specializations: "/specializations",
      criteria: "/criteria",
      evaluations: "/evaluations",
      results: "/results",
      dashboard: "/dashboard",
      weights: "/criteria/weights"
    },

    /** Request timeout in milliseconds. */
    API_TIMEOUT: 12000,

    /** Simulated latency for mock operations (ms). */
    MOCK_LATENCY: 180,

    /** Storage keys. */
    storageKeys: {
      students: "dss.students.v1",
      specializations: "dss.specializations.v1",
      criteria: "dss.criteria.v1",
      evaluations: "dss.evaluations.v1",
      activity: "dss.activity.v1",
      ui: "dss.ui.v1"
    },

    /** Decision method in use — must remain WSM. */
    decisionMethod: "Weighted Sum Model (WSM)",
    scoreMin: 1,
    scoreMax: 10,
    weightTolerance: 0.0005
  };
})(window);
