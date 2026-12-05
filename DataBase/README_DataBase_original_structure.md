# Database — Rami Mouarcia

**Project:** DSS for University Specialization Selection
**University:** University of Guelma · 3rd Year ISIL

This folder contains the SQL script of the project. The PHP classes that talk to the database (PDO connection and Models) are in the `Backend/src/` folder and are described below.

## 1. Technologies and Tools

- MySQL 5.7+ / MariaDB 10.3+ (InnoDB, utf8mb4)
- SQL
- phpMyAdmin / XAMPP
- PHP PDO with prepared statements (in `Database.php` and `Models/`)

## 2. Files and Folders

Files in this folder (`DataBase/`):

| File | Role |
|---|---|
| `schema.sql` | Creates the `dss` database, the 6 tables with their keys and indexes, then inserts the official and sample data |
| `README.md` | This file |

PHP files that use the database (in `Backend/`):

| File | Role |
|---|---|
| `src/Database.php` | Singleton PDO wrapper (MySQL, or SQLite for local tests). Enables exceptions, prepared statements, and provides `transaction()` with automatic commit / rollback |
| `src/Models/Student.php` | Data access for `students` |
| `src/Models/Specialization.php` | Data access for `specializations` |
| `src/Models/Criterion.php` | Data access for `criteria` (list and weight update) |
| `src/Models/Evaluation.php` | Data access for `evaluations` and `evaluation_scores` |
| `src/Models/Activity.php` | Data access for the `activities` log |
| `config/config.php` | Database connection settings (copy of `config/config.example.php`) |

Only the Models contain SQL. The Controllers in `Backend/src/Controllers/` never write SQL.

## 3. Database Model

```mermaid
erDiagram
    students ||--o{ evaluations : "has"
    evaluations ||--o{ evaluation_scores : "contains"
    specializations ||--o{ evaluation_scores : "is scored in"
    criteria ||--o{ evaluation_scores : "is used in"
    activities {
        varchar id PK
    }
```

An evaluation is a score matrix: one score for each pair (specialization, criterion). The table `activities` is independent (audit log shown on the dashboard).

### 3.1 Tables

**students**

| Column | Type | Notes |
|---|---|---|
| id | VARCHAR(20) | Primary key |
| student_id | VARCHAR(20) | UNIQUE (`uq_students_student_id`) |
| full_name | VARCHAR(160) | Required |
| email | VARCHAR(160) | Required |
| program | VARCHAR(80) | Default `''` |
| level | VARCHAR(40) | Default `''` |
| average | DECIMAL(4,2) | Default 0.00 |
| status | ENUM('active','inactive') | Default `active`, indexed |
| active | TINYINT(1) | Default 1 (0 = archived) |
| created_at, updated_at | DATETIME | Automatic timestamps |

**specializations**

| Column | Type | Notes |
|---|---|---|
| id | VARCHAR(16) | Primary key |
| code | VARCHAR(16) | UNIQUE (`uq_specializations_code`) |
| name | VARCHAR(120) | Required |
| description | TEXT | Optional |
| icon | VARCHAR(40) | Default `layers` |
| color | VARCHAR(16) | Default `#2563eb` |
| predefined | TINYINT(1) | 1 for the official alternatives P1 to P4 |
| active | TINYINT(1) | Default 1 (0 = archived) |
| created_at, updated_at | DATETIME | Automatic timestamps |

**criteria**

| Column | Type | Notes |
|---|---|---|
| id | VARCHAR(16) | Primary key |
| code | VARCHAR(16) | UNIQUE (`uq_criteria_code`) |
| name | VARCHAR(160) | Required |
| type | ENUM('maximize','minimize') | Default `maximize` |
| weight | DECIMAL(5,4) | Default 0.0000 |
| description | TEXT | Optional |
| created_at, updated_at | DATETIME | Automatic timestamps |

**evaluations**

| Column | Type | Notes |
|---|---|---|
| id | VARCHAR(24) | Primary key |
| student_id | VARCHAR(20) | Foreign key → `students(id)` `ON DELETE CASCADE`, indexed |
| label | VARCHAR(200) | Default `''` |
| status | ENUM('draft','saved','calculated') | Default `saved` |
| created_at, updated_at | DATETIME | Automatic timestamps |

**evaluation_scores**

| Column | Type | Notes |
|---|---|---|
| evaluation_id | VARCHAR(24) | Foreign key → `evaluations(id)` `ON DELETE CASCADE` |
| spec_id | VARCHAR(16) | Foreign key → `specializations(id)` `ON DELETE CASCADE` |
| crit_id | VARCHAR(16) | Foreign key → `criteria(id)` `ON DELETE CASCADE` |
| score | DECIMAL(4,2) | Required |

Primary key: composite (`evaluation_id`, `spec_id`, `crit_id`).

**activities**

| Column | Type | Notes |
|---|---|---|
| id | VARCHAR(24) | Primary key |
| type | VARCHAR(40) | Default `general`, indexed |
| text | TEXT | Required |
| created_at | DATETIME | Default current time, indexed |

### 3.2 Constraints summary

| Kind | Where |
|---|---|
| Primary keys | All 6 tables |
| Foreign keys (with cascade) | `evaluations.student_id`, `evaluation_scores.evaluation_id`, `evaluation_scores.spec_id`, `evaluation_scores.crit_id` |
| UNIQUE | `students.student_id`, `specializations.code`, `criteria.code` |
| ENUM | `students.status`, `criteria.type`, `evaluations.status` |

