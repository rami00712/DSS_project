Backend — Wassim Azzouz

Project: DSS for University Specialization Selection
University: University of Guelma · 3rd Year ISIL

1. Technologies and Tools

- PHP 8 (Object-Oriented Programming), no Composer dependencies.
- MySQL / MariaDB through PHP PDO (SQLite supported for local testing).
- JSON (REST-style API consumed by the Frontend).
- PHPUnit (testing, planned).

2. Responsibilities

1. Create the Router and Controllers for:

   - Students.
   - Specializations.
   - Criteria.
   - Evaluations.
   - Decision (WSM results and dashboard).

2. Implement the Weighted Sum Model (WSM), including:

   - Normalization (Max / Min).
   - Weighted Sum.
   - Ranking.
   - Tie Detection.
   - Recommendation.

3. Validate all inputs on the server:

   - Scores must be between 1 and 10.
   - Weights must sum to 1.
   - Required fields must be present.

4. Return responses to the Frontend in JSON format.

5. Secure the website using:

   - Administrator Login.
   - Password Hashing.
   - CSRF Token.
   - Output Escaping (XSS Protection).

6. Write calculation tests using the following example:

   - AI = 0.8056.
   - Data Science = ISSE = 0.6944.

3. Architecture and Files

The API is served through a single front controller (public/index.php). Each request is matched by the Router to a Controller, which validates the input with the Validator, reads or writes data through a Model, and returns a JSON response. The WSM calculation is done in Wsm.php.

Request flow:

Client (Frontend) → .htaccess → public/index.php → Router → Controller → Validator → Model → Database (MySQL) → Response (JSON)

3.1 Entry points and web server

- index.php (Backend root): Lets the project be opened from the root folder. It only loads public/index.php.
- public/index.php: The front controller. It loads the configuration, handles CORS and OPTIONS preflight requests, opens the database connection, declares every API route (students, specializations, criteria, evaluations, results, dashboard, health), and dispatches the request.
- .htaccess (Backend root): Apache rewrite rule. Every request that is not a real file is sent to public/index.php.
- public/.htaccess: Same rewrite rule for when the public/ folder is the web root. It also disables directory listing, forces UTF-8, blocks access to dotfiles and composer files, and sets cache headers for static assets.

3.2 Configuration

- config/config.example.php: Template with all settings: application name, environment, database driver and credentials (read from environment variables with local defaults), CORS allowed origins and methods, and the domain rules (score range 1 to 10, weight tolerance, the four predefined alternatives P1 to P4, and the default criteria weights).
- config/config.php: Local copy of the example, with the real database settings. It is not meant to be pushed to GitHub (see .gitignore).
- config.php (Backend root): Older single-file configuration with database constants. It is not loaded by the API and can be removed.

3.3 Core (src/)

- src/Config.php: Loads the configuration array once per request and gives access to values with dotted keys, for example Config::get('rules.score_max').
- src/Database.php: Singleton PDO wrapper. Creates the connection for MySQL or SQLite, enables exceptions and prepared statements, and provides a transaction() helper that commits or rolls back.
- src/Response.php: Builds all JSON responses in one format: success, data, and an optional message. Errors return a status code, a message, and a list of field errors. It also sends the 204 response for OPTIONS requests.
- src/Router.php: Stores routes by HTTP method and path. Converts paths such as /api/students/:id into regular expressions, passes the captured id to the handler, and turns exceptions into HTTP responses: 422 for validation errors, 404 for missing records, 500 for unexpected errors (with details only in development mode). It also defines the ValidationException, NotFoundException and HttpException classes.
- src/Validator.php: Checks the input before anything is saved. It validates a student (ID format, name length, email, average between 0 and 20, status), a specialization (code, name, description, hex colour; custom alternatives are never predefined), a set of criteria weights (each between 0 and 1, total equal to 1 within the tolerance), and a score matrix (every score numeric and between 1 and 10, no unknown alternative or criterion, and all scores present unless the evaluation is a draft).
- src/Wsm.php: The authoritative Weighted Sum Model. For each criterion it finds the maximum (benefit criteria) or minimum (cost criteria) across alternatives, normalises each score to a value between 0 and 1, multiplies by the criterion weight, and sums the results. It then ranks the alternatives, detects ties (scores within 1e-6 of the best), and returns a recommendation that is either unique or a list of tied alternatives.

3.4 Models (src/Models/)

Models are the data-access layer. Only Models contain SQL. Controllers never write SQL.

