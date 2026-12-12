# Inoodex Inventory

Single-client ERP for one company: inventory & warehousing, procurement, sales/POS,
customer/vendor dues, double-entry accounting, workshop services, project costing,
and HR/payroll — with PDF invoices/receipts and Excel reports.

This is **not** a multi-tenant SaaS. There is no super-admin console, no plans or
subscriptions, no public registration, and no marketing landing page: `/` redirects
to `/login` (guests) or `/dashboard` (staff). All data belongs to one pinned company
workspace (`Team::first()`); staff accounts are created by the owner under
**Settings → Team**.

## Stack

- PHP 8.2+ (developed on 8.3) · Laravel 11 · MySQL 8
- Inertia.js 3 + Vue 3 (Composition API) + Tailwind CSS 3 + Vite 5
- Laravel Jetstream/Fortify auth (email or phone login, optional Cloudflare
  Turnstile, phone-OTP password reset via BulkSMSBD) · Spatie Permission (teams)
- mPDF for PDF documents · Maatwebsite Excel for exports

## Setup

Prerequisites: PHP 8.2+, Composer 2, Node 18/20+, MySQL 8.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
# Edit .env: DB_DATABASE=inoodex_inventory (create the database first),
# TURNSTILE_SITE_KEY / TURNSTILE_SECRET_KEY (optional, enables captcha on login),
# SMS_DRIVER=log for local OTP testing, or bulksmsbd + BULKSMSBD_* for real SMS.
php artisan migrate --seed
php artisan storage:link
npm run build
php artisan serve
```

Seeded owner login: `admin@company.com` / `password` — **change this immediately**
outside local development. The seeder also creates the "Main Store" warehouse and
the three invoice templates.

## Modules

| Area | Highlights |
|---|---|
| Inventory | Warehouses, stock levels with atomic `lockForUpdate()` moves, immutable stock-movement ledger, transfers/adjustments, batches & expiry |
| Catalog | Products + variants, categories, brands, serials & warranties, SKU/barcode, Excel import/export |
| Procurement | Vendors (+ opening balances), purchase orders with partial receiving, vendor dues & payment vouchers |
| Sales | Quotations → sales orders → delivery challans, live stock badges, % tax/VAT, customer dues (+ opening balances), returns/RMA, warranty claims |
| POS | High-speed terminal with real-time stock limits, camera/barcode scanning, 80mm thermal slip and A4 invoice PDFs |
| Workshop | Service tickets with spare-parts stock depletion, labor charges, token/invoice PDFs |
| Projects | Job costing, items/costs/bills against customers |
| HR | Employees, payroll runs with salary-slip PDFs, expense categories |
| Accounting | Chart of accounts, manual + automatic double-entry journals, cash/bank/MFS accounts, bank reconciliation, trial balance / P&L / balance sheet / general ledger |
| Reports | Financial summary with 7 date presets, sales/purchase/expense/revenue ledgers, stock valuation, low-stock, movements, batch expiry, aging, profitability (Excel + PDF) |
| Settings | Company branding/currency/invoice templates & PDF margins, order custom charges (landed costs), team members & roles, maintenance mode |

Core business rules live in `app/Services` (`StockService`, `SalesOrderService`,
`PurchaseOrderService`, `AccountingService`, …); controllers stay thin and Vue
pages live in `resources/js/Pages`.

## Testing

```bash
php artisan test                # full suite (SQLite in-memory, see phpunit.xml)
php artisan test --filter=StockServiceTest
```

Turnstile is automatically skipped when `APP_ENV=testing`.

## Deployment notes

- After deploying new routes, flush caches so Inertia's shared Ziggy payload and
  settings refresh: `php artisan optimize:clear` (Ziggy payload is cached for 1h).
  Always run `php artisan view:clear` when dependencies change — stale compiled
  Blade views in `storage/framework/views` can reference removed packages.
- Run `php artisan storage:link` once; uploaded logos/product images are served
  from `public/storage`.
- There are **no scheduled commands** — `routes/console.php` is intentionally empty.
  The former recurring-invoice engine and TA/DA claims were removed in the
  single-client conversion.

## Historical docs

`ABOUT.md` and `WORKFLOW.md` predate the single-client conversion and describe the
removed SaaS platform (super admin, plans, landing pages, BOM/manufacturing,
recurring invoices). They are kept for reference only — **this README and the code
are the source of truth.**
