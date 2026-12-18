# System Architecture

## Folder Structure
- `app/Console/Commands/` — Artisan commands (`AppStatus`, `PredictMaintenance`, `EvaluatePredictions`, `CheckDocumentExpiry`, `ReseedCommand`, `SimulateMaintenance`).
- `app/Http/Controllers/`, `Middleware/`, `Requests/` — Web/API controllers, role/permission middleware, and Form Requests.
- `app/Models/` & `app/Policies/` — Eloquent models (`User`, `Company`, `Vehicle`, `Appointment`, `JobCard`, `JobCardCheckin`, `Invoice`, `SparePart`, `CompanyDocument`, `Ml*`) and authorization policies.
- `app/Services/` & `app/Services/Prediction/` — Live rule-based maintenance scanner (`MaintenancePredictionService`), `PythonRunner`, and PHP ML predictors/training pipeline.
- `config/`, `database/`, `routes/web.php` — App/ML configuration (`config/ml.php`, `config/prediction.php`), migrations, seeders, and route definitions.
- `resources/views/` — Blade templates (Tailwind CSS CDN, Alpine.js `3.14.9`, Chart.js).
- `storage/app/ml_engine/` — Python `scikit-learn` scripts (`run_experiment.py`, `run_colab_cells.py`, `run_simulator_inference.py`, `generate_sample_datasets.py`).
- `tests/Feature/` & `tests/Unit/` — PHPUnit test suites.

## Roles & Access Control
Five user roles exist in `users.role`:
- `admin` — Full system governance, user/company management, account-request approvals, document hub writes, reports, and predictive analytics.
- `staff` — Workshop mechanics/sub-roles (`mechanic`, `accountant`, `inventory_manager`, `front_desk`) scoped to assigned job cards unless granted granular permissions (`inventory.manage`, `pricing.manage`, `invoice.manage`, `job_cards.manage_all`, `documents.view`).
- `coordinator` — Workshop reception/floor assistant. Compared to `staff`, a `coordinator` can manage all appointments (`index`, `show`, `confirm`, `cancel`, `complete`), edit any active job card unconditionally via `JobCardPolicy::update`, post floor check-in notes (`POST /coordinator/job-cards/{jobCard}/checkin`), hold `inventory.manage` automatically via `User::hasPermission()`, and request daily appointment reports in the chatbot.
- `corporate` — Fleet client accounts scoped to `company_id` via Policies.
- `individual` — Personal vehicle owners scoped to their own vehicles, appointments, job cards, and invoices.

## Corporate PIC Governance
- Each `Company` (`companies` table) allows at most **2 Primary** PICs (`pic_role = 'primary'`), **10 Secondary (Viewer)** PICs (`pic_role = 'secondary'`), and **12 total** PICs.
- Only **active** corporate users (`status = 'active'`) count toward these caps (`Company::countPicRoles()`).
- Primary PICs can manage vehicles, book appointments, run batch fleet checks, and submit `account_requests`; Secondary (Viewer) PICs have read-only access.
- `AccountRequestController::approve()` and `AdminController` (`updateUser`, `toggleStatus`, `deleteUser`) wrap corporate PIC mutations in `DB::transaction`, locking the parent `Company` row(s) with `lockForUpdate()` (in ascending `id` order when multiple companies are involved) before re-checking limits or last-active-Primary/last-active-PIC guards. Reactivating an inactive corporate user re-checks company limits inside the locked transaction.

## Prediction Architecture
- **Live Maintenance Alerts (`MaintenancePredictionService`):** Deterministic rule-based projection using `JobType` intervals, `ServiceHistory`, and `TripLog` daily-km rates (not ML). Drives dashboard alerts, `admin/predictions/proofread`, and `maintenance:predict`.
- **ML Research & Fleet Check Models:** `RuleBasedPredictor`, `DecisionTreePredictor`, `RandomForestPredictor`, `SvmPredictor`, `LogisticRegressionPredictor`, and majority-vote `EnsemblePredictor` (`app/Services/Prediction/`).
- **Engine Tagging (`ml_experiments.engine`):** Every experiment records `'python'`, `'php'`, or `'unknown'`. Only `engine = 'python'` runs (`scikit-learn` via `run_experiment.py`) should be used for academic/paper benchmarks; experiments with `engine = 'php'` or `'unknown'` must not be used as benchmark figures.
- **PHP vs Python Engines:**
  - `admin.predictive-analytics.index` (`runExperiment`) and `ClientController::runFleetCheck` run the pure-PHP `InSystemTrainingPipeline` / `EnsemblePredictor` (works without Python).
  - `admin.researcher-colab` (`executeColabCell`, `commitColabExperiment`), `generateSyntheticData`, and `admin.researcher-simulator` (`runSimulatorInference`, with automatic `simulateInferenceInPhp` fallback when Python or `.pkl` models are unavailable) invoke Python `scikit-learn` scripts via `PythonRunner` using `config('ml.python_bin')`.
  - `admin.researcher-panel` displays stored experiment predictions/metrics, engine provenance, verification audit controls, CSV/LaTeX exports, and pushing predictions to live `MaintenanceAlert` records.

