# Manual / Remote Sale — Implementation Plan

> Orders taken by phone, WhatsApp, Messenger, etc., entered by the Central Admin,
> fulfilled by the nearest outlet, delivered by own staff, cash handed back to the outlet.
> Companion to POS (physical counter sale, unchanged).
>
> **Implementation status (Dec 2026): Phases 0–3.5 implemented and tested** (350-test suite green). Phase 4 (map pin picker, rider mobile view, customer tracking link, return-pickup assignment) remains optional/future. Deltas from this plan are noted inline where they occurred.

## Locked decisions (Dec 2026)

1. **Delivery person = own staff** (Employee record), full details tracked (see §4).
2. **Nearest outlet by GPS coordinates**, but admin/manager can always manually choose another outlet.
3. **Delivery fee = manual amount field** on the sale, may be `0`.
4. **Payment: both** — advance (cash/bank/MFS) at creation and/or cash-on-delivery (COD).
5. **Owner = Central Admin.** Only the team Owner creates remote sales.
6. **Outlet-manager assignment is unverified** — Phase 0 below verifies/sets it up.
7. **Inter-outlet stock transfer by outlet managers** is part of this feature (see §7).

## 1. Principle

No parallel order system. A remote sale is a `sales_orders` row processed by the
existing `SalesOrderService` lifecycle (`draft → confirmed → dispatched → completed`,
stock reserve/deduct/release via `StockService`). This feature adds: a `remote`
channel, GPS outlet suggestion, outlet acceptance stage, rider assignment, and a
COD cash-verification stage. POS flow is untouched.

## 2. Actors & permissions

| Actor | Identity in system | Powers |
|---|---|---|
| Central Admin | Team **Owner** (`ownsTeam`) | Create/edit/cancel remote sales, choose/override outlet, record advance, reassign after rejection, view all reports |
| Outlet Manager | Staff/Admin user with `team_user.warehouse_id` = that outlet | Accept/reject orders for his outlet, assign rider, hand over goods, mark delivered, verify & deposit COD cash; request/approve/receive inter-outlet transfers for his outlet |
| Delivery Person | **Employee** (own staff, no login required) | Delivers, collects COD, returns cash + unsold goods |
| Customer | `customers` record | No login |

Enforcement: every manager action checks the user's assigned outlet
(`team_user.warehouse_id`); cross-outlet access returns 403. Owner bypasses scoping.

### Phase 0 — Outlet manager assignment verification (prerequisite)
- Audit: list outlets with no assigned manager user; list users with no outlet assigned.
- Settings → Team already supports branch/outlet assignment per member — use it.
- Remote Sales dashboard shows a setup warning until every `accepts_remote_sales`
  outlet has ≥1 assigned manager. Outlet inbox falls back to "unassigned" queue
  visible to Owner only (never silently to all staff).

## 3. Flow & statuses

```
Customer orders (call / WhatsApp / Messenger / Facebook)
 → Admin creates remote sale                     status: pending_outlet   (no stock reserved yet)
 → System suggests outlet (GPS nearest + in-radius + has stock)
 → Outlet manager: Accept ──► stock reserved    status: confirmed
                  Reject ──► reason required    status: rejected → admin reassigns or cancels
 → Manager assigns rider (own staff) + vehicle
 → Handover to rider  (Delivery Challan auto-created)
                                                status: dispatched (out_for_delivery)
     └─ stock short at this outlet? Manager raises inter-outlet transfer (§7)
        instead of rejecting; sale waits at accepted/pending-transfer
 → Rider delivers, collects COD                 status: delivered
 → Rider returns cash (+ goods if failed) to outlet
 → Manager counts cash → Verify & Deposit      status: completed
        match → payment recorded + deposit to outlet cash account + journal posted
        mismatch → discrepancy recorded, sale completes only on Owner override?
        (default: manager records discrepancy, Owner resolves in COD register)
```

> **Implementation note:** the stage lives in `remote_sale_deliveries.fulfillment_status`
> (`pending_outlet`, `rejected`, `accepted`, `rider_assigned`, `out_for_delivery`,
> `delivered`, `cash_verified`, …) instead of extending the `sales_orders.status`
> ENUM. Mapping: pending/rejected → order `draft`; accepted → `confirmed`;
> handover → `dispatched`; cash verified → `completed`.

- Cancel: Central Admin (pre-accept) or manager (pre-dispatch) — reserved stock released by existing logic.
- Failed delivery/refusal: goods return to outlet; restock via existing Returns flow; expected COD → 0.

## 4. Delivery-person tracking (full details)

`remote_sale_deliveries` (1-to-1 with sale) stores a **snapshot** at assignment
(history stays correct even if the employee record later changes):

