# AI-Driven Vehicle Repair and Fleet Management System
### Final Year Project (PSM) — Teraju Setia Enterprise

A workshop and corporate fleet management system for **Teraju Setia Enterprise**, built with **Laravel 13**, **Blade**, **Alpine.js**, **Tailwind CSS (CDN)**, and **MySQL** (run locally here via **Distrobox** + **Podman**, and compatible with **Laravel Herd** using the same code).

---

## Tech Stack

- **Backend:** Laravel 13 (`^13.8`), PHP 8.3+ (PHP 8.4 in the `laravel` Distrobox)
- **Required PHP Extensions:** `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `simplexml`, `zip` (`ext-zip`), `ctype`, `bcmath`, `curl`, `fileinfo`, `gd`
- **Frontend:** Blade Templates, Tailwind CSS (CDN), Alpine.js `3.14.9` (CDN), Chart.js (CDN)
- **Database:** Tested on **MariaDB `11.8.9`** (`11.8.9-MariaDB-ubu2404`) via Podman (`teraju-db` on `127.0.0.1:3306`); MySQL 8 and other versions are untested in this environment (compatible SQLite/MySQL configuration is used on Laravel Herd if running locally).
- **ML Research Engine:** Python 3 with `scikit-learn`, `pandas`, `numpy`, and `joblib`
- **Local Runtime:** Distrobox (`laravel`) + Podman (`teraju-db`), or Laravel Herd
- **Testing & Quality:** PHPUnit, Laravel Pint

---

## Core Modules

- **6-Stage Job Card Workflow:** `received` → `diagnosing` → `waiting_parts` → `repairing` → `quality_check` → `completed`, with transactional stock deductions (`lockForUpdate`) and an EDF schedule board.
- **Corporate Multi-PIC Fleet Portal:** Company-scoped fleet visibility (`company_id`) with Primary (max 2) and Secondary/Viewer (max 10) PIC roles, plus individual customer portals.
- **Intelligent Chatbot & Booking:** Bilingual (BM/EN) rule-based diagnostic assistant with optional Google Gemini AI integration and transactional slot booking.
- **Predictive Maintenance & Research Panel:** Rule-based live maintenance alerts (`MaintenancePredictionService`) plus an admin Python/scikit-learn comparison panel (`PredictiveAnalyticsController`).
- **Billing & Inventory:** SST-aware invoices, PDF export (`barryvdh/laravel-dompdf`), spare parts stock alerts, and purchase order tracking.

---

## Setup

1. **Clone the repository and install PHP dependencies:**
   ```bash
   git clone <repository-url> vehicle-repair-fleet-system
   cd vehicle-repair-fleet-system
   composer install
   ```

2. **Configure environment:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   php artisan storage:link
   ```
   Update `.env` with your database credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). On Laravel Herd, serve the folder via Herd and run `php artisan queue:listen --tries=1` if testing queued mailables; on this Distrobox setup, run Artisan commands inside `distrobox enter laravel`.

---

## Database Setup

On a fresh machine using Podman, create the `teraju-db` container (replace `<your-password>` with your chosen root password):

```bash
podman run -d --name teraju-db --restart unless-stopped \
  -e MARIADB_ROOT_PASSWORD=<your-password> \
  -e MARIADB_DATABASE=teraju \
  -p 3306:3306 \
  -v teraju-db-data:/var/lib/mysql \
  docker.io/library/mariadb:11
```

On an existing setup, start the container:

```bash
podman start teraju-db
```

Create the application and test databases (`teraju` and `teraju_test`):

```bash
podman exec teraju-db mariadb -uroot -p<your-password> -e "CREATE DATABASE IF NOT EXISTS teraju; CREATE DATABASE IF NOT EXISTS teraju_test;"
```

Notice that [phpunit.xml](phpunit.xml) forces `DB_DATABASE=teraju_test` and `tests/TestCase.php` throws an exception unless the active database name ends with `_test`, so automated tests never touch your `teraju` development database. (If your test user/host differs from `.env`, you can copy `.env` to `.env.testing` as an optional override.)

Run migrations and seeders, then verify the connection (inside `distrobox enter laravel`, or directly on Herd):

```bash
php artisan migrate:fresh --seed
php artisan app:status
```

---

## Python / ML Engine

The Predictive Analytics research scripts in `storage/app/ml_engine/` require Python 3 with:
- `scikit-learn` (verified `1.6.1`)
- `pandas` (verified `2.3.3`)
- `numpy` (verified `2.2.6`)
- `joblib` (verified `1.4.2`)

Configure the Python binary in `.env` (see [config/ml.php](config/ml.php)):

```env
# On Linux/macOS:
ML_PYTHON_BIN=python3
# On Windows (e.g. Herd on Windows), use "python" or "py":
# ML_PYTHON_BIN=python
```

Verify the Python runtime and packages inside the `laravel` Distrobox:

```bash
distrobox enter laravel -- python3 -c "import sklearn, pandas, numpy, joblib; print(sklearn.__version__)"
```

---

## Demo Credentials

All seeded accounts use the password `password`:

| Role | Portal | Email |
| :--- | :--- | :--- |
| Admin | `/admin/dashboard` | `admin@teraju.my` |
| Staff (Master Mechanic) | `/staff/dashboard` | `ridhwan@teraju.my` |
| Coordinator | `/coordinator/dashboard` | `aisyah@teraju.my` |
| Corporate PIC (Primary) | `/client/dashboard` | `hafiz@mulialogistik.com.my` |
| Corporate PIC (Secondary) | `/client/dashboard` | `fifi@mulialogistik.com.my` |
| Individual Customer | `/customer/dashboard` | `ain@example.com` |

---

## Testing & Formatting

```bash
distrobox enter laravel -- php artisan test
distrobox enter laravel -- ./vendor/bin/pint --test
```

To run the standalone Phase 8 `MaintenancePredictionService` behaviour-equivalence comparison against a git worktree:

```bash
git worktree add /tmp/teraju-before 9cf3512
rm -rf /tmp/teraju-before/vendor && cp -a vendor /tmp/teraju-before/vendor && cp .env /tmp/teraju-before/.env
distrobox enter laravel -- composer dump-autoload --working-dir=/tmp/teraju-before -q
distrobox enter laravel -- php scripts/verify_prediction_equivalence.php \
  --before-dir=/tmp/teraju-before --after-dir="$(pwd)" \
  --before-db=teraju_verify_before --after-db=teraju_verify_after
```