- Student.php: List, find, create, update and delete students. A student who has evaluations is archived (active = 0) instead of deleted, so the evaluation history is kept. Also checks whether a student ID already exists.
- Specialization.php: Manage the alternatives. The four predefined ones cannot be deleted. A custom alternative used in past evaluations is archived instead of deleted. Also re-activates an archived alternative when the same code is added again.
- Criterion.php: List the six criteria and update their weights in one transaction.
- Evaluation.php: Create, read, update and delete evaluations and their score matrix (evaluation_scores table). Each evaluation gets an opaque random ID such as E-XXXXXXXX. The score matrix is replaced entirely on update.
- Activity.php: Writes entries to the activity log shown on the dashboard, and keeps only the most recent 40.

3.5 Controllers (src/Controllers/)

Each controller reads the request body, calls Validator and Models, writes an activity log entry for changes, and returns the JSON response.

- StudentsController.php: GET /api/students, GET /api/students/:id, POST, PUT and DELETE. Rejects duplicate student IDs.
- SpecializationsController.php: GET, POST, PUT and DELETE for /api/specializations. Prevents renaming the predefined codes and deleting P1 to P4 (HTTP 409).
- CriteriaController.php: GET /api/criteria and PUT /api/criteria/weights. Validates that the weights sum to 1. With "reset": true it restores the official default weights.
- EvaluationsController.php: GET, POST, PUT and DELETE for /api/evaluations. Checks that the student exists, that the label and status are valid (draft, saved or calculated), and that the score matrix is complete unless the evaluation is a draft.
- ResultsController.php: GET /api/results?evaluation_id=... returns the full WSM result for one evaluation. POST /api/results/calculate recalculates it and logs the action. Without an evaluation ID, GET returns the aggregated ranking across all complete, non-draft evaluations. Incomplete evaluations are refused with HTTP 422.
- DashboardController.php: GET /api/dashboard returns the counters (students, specializations, criteria, evaluations), the latest recommendation, the average ranking across evaluations, the best specialization, and the five most recent activities.

3.6 Database (DataBase/)

- DataBase/schema.sql: Creates the dss database and its tables: students, specializations, criteria, evaluations, evaluation_scores and activities. It defines primary keys, foreign keys with cascade rules, unique keys on student and specialization codes, and enum types. It also inserts the official data: the four alternatives (P1 to P4) and the six criteria with their weights.
- DataBase/README.md: The Database developer's responsibilities and deliverables (Rami Mouarcia).

3.7 Test data and other files

- docs/use_case_diagram.svg: Use case diagram of the system (actor and seven use cases, see section 4).

4. Use Case Diagram

![Use case diagram](docs/use_case_diagram.svg)

| ID  | Use case                                  | Main API routes                                       |
|-----|-------------------------------------------|-------------------------------------------------------|
| UC1 | Consult the dashboard                     | GET /api/dashboard                                    |
| UC2 | Manage students                           | GET, POST /api/students; GET, PUT, DELETE /api/students/:id |
| UC3 | Manage specializations                    | GET, POST /api/specializations; GET, PUT, DELETE /api/specializations/:id |
| UC4 | Manage criteria and weights               | GET /api/criteria; PUT /api/criteria/weights          |
| UC5 | Enter an evaluation (score matrix)        | GET, POST /api/evaluations; GET, PUT, DELETE /api/evaluations/:id |
| UC6 | Calculate the result (WSM)                | GET /api/results; POST /api/results/calculate         |
| UC7 | View the ranking and recommendation       | GET /api/results (with or without evaluation_id)      |

UC5 includes UC6: saving an evaluation is followed by the WSM calculation when the user asks for results.

5. Deliverables

- Backend API routes and JSON response formats for the Frontend.
- Communication with the Database through the Models (repositories) in src/Models/.

6. Coordination

- Coordinate with the Frontend developer on API routes and JSON formats (see Frontend/docs/API_INTEGRATION.md).
- Coordinate with the Database developer on table and column names (see DataBase/schema.sql).
- Use the Models provided for database access.

7. Status and Known Gaps

- The admin login, password hashing, CSRF token and output escaping listed in section 2 are not implemented in the current API yet. Output escaping is partly done (htmlspecialchars in the activity messages).
- The PHPUnit tests listed in section 2 are not in the repository yet.
- lib.php and the root config.php are older prototype files that the API does not use.

---

Responsible Member: Wassim Azzouz
Role: Backend Developer