## Chatbot Flow
- `POST /chatbot/reply` (`ChatbotController::reply`) handles both guests (unauthenticated) and logged-in users using weighted BM/EN synonym/intent matching plus an optional Google Gemini AI fallback (`GEMINI_API_KEY`).
- **Rate Limits & Daily Gemini Caps (`config/chatbot.php`):** Protected by the `chatbot` named rate limiter (`CHATBOT_RATE_LIMIT_GUEST_PER_MIN=15` per IP, `CHATBOT_RATE_LIMIT_AUTH_PER_MIN=60` per user) and daily Gemini call caps (`CHATBOT_GEMINI_DAILY_CAP_GUEST=100` per HMAC-hashed IP, `CHATBOT_GEMINI_DAILY_CAP_AUTH=150` per user) that gracefully degrade to keyword fallback with a polite quota notice. Guests behind a shared outbound IP (e.g., NAT, office Wi-Fi, or mobile CGNAT) share that IP's daily quota.
- **Gemini Key Hygiene & Data Minimisation:** `ChatbotController::tryGemini()` and `checkConnection()` pass `GEMINI_API_KEY` via the `x-goog-api-key` header (never in URL query strings) and sanitize errors in logs/responses.
  - **What is sent to Gemini:** system instructions containing workshop details (address, hours, phone), current date, requested language, `JobType` base rates, the user's `role`, `title`, and authorization scope description (**no** display name and **no** company name), pseudonymised registered vehicles (`VEH-1`, `VEH-2`, ... with brand, model, and mileage; mapped back to real plates server-side before returning to the user), plus the last 6 session turns (`chatbot_history`) and current message.
  - **Guest PII Redaction (Best-Effort):** `ChatbotController::redactGuestPii()` applies pattern-based regex scrubbing (emails, phone numbers, plate patterns, explicit name cues) only to text sent to Gemini — it is best-effort rather than a guarantee, and never alters the raw input stored in session (`chatbot_history`, `chatbot_intake`) or used by the booking parser. Free-text messages that do not match those patterns (or free-text typed by logged-in users) can still be sent to Gemini.
- **Guest Booking Flow:** Multi-turn intake stored in session (`chatbot_intake` -> `pending_chatbot_booking`) collects vehicle brand/model, plate, symptoms, date/time slot, and contact details, rejects Saturdays (`isSaturday()`), verifies slot capacity inside a `DB::transaction`, and creates/links the `Vehicle` and `Appointment`.
- **Invoice Mark-Paid Confirmation:** Authenticated internal staff (`admin`, `coordinator`, `staff`) require `invoice.manage` and a server-side single-use pending action in `Cache` (`chatbot_pending_action:{token}`) bound to `user_id`, `session_id`, `action_type`, parameters, and a 5-minute `expires_at`, with `invoice.manage` re-checked at confirmation time.

## Where AI Is Used in the Live System
- **Trained Machine Learning (`scikit-learn` / PHP Predictors):** Used in the admin ML research panel (`admin.researcher-panel`), ML data & training view (`admin.predictive-analytics.index`), Colab notebook runner (`admin.researcher-colab` via Python `scikit-learn`), interactive simulator (`admin.researcher-simulator` via `PythonRunner` with PHP approximation fallback), and the corporate batch fleet health check (`client.fleet-check` via `ClientController::runFleetCheck` using `EnsemblePredictor`).
- **Deterministic Rule-Based Projections (Not ML):** Live workshop alerts (`MaintenancePredictionService`), 30/60/90-day demand forecast and off-season savings estimates (`MaintenancePredictionService`), inventory restock advisories (`InventoryDemandAdvisoryService`), and weighted BM/EN synonym/intent/booking matching in `ChatbotController` run on deterministic formulas and rules without trained ML models.
- **External Generative LLM (Google Gemini API):** Optional fallback inside `ChatbotController::tryGemini()` when local rules/intake do not handle a query, plus admin connectivity checks (`admin.gemini.status`, `php artisan gemini:test`).

## Running Locally
- **Database Engine:** Tested on **MariaDB `11.8.9`** (`11.8.9-MariaDB-ubu2404`) in the `teraju-db` Podman container. MySQL 8 and other versions are untested in this environment.
- **Distrobox + Podman (current Linux setup):**
  ```bash
  podman start teraju-db
  distrobox enter laravel -- php artisan migrate:fresh --seed
  distrobox enter laravel -- php artisan serve
  distrobox enter laravel -- php artisan test
  ```