## 4. Use Case Diagram

The diagram shows what the user does in the system and, in the table below it, which database tables each use case reads or writes.

```mermaid
flowchart LR
    U["Actor: Administrator / Advisor"]

    subgraph DSS["DSS - Specialization Decision Support System"]
        UC1(["UC1 Consult the dashboard"])
        UC2(["UC2 Manage students"])
        UC3(["UC3 Manage specializations"])
        UC4(["UC4 Manage criteria and weights"])
        UC5(["UC5 Enter an evaluation (score matrix)"])
        UC6(["UC6 Calculate the result (WSM)"])
        UC7(["UC7 View the ranking and recommendation"])
    end

    U --- UC1
    U --- UC2
    U --- UC3
    U --- UC4
    U --- UC5
    U --- UC6
    U --- UC7
    UC5 -. "include" .-> UC6
```

UC5 includes UC6: saving an evaluation is followed by the WSM calculation when the user asks for results.

| ID | Use case | Tables read | Tables written |
|---|---|---|---|
| UC1 | Consult the dashboard | `students`, `specializations`, `criteria`, `evaluations`, `evaluation_scores`, `activities` | none |
| UC2 | Manage students | `students`, `evaluations` (to decide between delete and archive) | `students`, `activities` |
| UC3 | Manage specializations | `specializations`, `evaluation_scores` (to decide between delete and archive) | `specializations`, `activities` |
| UC4 | Manage criteria and weights | `criteria` | `criteria`, `activities` |
| UC5 | Enter an evaluation | `students`, `specializations`, `criteria` | `evaluations`, `evaluation_scores`, `activities` |
| UC6 | Calculate the result (WSM) | `evaluations`, `evaluation_scores`, `criteria`, `specializations` | `activities` |
| UC7 | View the ranking and recommendation | `evaluations`, `evaluation_scores`, `criteria`, `specializations` | none |

## 5. Data inserted by `schema.sql`

| Table | Rows | Content |
|---|---|---|
| specializations | 4 | P1 Artificial Intelligence, P2 Cybersecurity, P3 Data Science, P4 Information Systems and Software Engineering (all `predefined = 1`) |
| criteria | 6 | See the table below |
| students | 8 | S001 to S008 (S008 is `inactive`) |
| evaluations | 3 | E-1001 (S001), E-1002 (S002), E-1003 (S005) |
| evaluation_scores | 72 | 3 evaluations × 4 specializations × 6 criteria |
| activities | 3 | Sample log entries |

Official criteria (the weights sum to 1.0000):

| Id | Criterion | Type | Weight |
|---|---|---|---|
| C1 | Programming | maximize | 0.2000 |
| C2 | Mathematics | maximize | 0.1500 |
| C3 | Alignment with Student's Competencies | maximize | 0.2000 |
| C4 | Career Opportunities | maximize | 0.2000 |
| C5 | Difficulty | minimize | 0.1000 |
| C6 | Personal Interest | maximize | 0.1500 |

## 6. Models (SQL operations, in `Backend/src/Models/`)

| Model | Operations |
|---|---|
| Student | `all`, `find`, `create`, `update`, `delete`, `studentIdExists` |
| Specialization | `all`, `find`, `create`, `update`, `delete`, `codeExists` |
| Criterion | `all`, `updateWeights` (single transaction) |
| Evaluation | `all`, `find`, `create`, `update`, `delete` (JOIN with `students`, score matrix read / write) |
| Activity | `recent`, `log` (keeps only the 40 most recent entries) |

Behaviour worth knowing:

- **Soft delete:** a student with evaluations, or a specialization used in evaluations, is archived (`active = 0`) instead of deleted, so the history is kept.
- **Reactivation:** registering again the same student ID or the same specialization code reactivates the archived row.
- **Update of an evaluation:** its score matrix is deleted and re-inserted entirely.

## 7. Installation

1. Start MySQL (XAMPP).
2. Import the script, either in phpMyAdmin (Import tab) or from the command line:

   ```bash
   mysql -u root -p < DataBase/schema.sql   # run from the folder that contains Backend/ and DataBase/
   ```

   **Warning:** the script runs `DROP TABLE IF EXISTS` on all tables, so importing it again resets the database to the initial data.

3. Check the connection settings in `Backend/config/config.php` (host `127.0.0.1`, port `3306`, database `dss`, user `root`, empty password by default; they can also be set with the environment variables `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).

## 8. Known Limitations

- The scores range (1 to 10) and the sum of weights (= 1) are validated by the API in `Backend/src/Validator.php`. There is no SQL `CHECK` constraint for them in `schema.sql`.
- `schema.sql` uses MySQL syntax (ENUM, `ENGINE=InnoDB`, `DATE_SUB`). `Database.php` can open a SQLite file, but this script cannot be imported into SQLite as is.
- There is no separate `seed.sql`: the data is at the end of `schema.sql`.
- There are no `decision_runs` / `decision_results` tables and no database backup file. The results are calculated on demand by the WSM engine (`Backend/src/Wsm.php`) from the stored scores.

---

Responsible Member: Rami Mouarcia
Role: Database Developer