- `employee_id` (FK, required — own staff only), `employee_name`, `employee_code`, `designation`, `phone` (snapshot)
- `vehicle_no`, `vehicle_type` (optional free text)
- `assigned_by/at`, `handed_over_at/by` (goods + challan serial handed to rider)
- `delivered_at`, `delivery_note`, `failed_reason` (if any)
- Cash: `expected_cod_amount`, `collected_from_customer` (rider-reported), `handed_to_outlet_at`, `cash_verified_amount`, `verified_by`, `discrepancy_amount`, `discrepancy_note`
- Links: `delivery_challan_id` (auto-created at handover, reusing existing
  driver/vehicle/address fields), `financial_transaction_id` (cash deposit)

Per-employee liability: dashboard/report sums verified-pending COD per rider
(“rider currently holds ৳X”) — owner can chase before assigning new deliveries.

## 5. GPS nearest-outlet

- `warehouses` (outlets): add `latitude`, `longitude` (decimal 10,7), `delivery_radius_km`, `accepts_remote_sales` (bool, default true). Entered manually on the outlet form (paste from Google Maps).
- `customers`: add `latitude`, `longitude` (nullable), `delivery_area`, `delivery_address` (defaults from `address`).
- Suggestion engine (`OutletSuggestionService`):
  1. Candidates = outlets with `accepts_remote_sales`, coords set, (radius empty or distance ≤ radius).
  2. Rank by haversine distance from customer coords.
  3. For each candidate (in distance order) check live available stock
     (`quantity − reserved_quantity` per item, lot `lockForUpdate` only at acceptance).
  4. Return ranked list with: distance km, delivery fee suggestion (none — fee is manual), stock-ok/short per item.
- Admin sees suggestion cards and can pick any outlet manually (override recorded with reason).
- Missing coords on customer: suggestion unavailable → manual pick only (still fully supported).
- Manual entry first; map-picker UI is a later enhancement.

## 6. Money

- Order totals reuse existing fields: `shipping_cost` = manual delivery fee input (default `0`, editable by Admin before acceptance; manager can flag wrong fee back to admin).
- **Advance** at creation: amount + financial account (cash/bank/MFS) → `recordPayment` + accounting post; sale becomes `partially_paid`; remainder = COD due.
- **COD expected** = `total_amount + delivery_fee − paid_amount`.
- **Verify & Deposit** (manager, atomic transaction):
  1. Record rider cash collected (may differ from expected → `discrepancy`).
  2. `recordPayment(collected)` if COD path; post journal via `AccountingService`.
  3. Deposit cash to the outlet's cash `FinancialAccount` (`FinancialAccountService`).
  4. Complete sale. Any shortfall stays as customer due **or** rider discrepancy per manager's recorded reason (configurable flag; default: shortfall = rider discrepancy, customer deemed paid what rider collected — owner reviews in COD register).

## 7. Inter-outlet stock transfer (manager workflow)

Today: Inventory page instant transfer (`StockService::transfer`, atomic paired
movements) open to any logged-in user. This feature adds the governed workflow;
instant transfer stays for Owner/emergency use.

**`stock_transfer_requests` + `stock_transfer_request_items`:**
- Header: from_outlet, to_outlet, status, reason (`remote_sale` | `replenish` | `manual`),
  linked `sales_order_id` (nullable), requested_by/at, approved_by/at, dispatched_by/at,
  received_by/at, reject/cancel reason.
- Items: product, variant, requested_qty, dispatched_qty, received_qty.

