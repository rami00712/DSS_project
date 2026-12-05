# DSS — Specialization Decision Support System

A web-based **Decision Support System (DSS)** that helps 3rd-year ISIL students at the **University of Guelma** choose their specialization among four alternatives, using the **Weighted Sum Model (WSM)**.

> Full Stack Web Development Project — 3rd Year ISIL, University of Guelma (8 Mai 1945).

---

## Table of contents

1. [Project overview](#1-project-overview)
2. [Team and responsibilities](#2-team-and-responsibilities)
3. [Architecture](#3-architecture)
4. [Use case diagram](#4-use-case-diagram)
5. [Features](#5-features)
6. [Decision model (WSM)](#6-decision-model-wsm)
7. [Technology stack](#7-technology-stack)
8. [Project structure](#8-project-structure)
9. [Installation and running](#9-installation-and-running)
10. [API reference](#10-api-reference)
11. [Database](#11-database)
12. [Security](#12-security)
13. [Status and known limitations](#13-status-and-known-limitations)

---

## 1. Project overview

Each student is evaluated against four official specializations:

| Code | Specialization |
|------|----------------|
| P1 | Artificial Intelligence |
| P2 | Cybersecurity |
| P3 | Data Science |
| P4 | Information Systems and Software Engineering |

Each specialization is scored from **1 to 10** on six criteria. The criteria weights sum to 100 %. The system computes a final score for every specialization, ranks them, and recommends the best one. If two or more specializations share the highest score, the system reports a **tie** and does not issue a unique recommendation.

---

## 2. Team and responsibilities

The work is split by layer. Each member owns one layer and agrees on routes and table names with the others.

| Layer | Member | Technologies | Responsibilities |
|-------|--------|--------------|------------------|
| Frontend | Bourabaa Rami | HTML5, CSS3, JavaScript, Chart.js | Pages, forms, evaluation grid, results and charts, calls to the API |
| Backend | Azzouz Wassim | PHP 8 (OOP), JSON, PHPUnit | Router, controllers, WSM engine, validation, API responses |
| Database | Mouarcia Rami | MySQL / MariaDB, SQL, PDO | Data model, `schema.sql`, seed data, repositories |

---

## 3. Architecture

The application follows a three-tier architecture:

```
┌──────────────────┐   JSON over HTTP   ┌──────────────────┐   SQL (PDO)   ┌──────────────────┐
│    Frontend      │ ─────────────────▶ │     Backend      │ ────────────▶ │    Database      │
│ HTML / CSS / JS  │ ◀───────────────── │   PHP 8 (API)    │ ◀──────────── │  MySQL / MariaDB │
└──────────────────┘                    └──────────────────┘               └──────────────────┘
```

- The **Frontend** is a single-page application. It works standalone with sample data stored in the browser, and can switch to the real API.
- The **Backend** exposes a REST-style JSON API under `/api`. A front controller routes each request to a controller, which validates the input, uses a model for data access, and calculates results with the WSM engine.
- The **Database** stores students, specializations, criteria, evaluations, their score matrices and an activity log.

Only the Backend calls the Database, and only the Frontend calls the Backend.

---

## 4. Use case diagram

![Use case diagram](docs/use_case_diagram.svg)

**Actor**

- **User (manager / decision maker):** uses the system to manage students, alternatives and criteria, enter evaluations and read the recommendation.

**Use cases**

| ID | Use case | Description | Frontend section | Main API route(s) |
|----|----------|-------------|------------------|-------------------|
| UC1 | Consult the dashboard | See counts, the latest recommendation, the best specialization and recent activity | Dashboard | `GET /api/dashboard` |
| UC2 | Manage students | Add, edit, search, filter and delete student records | Students | `GET/POST /api/students`, `GET/PUT/DELETE /api/students/:id` |
| UC3 | Export students (CSV) | Download the student list as a CSV file (*extends* UC2) | Students | — (client side) |
| UC4 | Manage specializations | View P1–P4 and add, edit or delete custom alternatives; P1–P4 cannot be deleted | Specializations | `GET/POST /api/specializations`, `GET/PUT/DELETE /api/specializations/:id` |
| UC5 | Manage criteria and weights | View the six criteria, edit weights, reset to defaults; weights must total 100 % | Criteria & Weights | `GET /api/criteria`, `PUT /api/criteria/weights` |
| UC6 | Enter an evaluation | Choose a student, enter the 4 × 6 score matrix (1–10), save as draft or save | Evaluation | `GET/POST /api/evaluations`, `GET/PUT/DELETE /api/evaluations/:id` |
| UC7 | Calculate the result (WSM) | Normalise scores, apply weights, sum; *included* by UC6 when the user saves and calculates | Evaluation / Results | `POST /api/results/calculate` |
| UC8 | View the ranking and recommendation | See the ranking, detailed WSM breakdown, tie status and charts | Results & Ranking | `GET /api/results`, `GET /api/results?evaluation_id=…` |

**Relationships**

- UC6 **includes** UC7: calculating the result is part of saving and calculating an evaluation.
- UC3 **extends** UC2: exporting is an optional extra action on the student list.

---

## 5. Features

- **Dashboard:** live counts, latest tie-aware recommendation, best-performing specialization, ranking overview, charts and activity feed.
- **Students:** searchable table with program and status filters, add/edit/delete with validation and confirmation, CSV export. Students who have evaluations are archived, not deleted, so their history is kept.
- **Specializations:** the four official alternatives as cards, plus custom alternatives. Official ones are protected from deletion and renaming.
- **Criteria & weights:** six official criteria, editable weights, live total, exact 100 % validation, reset to official defaults.
- **Evaluation:** student selector, 4 × 6 score grid with 1–10 validation, progress tracking, save draft, save and calculate.
- **Results & ranking:** descending ranking, recommendation status, tie detection, comparison charts and the full WSM breakdown (raw, normalized, weight, weighted, final).
- **Responsive design:** desktop, tablet and mobile, with an off-canvas sidebar below 900 px.
- **Accessibility:** semantic landmarks, labelled controls, visible focus states, keyboard-dismissable modals, `aria-live` notifications.

---

## 6. Decision model (WSM)

The **Weighted Sum Model** is the only decision method used. For each criterion *j* and specialization *i*:

- **Benefit criteria (maximize):** `normalized = score / max(score across alternatives)`
- **Cost criterion (minimize, here *Difficulty*):** `normalized = min(score across alternatives) / score`
- **Weighted value:** `normalized × weight`
- **Final score:** `S(i) = Σ (normalized × weight)` over all criteria

Alternatives are ranked by final score in descending order. Alternatives whose scores are within `1e-6` of the highest share rank 1, and the system reports a tie instead of a unique winner.

**Official criteria and default weights**

| ID | Criterion | Type | Weight |
|----|-----------|------|--------|
| C1 | Programming | Maximize | 0.20 |
| C2 | Mathematics | Maximize | 0.15 |
| C3 | Alignment with Student's Competencies | Maximize | 0.20 |
| C4 | Career Opportunities | Maximize | 0.20 |
| C5 | Difficulty | **Minimize** | 0.10 |
| C6 | Personal Interest | Maximize | 0.15 |

The weights must sum to 1.00. The Backend is the authoritative calculator. The Frontend includes a presentation copy of the same calculation (`js/wsm.js`) for demo mode.

The project's reference test values are **AI = 0.8056** and **Data Science = ISSE = 0.6944** (from the planning document).

---

## 7. Technology stack

| Layer | Technologies |
|-------|--------------|
| Frontend | HTML5, CSS3 (custom design tokens, responsive), vanilla JavaScript (no framework, no build step), dependency-free CSS/SVG charts |
| Backend | PHP 8 (object-oriented), PDO, JSON, sessions (planned), PHPUnit (planned) |
| Database | MySQL 5.7+ / MariaDB 10.3+ (SQLite supported by the Backend for local testing) |
| Environment | Apache with `mod_rewrite` (XAMPP recommended on Windows) |

---

## 8. Project structure

```
DSS_project/
├── README.md                    # This file
├── SECURITY.md                  # Security policy (template to complete)
├── planning project(1).pdf      # Work split by layer
│
├── Frontend/
│   ├── index.html               # Single-page shell
│   ├── css/                     # variables, base, layout, components, responsive
│   ├── js/
│   │   ├── core.js              # Namespace, icons, helpers
│   │   ├── config.js            # USE_API switch, API base URL, endpoints
│   │   ├── router.js            # Hash-based routing
│   │   ├── app.js               # Bootstrap and global interactions
│   │   ├── wsm.js               # Presentation WSM calculation
│   │   ├── data/                # mockData.js, storage.js (demo mode)
│   │   ├── services/            # api.js (fetch), dataService.js (mock or API)
│   │   ├── ui/                  # notifications, modal, components
│   │   ├── utils/               # dom, validation, charts
│   │   └── views/               # dashboard, students, specializations, criteria, evaluation, results
│   ├── docs/API_INTEGRATION.md  # Frontend ↔ Backend contract
│   └── README.md
│
├── Backend/
│   ├── index.php                # Entry point (loads public/index.php)
│   ├── public/index.php         # Front controller: config, CORS, DB, routes, dispatch
│   ├── public/.htaccess         # Rewrite rules, security headers
│   ├── .htaccess                # Rewrite to public/index.php
│   ├── config/config.example.php  # Configuration template
│   ├── src/
│   │   ├── Config.php           # Configuration loader
│   │   ├── Database.php         # PDO connection (MySQL / SQLite)
│   │   ├── Router.php           # Route matching and error mapping
│   │   ├── Response.php         # JSON responses
│   │   ├── Validator.php        # Server-side validation
│   │   ├── Wsm.php              # Weighted Sum Model engine
│   │   ├── Controllers/         # Students, Specializations, Criteria, Evaluations, Results, Dashboard
│   │   └── Models/              # Student, Specialization, Criterion, Evaluation, Activity
│   └── docs/use_case_diagram.svg
│
└── DataBase/
    ├── schema.sql               # Tables, keys, constraints, official data
    └── README.md
```

---

## 9. Installation and running

### 9.1 Frontend only (demo mode, no server needed)

1. Open `Frontend/index.html` in a modern browser.
2. The app runs on sample data stored in `localStorage`. No data is written to a database.
3. Use **Reset demo data** in the sidebar to restore the defaults.

### 9.2 Full stack (Frontend + Backend + Database)

**Requirements:** PHP 8+, MySQL or MariaDB, Apache with `mod_rewrite` (XAMPP is enough).

1. **Create the database.** In phpMyAdmin, import `DataBase/schema.sql`. It creates the `dss` database, its tables and the official data.
2. **Configure the Backend.** Copy `Backend/config/config.example.php` to `Backend/config/config.php` and set the database values (or the environment variables `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`). Do not commit `config.php`.
3. **Serve the Backend.** Place the `Backend` folder under the web root (for example `htdocs/dss/Backend`). Check that `http://localhost/dss/Backend/api/health` returns `{"success": true, ...}`.
4. **Connect the Frontend.** In `Frontend/js/config.js`, set:
   ```js
   DSS.config.USE_API = true;
   DSS.config.API_BASE_URL = "http://localhost/dss/Backend/api";
   ```
5. Open `Frontend/index.html` (or serve it from any local server). Data is now read from and written to MySQL.

---

## 10. API reference

Base path: `/api`. All responses are JSON:

```json
{ "success": true, "data": { ... }, "message": "Optional message" }
```

Errors return an HTTP status code and `{ "success": false, "message": "...", "errors": { "field": "reason" } }`.

| Method | Path | Purpose | Success code |
|--------|------|---------|--------------|
| GET | `/api/health` | Health check | 200 |
| GET | `/api/dashboard` | Counters, latest recommendation, ranking, activity | 200 |
| GET | `/api/students` | List students | 200 |
| POST | `/api/students` | Create a student | 201 |
| GET | `/api/students/:id` | One student | 200 |
| PUT | `/api/students/:id` | Update a student | 200 |
| DELETE | `/api/students/:id` | Delete (or archive) a student | 200 |
| GET | `/api/specializations` | List alternatives | 200 |
| POST | `/api/specializations` | Create a custom alternative | 201 |
| GET | `/api/specializations/:id` | One alternative | 200 |
| PUT | `/api/specializations/:id` | Update an alternative | 200 |
| DELETE | `/api/specializations/:id` | Delete (P1–P4 refused with 409) | 200 |
| GET | `/api/criteria` | List criteria and weights | 200 |
| PUT | `/api/criteria/weights` | Update weights (`{"weights": {...}, "reset": false}`) | 200 |
| GET | `/api/evaluations` | List evaluations | 200 |
| POST | `/api/evaluations` | Create an evaluation with its score matrix | 201 |
| GET | `/api/evaluations/:id` | One evaluation | 200 |
| PUT | `/api/evaluations/:id` | Replace an evaluation | 200 |
| DELETE | `/api/evaluations/:id` | Delete an evaluation | 200 |
| GET | `/api/results?evaluation_id=E-…` | WSM result for one evaluation (aggregate ranking without the parameter) | 200 |
| POST | `/api/results/calculate` | Recalculate and log a WSM result | 200 |

**Validation rules enforced by the Backend:** scores are numbers from 1 to 10; weights are between 0 and 1 and total 1.00 (±0.0005); student IDs are 3–20 characters; emails are valid; averages are between 0 and 20; a student ID is unique; predefined alternatives cannot be renamed or deleted.

Full request and response examples are in [`Frontend/docs/API_INTEGRATION.md`](Frontend/docs/API_INTEGRATION.md).

---

## 11. Database

The `dss` database contains six tables:

| Table | Purpose | Key constraints |
|-------|---------|-----------------|
| `students` | Student profiles | Primary key `id`, unique `student_id` |
| `specializations` | Alternatives P1–P4 and custom ones | Primary key `id`, unique `code`, `predefined` flag |
| `criteria` | Six criteria with type and weight | Primary key `id`, unique `code`, type `maximize` or `minimize` |
| `evaluations` | One evaluation per student and run | Foreign key to `students` (cascade delete) |
| `evaluation_scores` | Score for each (evaluation, alternative, criterion) | Composite primary key, foreign keys to all three parent tables |
| `activities` | Log shown on the dashboard | Index on type and creation date |

Tables that are planned but not yet in `schema.sql`: `decision_runs` and `decision_results` (decision history).

---

## 12. Security

**Implemented**

- Server-side validation of every input (types, ranges, required fields, weights total).
- Prepared statements (PDO) for all database queries.
- Output escaping with `htmlspecialchars` in server-generated messages.
- Blocked access to dotfiles and composer files, and directory listing disabled, in `.htaccess`; `X-Content-Type-Options: nosniff` on JSON responses.
- CORS restricted to the configured origins.
- Database credentials read from configuration or environment variables.

**Planned, not yet implemented**

- Administrator login and sessions.
- Password hashing.
- CSRF protection.

See [`SECURITY.md`](SECURITY.md). The reporting section is still a template.

---

## 13. Status and known limitations

- The Frontend runs in demo mode by default (`USE_API = false`). The API integration is documented in `API_INTEGRATION.md` and must be enabled per environment.
- The admin login, password hashing and CSRF protection are not implemented yet, so the API is currently open.
- `decision_runs` and `decision_results` are described in the Database plan but are not in `schema.sql`.
- The `seed.sql` file from the Database plan is not in the repository; sample data is inside `schema.sql`.
- PHPUnit tests for the WSM calculation (reference values 0.8056 and 0.6944) are planned but not yet written.
- Two legacy files are not used by the API: `Backend/lib.php` and the root-level `Backend/config.php`.

---

*Team: Bourabaa Rami (Frontend) · Azzouz Wassim (Backend) · Mouarcia Rami (Database)*
*University of Guelma · 3rd Year ISIL · 2026–2027*