- **Laravel Herd:** Compatible with the same codebase (no Node.js, npm, or Vite build step; frontend loads Tailwind CSS, Alpine.js `3.14.9`, and Chart.js via CDN). Set `ML_PYTHON_BIN` in `.env` (`python` or `py` on Windows).

## Known Limitations
- Live workshop alerts (`MaintenancePredictionService`) are rule-based projections rather than trained ML inference.
- Experiments in `ml_experiments` tagged `engine = 'php'` (in-system PHP approximations) or `engine = 'unknown'` are not benchmark-grade; only `engine = 'python'` (`scikit-learn`) experiments should be used for benchmark figures.
- `JobCardController::uploadPhoto` stores inspection photos on the `public` disk (`/storage/...`), so direct asset URLs are not gated by policy.
- `ChatbotController` remains a monolithic single controller (`3,979` lines; intentionally kept unsplit during cleanup).
- Several admin, staff-management, client statement, and report endpoints still use unbounded `->get()` collections (`AdminController::companies()`, `StaffManagementController` attendance/leave/payroll views, `ReportController`) where existing templates expect collections rather than paginated results.
- Logged-in chatbot Gemini prompts still send registered vehicles' `brand`, `model`, and `mileage` (with pseudonymised `VEH-N` plates restored server-side), plus any unredacted user-typed free text.
- Guest chatbot PII redaction (`ChatbotController::redactGuestPii()`) is regex/pattern-based and best-effort only — free text that does not match email, phone, plate, or explicit name patterns can still reach Gemini.
- Three backend routes have no active UI caller: `admin.gemini.status` (`GET /admin/gemini/status`), `admin.predictive-analytics.experiments.predictions`, and `admin.predictive-analytics.chart-data`.
- Cross-version database compatibility beyond **MariaDB `11.8.9`** (such as MySQL 8.x) is untested in this environment.
- Automated route smoke testing (`RouteSmokePerRoleTest` / `docs/ROUTE_SMOKE_MATRIX.md`) exercises GET endpoints only (`POST`/`PUT`/`PATCH`/`DELETE` write endpoints are covered by feature workflow tests rather than an exhaustive matrix).

## Performance Notes
- **N+1 Eager Loading & Batched Scans:** Added missing eager loads on `AppointmentController` (`vehicle.owner.company`, `user.company`), `ClientController` (`user`, `vehicle.owner`), and `PredictiveAnalyticsController` (`verifier`), preloaded chunked `TripLog`, `ServiceHistory`, and `MaintenanceAlert` lookups inside `MaintenancePredictionService`, and consolidated multi-clone metrics in `researcherPanel()` / `getVerificationStats()` into single `selectRaw` aggregate queries. Phase 9.1 restored all consumer-read `SparePart` columns (`brand`, `supplier_name`, `supplier_contact`), deterministic secondary tie-breaking (`spare_part_id`), and `id`-ordered `JobType::cachedIntervals()` so `MaintenancePredictionService` matches Phase 6.5 outputs (`0` differences verified via `scripts/verify_prediction_equivalence.php`).
- **Verified Before / After Query Counts (cold cache unless noted):**
  - `/admin/dashboard` (cold cache): **407 -> 56 queries** (warm cache: `33`).
  - `/admin/appointments`: **45 -> 17 queries**.
  - `/admin/researcher-panel`: **29 -> 15 queries**.
  - `/client/dashboard`: **30 -> 22 queries**.
- **Caching & Freshness Rules:** Static workshop service types (`JobType::cachedAll()`) are cached for 10 minutes (`Cache::remember('job_types.all', 600, ...)`) and automatically invalidated via Eloquent `saved` / `deleted` model events plus `Cache::forget('job_types.all')` in `FreshSeeder` and `ReseedCommand`. Inventory stock (`SparePart`) and suppliers (`Supplier`) are never cached and instead queried once per request selecting only required columns.
- **Indexes & Test DB Safety:** Migration `2026_12_05_000001_add_phase7_performance_indexes` adds secondary indexes on `appointments` (`user_id, created_at`, `created_at`), `job_cards` (`current_stage, created_at`, `created_at`), `invoices` (`created_at`), `maintenance_alerts` (`urgency, created_at`, `created_at`), `spare_parts` (`category, name`, `stock`), `ml_prediction_comparisons` (`experiment_id, rf_confidence`, `experiment_id, created_at`), `ml_experiments` (`status, created_at`), and `users` (`company_id, role, status`), with `down()` restoring single-column FK backing indexes (`appointments.user_id`, `users.company_id`) before dropping composite indexes. `phpunit.xml` enforces `DB_DATABASE=teraju_test` and `tests/TestCase.php` rejects non-`*_test` databases.