**Flow:**
1. **Request** — destination-outlet manager (or Owner/Admin, or from a remote
   sale's detail page when its outlet is short) creates request with items.
2. **Approve & dispatch** — source-outlet manager approves (or rejects with
   reason). On dispatch: `StockService::stockOut` at source
   (type `transfer_out`, reference = transfer request). Status `in_transit`.
3. **Receive** — destination manager confirms received qty per item (partial OK
   with note): `StockService::stockIn` at destination (type `transfer_in`).
   Status `received` (or `partially_received`).
4. Cancel allowed pre-dispatch; dispatched stock in transit can be received by
   Owner override.
- Scoping: create only for own outlet (as destination); approve/dispatch only
  own outlet (as source); receive only own outlet (as destination). Owner: all.
- Remote-sale shortcut: on a sale whose outlet lacks stock, “Request transfer”
  opens this flow prefilled; sale stays `pending_outlet`/`accepted` until goods
  arrive or admin reassigns the sale to the stocked outlet.

## 8. Schema summary (additive migrations only)

| Table | Additions |
|---|---|
| `sales_orders` | `sales_channel` enum(`pos`,`remote`) default `pos`; `order_source` enum(`call`,`whatsapp`,`messenger`,`facebook`,`other`) nullable; fulfillment outlet remains `warehouse_id` |
| `remote_sale_deliveries` | §4 fields (1-to-1, `sales_order_id` unique) |
| `customers` | `latitude`, `longitude`, `delivery_area`, `delivery_address` |
| `warehouses` | `latitude`, `longitude`, `delivery_radius_km`, `accepts_remote_sales` |
| `stock_transfer_requests` / `_items` | §7 fields |
| `outlet_delivery_zones` | *not needed* — GPS decided (§5); skip |
| `users`/`team_user` | no change (`warehouse_id` pivot already exists) |

`DeliveryChallan` reused as-is (auto-created at rider handover).

## 9. UI

| Screen | Who | Contents |
|---|---|---|
| Remote Sales → New | Owner | Customer search/quick-create → items w/ live stock at chosen outlet → GPS suggestion cards (distance, stock status) + manual outlet override → delivery fee (manual, default 0) → advance payment → source (call/WhatsApp/…) |
| Remote Sales list + detail | Owner | Status pipeline, timeline (created → suggested → accepted → rider → delivered → cash verified), rider/cash panel, challan & invoice PDFs, “Request transfer” shortcut |
| Outlet Orders inbox | Manager | His outlet's queue only: Accept/Reject (reason) → Assign Rider (employee dropdown filtered/suggested by designation) → Handover → Mark Delivered → Verify Cash & Deposit |
| Stock Transfers | Managers + Owner | My requests / awaiting my approval / awaiting my receipt; create form (from a sale or standalone) |
| COD Register (report) | Owner | Per outlet & per rider: expected, collected, verified, discrepancy, currently-held cash |

Sidebar (Sales group): *Remote Sales* (Owner), *Outlet Orders* (managers), *Stock Transfers* (managers). All labels use “Outlet”.

## 10. Build phases

| Phase | Scope |
|---|---|
| **0** ✅ implemented (Dec 2026) | Outlet-manager assignment audit + Settings → Team assignment check + dashboard warning (owner Remote Sales index lists outlets with no assigned manager) |
| **1 — MVP** ✅ implemented (Dec 2026) | Migrations (§8), `RemoteSaleService` (create→accept/reject→assign→handover→delivered→verify/deposit, wrapping `SalesOrderService`/`StockService`), Owner create page, Outlet inbox, sale timeline, permissions/scoping. GPS suggestion + manual delivery fee shipped here too (see §11). |
| **2 — GPS + transfers** ✅ implemented (Dec 2026) | Outlet/customer geo fields & forms, `OutletSuggestionService` (distance + stock-aware ranking, manual override), delivery-fee/advance handling, `StockTransferService` + Transfers UI, remote-sale shortage shortcut. Transfer lifecycle: `pending_approval → approved → in_transit → partially_received/received` (dispatch = stock-out at source, receive = stock-in at destination, repeatable partial receipts); reject/cancel pre-dispatch. |
| **3 — Hardening** ✅ implemented (Dec 2026) | COD register & rider liability reports, cash handover slip PDF, acceptance-ageing alerts, failed-delivery/return path, optional SMS/WhatsApp deep links. Delivered: `/cod-register` (per-rider + per-outlet expected/collected/verified/discrepancy/currently-held), `sales.cod-handover-slip` PDF, >24h pending flags (`metrics.overdue_pending` + row badges), failed delivery → restock-to-outlet + serial release + sale cancelled, WhatsApp links for customer & rider. Customer returns on remote sales (Phase 3.5): existing RMA restock/serial handling reused; `cash_refund` completions now withdraw from the outlet account, reduce the order's paid amount, and record the refund transaction on the return; COD register reports cash refunds per outlet; sale detail lists returns with a prefilled New Return shortcut. Return *pickup* logistics (rider collection) remain manual/Phase 4. |
| **4 — Optional** | Map pin picker, rider mobile view, customer tracking link |

**Tests per phase:** acceptance reserves at correct outlet; rejection → reassignment; GPS ranking vs manual override; stock-aware suggestion skipping dry outlets; transfer approve/dispatch/receive + partial receipt + sale linkage; COD match/short/overpaid paths incl. accounting + deposit; manager cross-outlet 403s on every action; Owner-only creation.

## 11. Defaults — resolved in implementation

- Discrepancy policy: shortfall = rider discrepancy recorded on the delivery (owner resolves via COD register); payment recorded = amount collected from customer; any remainder stays as order due. (§6 as built.)
- Suggestion radius: empty = unlimited; set per outlet in its form. Implemented as designed.
- Delivery fee: manual field per sale (decision 3), never auto-filled. Implemented as designed.
- GPS suggestion shipped in Phase 1 (not Phase 2 as originally tabled): outlet/customer geo fields, haversine ranking, stock-aware ordering, manual override — `OutletSuggestionService`.
- Return pickup logistics (assigning a rider to collect returned goods) deliberately deferred to Phase 4; restock/refund handling is fully implemented (§3 note / Phase 3 row).
