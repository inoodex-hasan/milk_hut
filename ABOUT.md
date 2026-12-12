# Inoodex Inventory — Single-Client ERP

> **Status:** Current system documentation (updated Dec 2026). This replaces the earlier SaaS-era edition of this file. For setup commands see `README.md`; for the remote-sale feature design see `MANUAL_SALE_PLAN.md`.

## Overview

Inoodex Inventory is a **single-company ERP**: one pinned workspace (`Team::first()`), staff added by the Owner, no public registration, no plans/subscriptions, no marketing landing page (`/` redirects to login/dashboard). "Warehouse" records are called **Outlets** in the UI (godowns keep type `warehouse` internally); code, routes and DB columns still use `warehouse_id`.

## Stack (verified)

| Layer | Technology |
|---|---|
| Backend | PHP 8.2+ · Laravel 11 · MySQL 8 |
| Frontend | Inertia.js 3 · Vue 3.5 (Composition API) · Tailwind CSS 3.4 · Vite 5 |
| Auth | Jetstream/Fortify — email or phone login, phone-OTP password reset (BulkSMSBD, `log` driver locally), optional Cloudflare Turnstile (auto-skipped in tests) |
| RBAC | Spatie Permission (per-team roles: `owner`, `admin`, `staff`, `viewer`) |
| Documents | mPDF (invoices, challans, receipts, payslips, COD slips), Maatwebsite Excel exports |
| Tests | PHPUnit, SQLite in-memory — **350 passed, 3 skipped** (`php artisan test`) |

Scale: 278 routes · 49 models · 16 services · 60 Vue pages.

## Architecture

```
Vue 3 SPA (Inertia)
  → SecurityHeaders → SetTenantContext → CheckMaintenanceMode → HandleInertiaRequests
  → Controllers (thin) → Services → Eloquent (BelongsToTenant global scope)
  → MySQL
```

- **Tenancy:** `BelongsToTenant` trait + `TenantScope` add `WHERE team_id = current` to every query and auto-fill `team_id` on create. `SetTenantContext` pins users to the single company team and syncs Spatie permission team id.
- **Outlet scoping:** team memberships carry `warehouse_id` (Settings → Team). Outlet managers are strict-scoped — their queues/actions only touch their assigned outlet (no default-outlet fallback). Owner (“Central Admin”) sees everything.
- **Stock integrity:** `StockService` uses transactions + `lockForUpdate()` and writes an immutable `StockMovement` ledger (in / out / transfer_in / transfer_out / adjustment) with reference type/id and actor.
- **Accounting:** double-entry via `AccountingService` (chart of accounts, journals, trial balance, P&L, balance sheet, general ledger) plus cash/bank/MFS `FinancialAccount`s with deposit/withdraw transactions. Operational sales/purchases/payments post through these — no manual double-entry needed for routine flows.
- **Maintenance mode:** DB-backed `SiteSetting` toggle with hash_equals bypass secret; Owner/Admin always pass; `/up`, login and assets stay reachable.

## Modules

**Inventory & catalog** — outlets/godowns, products + variants, categories, brands, Excel import/export, batch/lot & expiry, reorder alerts, serial numbers & warranties, stock levels, adjustments, cycle counts, and manager-to-manager **inter-outlet transfers** (request → approve → dispatch → receive, partial receipts supported).

**Procurement** — vendors (with opening balances that auto-create `PO-OPEN-*` + journal), purchase orders (draft → ordered → partially received → received; short-receive recreates the vendor due), vendor dues & payment vouchers.

**Sales (counter)** — quotations → sales orders → delivery challans; live stock badges; % tax/VAT; customer dues with opening balances (`INV-OPEN-*`); returns/RMA with restock, serial handling and credit notes; `cash_refund` returns withdraw from the outlet account and reduce the order's paid amount.

**POS** — high-speed terminal, camera/barcode scanning, enforced real-time stock limits, multi-method splits, 80mm thermal slip and A4 invoice PDFs.

**Remote (manual) sales** — see `MANUAL_SALE_PLAN.md`. Channel orders (call/WhatsApp/Messenger): Owner creates → GPS/stock-aware outlet suggestion (manual override allowed) → outlet manager accepts (stock reserved) or rejects → own-staff rider assigned (snapshot details + vehicle) → handover (stock deducted, challan auto-created) → delivered with COD collected → manager verifies cash, deposits to outlet account, records any discrepancy → sale completes. Failed delivery restocks goods and cancels the sale. COD register reports expected/collected/verified/discrepancy/held-per-rider, per outlet, plus cash refunds issued. Orders pending outlet acceptance >24h are flagged.

**Workshop** — service tickets with spare-parts stock depletion, labor charges, token/invoice PDFs.

**Projects** — job costing: items, costs, client bills, payments.

**HR & finance ops** — employees, monthly payroll with payslip PDFs, expense categories & daily expenses.

**Financial accounts & reconciliation** — cash/bank/MFS accounts, bank reconciliation, full double-entry statements (trial balance, P&L, balance sheet, general ledger, cash book).

**Reports** — financial summary (7 date presets; sales/purchase/expense/revenue scopes; multi-sheet Excel + mPDF), stock valuation, low stock, movements, batch expiry, stock aging, profitability.

**Settings** — company branding/currency/invoice templates & PDF margins, order custom charges (landed costs), team members/roles/outlet assignments, maintenance mode & SMS gateway.

## Key entities

`teams` · `users` (+memberships with outlet assignment) · `warehouses` (outlets/godowns, GPS + delivery radius + accepts-remote flag) · `products`/variants/categories/brands/serials · `stock_levels`/`stock_movements` · `suppliers`/`purchase_orders`/`vendor_dues` · `customers` (geo fields) · `sales_orders` (`sales_channel` pos/remote, `order_source`)/items/serials · `remote_sale_deliveries` (rider + COD trail) · `stock_transfer_requests`/items · `quotations` · `delivery_challans` · `product_returns` (refund transaction tracking) · `service_tickets` · `projects`/costs/bills · `employees`/`payrolls`/`expenses` · `financial_accounts`/`financial_transactions` · `chart_of_accounts`/`journal_entries` · `site_settings`.

## Running & testing

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # set MySQL DB_* in .env
php artisan migrate --seed                          # owner: admin@company.com / password (change it!)
php artisan storage:link && npm run build
php artisan serve
php artisan test                                    # 350 passed, 3 skipped
php artisan view:clear                              # after dependency changes
php artisan optimize:clear                          # after deploying new routes (Ziggy cache 1h)
```

Seeded login is `admin@company.com` / `password` — change it outside local development. There are no scheduled commands (`routes/console.php` is intentionally empty).

## History note

Earlier versions of this project were a multi-tenant SaaS (super-admin console, plans, landing pages, BOM manufacturing, recurring invoices, TA/DA claims). All of that was removed in the single-client conversion; migrations for recurring invoices and TA/DA were dropped. If a doc mentions those features, this file and the code win.
