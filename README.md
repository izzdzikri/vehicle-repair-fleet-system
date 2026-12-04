# AI-Driven Vehicle Repair and Fleet Management System
### Final Year Project (PSM) — Teraju Setia Enterprise

A workshop and corporate fleet management system for **Teraju Setia Enterprise**, built with **Laravel 13**, **Blade**, **Alpine.js**, **Tailwind CSS (CDN)**, and **MySQL** running on **Laravel Herd**.

---

## Tech Stack

- **Backend:** Laravel 13 (`^13.8`), PHP 8.3+
- **Frontend:** Blade Templates, Tailwind CSS (CDN), Alpine.js `3.14.9` (CDN), Chart.js (CDN)
- **Database:** MySQL
- **Local Environment:** Laravel Herd
- **Testing & Quality:** PHPUnit, Laravel Pint

---

## Core Modules

- **6-Stage Job Card Workflow:** `received` → `diagnosing` → `waiting_parts` → `repairing` → `quality_check` → `completed`, with transactional stock deductions (`lockForUpdate`) and an EDF schedule board.
- **Corporate Multi-PIC Fleet Portal:** Company-scoped fleet visibility (`company_id`) with Primary (max 2) and Secondary/Viewer (max 10) PIC roles, plus individual customer portals.
- **Intelligent Chatbot & Booking:** Bilingual (BM/EN) rule-based diagnostic assistant with optional Google Gemini AI integration and transactional slot booking.
- **Predictive Maintenance & Research Panel:** Rule-based live maintenance alerts (`MaintenancePredictionService`) plus an admin Python/scikit-learn comparison panel (`PredictiveAnalyticsController`).
- **Billing & Inventory:** SST-aware invoices, PDF export (`barryvdh/laravel-dompdf`), spare parts stock alerts, and purchase order tracking.

---

## Setup on Laravel Herd

1. **Clone into your Herd sites folder and install PHP dependencies:**
   ```bash
   git clone <repository-url> vehicle-repair-fleet-system
   cd vehicle-repair-fleet-system
   composer install
   ```

2. **Configure environment:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Update `.env` with your local MySQL credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).

3. **Migrate and seed demo data:**
   ```bash
   php artisan migrate:fresh --seed
   ```

4. **Run queue listener (optional, for queued mailables):**
   ```bash
   php artisan queue:listen --tries=1
   ```
   Visit the site via Laravel Herd (e.g. `http://vehicle-repair-fleet-system.test`) or run `composer dev`.

---

## Database Setup

Ensure MySQL is running on `127.0.0.1:3306` (on Herd, start your local MySQL service; on this Linux Podman setup, start the `teraju-db` container):

```bash
podman start teraju-db
```

Create the application and test databases (`teraju` and `teraju_test`, matching `.env` and `.env.testing`), then run all migrations and seeders:

```bash
php artisan migrate:fresh --seed
```

Verify the database connection and seeded counts:

```bash
php artisan app:status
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
php artisan test
./vendor/bin/pint --test
```
