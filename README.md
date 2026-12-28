# ASVI Inventory Management System

Internal main store & site material control application for **Apollo Solar Ventures Inc.**  
Built with **Laravel 12**, **PHP 8.2+**, **Eloquent ORM**, **Blade**, **MySQL**, **Bootstrap 5**, **Bootstrap Icons**, and **Chart.js** (compiled via Vite).

---

## 1. Prerequisites (XAMPP)
- PHP **8.2+**
- Composer **2.x**
- Node.js **18+** & npm
- XAMPP MySQL / MariaDB running on `127.0.0.1:3306`

---

## 2. Create the Database in XAMPP / phpMyAdmin
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`).
3. Create an empty database named `asvi_inventory` (collation `utf8mb4_unicode_ci`), or run:
   ```sql
   CREATE DATABASE asvi_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

---

## 3. Environment Configuration (`.env`)
Copy `.env.example` to `.env` if needed and confirm these settings:

```env
APP_NAME="ASVI Inventory"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=asvi_inventory
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=file
CACHE_STORE=file
```

> **Production Note:** Set `APP_ENV=production` and `APP_DEBUG=false` before deploying to any shared or production server.

---

## 4. Installation & Run Commands
```bash
composer install
npm install
npm run build
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Then open `http://127.0.0.1:8000` in your browser.

On Windows, `php artisan serve` cuts off large files (such as signed CONFORME scans) and serves one person at a time.
For daily use run `tools\start-app.ps1` instead. It starts MySQL and XAMPP's Apache with `tools/apache.conf`, then opens the app.
It expects XAMPP in `C:\xampp`.

**Updating a PC that already has the app:** `git pull`, `composer install`, `npm install`, `npm run build`,
back up the database, `php artisan migrate`, then `php artisan db:seed --class=RoleSeeder` to add any new roles.
`.env`, the Google files in `storage/app/private`, uploaded files and the database are not in Git; copy them yourself.
Only one PC should write to the Google Sheet ledger.

> **Important Database Safety Warning:** **NEVER** run `php artisan migrate:fresh` on a database containing real or production data — it drops all tables and permanently destroys all records. Use `php artisan migrate` for incremental schema updates only.

---

## 5. Seeded Accounts (Change Passwords Immediately)
The database seeder creates three sample accounts so you can test each role. **Change all default passwords immediately after first login.**

| Role | Email | Default Password |
|---|---|---|
| **Admin** | `admin@apollosolar.local` | `Admin@ASVI2026!` |
| **Staff (Sample)** | `staff@apollosolar.local` | `Staff@ASVI2026!` |
| **Crew Lead (Sample)** | `crewlead@apollosolar.local` | `Crew@ASVI2026!` |

---

## 6. Role Access Summary
- **Admin:** Full access to all modules, Dashboard, approvals (Crew Lead Material Requests, Stock Corrections, Physical Count variances), Delivery Receipt Void, Transaction Reversal, historical backdating, and **Admin Settings** (Users, Roles, Projects, Historical CSV Import, System Info). Own Material Requests auto-approve on submit.
- **Staff:** Full CRUD on Item Catalog, Categories, Subcategories, and Suppliers; Receive Stock (deliveries, opening balances, direct purchases); Issue / Release (approved requests & manual issues); Return & Adjustment (site returns & correction requests); Blind Physical Count submission; Transaction History + CSV export; read-only view of Material Requests.
- **Crew Lead:** Read-only access to Item Catalog; create Material Requests and cancel own pending requests; scoped view of own/assigned Material Requests.
- **Project Owner (sales):** creates job orders from the approved BOQ, attaches the signed CONFORME and hands them over; sees own job orders and clients. No supplier prices.
- **Secretary:** books or returns job orders, client profiles, supplier contacts, RFQs, quotations and purchase orders.
- **Technical:** views job orders, clients and the calendar. No prices and no CONFORME.

Create accounts under **Admin Settings → Users → New user**. Choosing a role ticks its usual access boxes; an Admin can change
them for each person. (`php artisan asvi:create-user` also works and gives the role's usual access.)

---

## 7. Backup Tips
- Regularly export `asvi_inventory` using **phpMyAdmin → Export** or `mysqldump`:
  ```bash
  mysqldump -u root asvi_inventory > asvi_inventory_backup_$(date +%F).sql
  ```
- Keep `.env` backed up securely outside version control.

---

## 8. Google Sheet Sync (the sheet is the master copy)
The **ASVI Inventory Ledger** Google Sheet is the source of truth. The database copies it every 5 minutes:
items, categories (with BOQ Part), suppliers, projects, units, adjustment reasons, and every row of
Beginning Inventory, Deliveries, Issued and Adjustments. Rows whose Remarks start with `SAMPLE` are skipped.
While `INVENTORY_SHEET_IS_MASTER=true` (the default), stock and catalog screens in the app are read-only;
Material Requests still work.

**Setup**
1. Put the service-account key at `storage/app/private/google-service-account.json` (never commit it) and share the sheet with that account's email as **Viewer**.
   If your organization blocks service-account keys, save a **Desktop app** OAuth client file as
   `storage/app/private/google-oauth-client.json` and run `php artisan asvi:google-login` once instead.
   The app then acts as the Google account that signed in, which needs Editor access to the sheet.
2. Optional `.env` overrides: `GOOGLE_SHEETS_SPREADSHEET_ID`, `GOOGLE_SERVICE_ACCOUNT_JSON`, `GOOGLE_SHEETS_SYNC_MINUTES`, `INVENTORY_SHEET_IS_MASTER`.

**Commands**
```bash
php artisan asvi:sync-sheet            # sync now
php artisan asvi:sync-sheet --dry-run  # show what would change, save nothing
php artisan asvi:purge-demo            # one-time: remove the demo catalog before the first sync
```
Admins can also press **Sync now** under **Admin Settings → Google Sheet Sync**, which lists every run, skipped rows, and items whose On Hand differs from the sheet's Stock On Hand tab.

**Automatic sync on Windows** (run once in Command Prompt):
```bat
schtasks /Create /SC MINUTE /MO 1 /TN "ASVI Sheet Sync" /TR "wscript.exe \"C:\xampp\htdocs\ASVI Inventory\tools\run-scheduler.vbs\"" /F
```
The task runs while you are signed in to Windows and MySQL is running.

---

## 9. Job Orders and RFQs
Job order → stock set aside → secretary books it → RFQ per supplier → quotation → purchase order → receive → deliver.

- RFQs are emailed through Gmail. Enable the **Gmail API** in the same Google Cloud project, set `RFQ_FROM_ADDRESS` in `.env`,
  then run `php artisan asvi:google-login --gmail` once and sign in as that address.
- While testing, set `RFQ_TEST_RECIPIENT` in `.env`. Every RFQ email then goes to that address and never to a supplier.
- Without Gmail, download the PDF, send it yourself and press **I sent it another way**.
- The letterhead on the PDF comes from `config/company.php`.
