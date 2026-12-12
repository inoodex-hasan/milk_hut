<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStockOperationException;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Membership;
use App\Models\Product;
use App\Models\RemoteSaleDelivery;
use App\Models\SalesOrder;
use App\Models\Team;
use App\Models\Warehouse;
use App\Services\FinancialAccountService;
use App\Services\OutletSuggestionService;
use App\Services\RemoteSaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class RemoteSaleController extends Controller
{
    protected function resolveTeamId(): int
    {
        $user = Auth::user();
        $teamId = $user?->current_team_id ?? $user?->currentTeam?->id;
        if (! $teamId) {
            $firstTeam = Team::first();
            if ($firstTeam) {
                $teamId = (int) $firstTeam->id;
                if ($user) {
                    $user->forceFill(['current_team_id' => $teamId])->save();
                }
            }
        }
        return (int) ($teamId ?? 1);
    }

    /** Central Admin = team owner (or platform super admin). */
    protected function isCentralAdmin($user = null): bool
    {
        $user = $user ?? Auth::user();
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }
        $teamId = $user->current_team_id;
        if ($user->currentTeam && $user->ownsTeam($user->currentTeam)) {
            return true;
        }
        $membership = Membership::where('user_id', $user->id)->where('team_id', $teamId)->first();

        return $membership && $membership->role === 'owner';
    }

    /** Strict outlet assignment (no default-outlet fallback). */
    protected function strictOutletId(int $teamId): ?int
    {
        $user = Auth::user();
        if (! $user) {
            return null;
        }
        $membership = Membership::where('user_id', $user->id)->where('team_id', $teamId)->first();
        if ($membership && $membership->warehouse_id) {
            return (int) $membership->warehouse_id;
        }
        if (! empty($user->warehouse_id)) {
            return (int) $user->warehouse_id;
        }

        return null;
    }

    protected function canManageOutletFor(SalesOrder $order, int $teamId): bool
    {
        if ($this->isCentralAdmin()) {
            return true;
        }

        return $this->strictOutletId($teamId) === (int) $order->warehouse_id;
    }

    protected function unassignedOutlets(int $teamId): array
    {
        $assignedIds = Membership::where('team_id', $teamId)
            ->whereNotNull('warehouse_id')
            ->pluck('warehouse_id')
            ->unique()
            ->all();

        return Warehouse::where('team_id', $teamId)
            ->where('is_active', true)
            ->where('accepts_remote_sales', true)
            ->whereNotIn('id', $assignedIds ?: [0])
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn ($w) => ['id' => $w->id, 'name' => $w->name, 'code' => $w->code])
            ->values()
            ->all();
    }

    public function index(Request $request)
    {
        abort_unless($this->isCentralAdmin(), 403, 'Only the Central Admin (owner) can view all remote sales.');

        $teamId = $this->resolveTeamId();

        $query = SalesOrder::where('team_id', $teamId)
            ->where('sales_channel', 'remote')
            ->with(['customer', 'warehouse', 'remoteDelivery.employee'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->input('search');
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('fulfillment_status'), function ($q) use ($request) {
                $q->whereHas('remoteDelivery', fn ($d) => $d->where('fulfillment_status', $request->input('fulfillment_status')));
            })
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->input('warehouse_id')));

        $orders = $query->latest('id')->paginate(15)->withQueryString();
        $orders->through(function ($o) {
            $d = $o->remoteDelivery;
            $o->setAttribute('acceptance_age_hours', ($d && $d->fulfillment_status === RemoteSaleDelivery::STATUS_PENDING_OUTLET && $d->created_at)
                ? (int) $d->created_at->diffInHours(now())
                : null);
            return $o;
        });

        $counts = RemoteSaleDelivery::where('team_id', $teamId)
            ->select('fulfillment_status', DB::raw('COUNT(*) as total'))
            ->groupBy('fulfillment_status')
            ->pluck('total', 'fulfillment_status');

        $overduePending = RemoteSaleDelivery::where('team_id', $teamId)
            ->where('fulfillment_status', RemoteSaleDelivery::STATUS_PENDING_OUTLET)
            ->where('created_at', '<=', now()->subHours(24))
            ->count();

        return Inertia::render('RemoteSales/Index', [
            'orders' => $orders,
            'warehouses' => fn () => Warehouse::where('team_id', $teamId)->where('is_active', true)->orderBy('name')->get(),
            'metrics' => [
                'pending_outlet' => (int) ($counts[RemoteSaleDelivery::STATUS_PENDING_OUTLET] ?? 0),
                'rejected' => (int) ($counts[RemoteSaleDelivery::STATUS_REJECTED] ?? 0),
                'out_for_delivery' => (int) ($counts[RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY] ?? 0)
                    + (int) ($counts[RemoteSaleDelivery::STATUS_RIDER_ASSIGNED] ?? 0)
                    + (int) ($counts[RemoteSaleDelivery::STATUS_ACCEPTED] ?? 0),
                'delivered_awaiting_cash' => (int) ($counts[RemoteSaleDelivery::STATUS_DELIVERED] ?? 0),
                'completed' => (int) ($counts[RemoteSaleDelivery::STATUS_CASH_VERIFIED] ?? 0),
                'overdue_pending' => $overduePending,
            ],
            'unassignedOutlets' => $this->unassignedOutlets($teamId),
            'filters' => [
                'search' => $request->input('search'),
                'fulfillment_status' => $request->input('fulfillment_status'),
                'warehouse_id' => $request->input('warehouse_id'),
            ],
        ]);
    }

    public function outletInbox(Request $request)
    {
        $teamId = $this->resolveTeamId();
        $outletId = $this->strictOutletId($teamId);

        $query = SalesOrder::where('team_id', $teamId)
            ->where('sales_channel', 'remote')
            ->with(['customer', 'warehouse', 'remoteDelivery.employee'])
            ->when($outletId, fn ($q) => $q->where('warehouse_id', $outletId))
            ->when($request->filled('fulfillment_status'), function ($q) use ($request) {
                $q->whereHas('remoteDelivery', fn ($d) => $d->where('fulfillment_status', $request->input('fulfillment_status')));
            })
            ->when(!$outletId, fn ($q) => $q->whereRaw('1 = 0'));

        $orders = $query->latest('id')->paginate(15)->withQueryString();
        $orders->through(function ($o) {
            $d = $o->remoteDelivery;
            $o->setAttribute('acceptance_age_hours', ($d && $d->fulfillment_status === RemoteSaleDelivery::STATUS_PENDING_OUTLET && $d->created_at)
                ? (int) $d->created_at->diffInHours(now())
                : null);
            return $o;
        });

        return Inertia::render('OutletOrders/Index', [
            'orders' => $orders,
            'myOutlet' => $outletId ? Warehouse::where('team_id', $teamId)->find($outletId) : null,
            'hasOutletAssignment' => $outletId !== null,
            'filters' => ['fulfillment_status' => $request->input('fulfillment_status')],
        ]);
    }

    public function create()
    {
        abort_unless($this->isCentralAdmin(), 403, 'Only the Central Admin (owner) can create remote sales.');

        $teamId = $this->resolveTeamId();

        $products = Product::where('team_id', $teamId)
            ->where('is_active', true)
            ->with(['stockLevels' => fn ($q) => $q->where('team_id', $teamId)])
            ->orderBy('name')
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'unit' => $p->unit,
                    'unit_price' => (float) ($p->unit_price ?? $p->selling_price),
                    'warranty_days' => (int) ($p->warranty_days ?? 0),
                    'stock_levels' => $p->stockLevels->map(fn ($sl) => [
                        'warehouse_id' => $sl->warehouse_id,
                        'available' => max(0, (float) $sl->quantity - (float) $sl->reserved_quantity),
                    ])->values()->all(),
                ];
            });

        return Inertia::render('RemoteSales/Create', [
            'customers' => fn () => Customer::where('team_id', $teamId)->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => fn () => Warehouse::where('team_id', $teamId)->where('is_active', true)->where('accepts_remote_sales', true)->orderBy('name')->get(),
            'products' => $products,
            'financialAccounts' => fn () => app(FinancialAccountService::class)->getActiveAccountsForTeam($teamId),
            'todayDate' => now()->format('Y-m-d'),
        ]);
    }

    public function suggestOutlets(Request $request, OutletSuggestionService $service)
    {
        abort_unless($this->isCentralAdmin(), 403);

        $validated = $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'items' => 'nullable|array',
            'items.*.product_id' => 'required_with:items|integer',
            'items.*.quantity' => 'required_with:items|numeric|min:0.01',
            'items.*.product_variant_id' => 'nullable|integer',
        ]);

        $teamId = $this->resolveTeamId();
        $items = collect($validated['items'] ?? [])->map(fn ($it) => [
            'product_id' => (int) $it['product_id'],
            'quantity' => (float) $it['quantity'],
            'product_variant_id' => $it['product_variant_id'] ?? null,
        ])->all();

        return response()->json([
            'suggestions' => $service->suggest(
                $teamId,
                isset($validated['latitude']) ? (float) $validated['latitude'] : null,
                isset($validated['longitude']) ? (float) $validated['longitude'] : null,
                $items,
            ),
        ]);
    }

    public function store(Request $request, RemoteSaleService $service)
    {
        abort_unless($this->isCentralAdmin(), 403, 'Only the Central Admin (owner) can create remote sales.');

        $teamId = $this->resolveTeamId();

        $rules = [
            'order_source' => 'required|in:call,whatsapp,messenger,facebook,other',
            'customer_mode' => 'required|in:existing,new',
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('team_id', $teamId)->where('accepts_remote_sales', true)],
            'suggested_warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('team_id', $teamId)],
            'outlet_override_reason' => 'nullable|string|max:255',
            'order_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'discount_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'delivery_fee' => 'nullable|numeric|min:0',
            'delivery_address' => 'required|string|max:1000',
            'delivery_area' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'paid_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('team_id', $teamId)],
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.warranty_days' => 'nullable|integer|min:0',
            'items.*.product_variant_id' => 'nullable|integer',
        ];

        if ((float) $request->input('paid_amount') > 0) {
            $rules['advance_financial_account_id'] = ['required', Rule::exists('financial_accounts', 'id')->where('team_id', $teamId)];
            $rules['advance_payment_reference'] = 'nullable|string|max:100';
        }

        if ($request->input('customer_mode') === 'new') {
            $rules['new_customer_name'] = 'required|string|max:255';
            $rules['new_customer_phone'] = 'required|string|max:50';
            $rules['new_customer_email'] = 'nullable|email|max:255';
        } else {
            $rules['customer_id'] = ['required', Rule::exists('customers', 'id')->where('team_id', $teamId)];
        }

        $validated = $request->validate($rules);

        $itemsData = array_map(fn ($it) => [
            'product_id' => (int) $it['product_id'],
            'quantity' => (float) $it['quantity'],
            'unit_price' => (float) $it['unit_price'],
            'warranty_days' => isset($it['warranty_days']) ? (int) $it['warranty_days'] : null,
            'product_variant_id' => $it['product_variant_id'] ?? null,
        ], $validated['items']);

        $subtotal = 0.0;
        foreach ($itemsData as $it) {
            $subtotal += $it['quantity'] * $it['unit_price'];
        }
        $grandTotal = max(0, $subtotal
            + (float) ($validated['tax_amount'] ?? 0)
            + (float) ($validated['delivery_fee'] ?? 0)
            - (float) ($validated['discount_amount'] ?? 0));

        $paidAmount = min((float) ($validated['paid_amount'] ?? 0), $grandTotal);

        $orderData = [
            'warehouse_id' => $validated['warehouse_id'],
            'order_date' => $validated['order_date'],
            'order_source' => $validated['order_source'],
            'suggested_warehouse_id' => $validated['suggested_warehouse_id'] ?? null,
            'outlet_override_reason' => $validated['outlet_override_reason'] ?? null,
            'delivery_fee' => (float) ($validated['delivery_fee'] ?? 0),
            'delivery_address' => $validated['delivery_address'],
            'delivery_area' => $validated['delivery_area'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'discount_amount' => (float) ($validated['discount_amount'] ?? 0),
            'tax_amount' => (float) ($validated['tax_amount'] ?? 0),
            'paid_amount' => $paidAmount,
            'notes' => $validated['notes'] ?? null,
            'advance_financial_account_id' => $validated['advance_financial_account_id'] ?? null,
            'advance_payment_reference' => $validated['advance_payment_reference'] ?? null,
        ];

        if ($validated['customer_mode'] === 'new') {
            $orderData['new_customer'] = [
                'name' => $validated['new_customer_name'],
                'phone' => $validated['new_customer_phone'],
                'address' => $validated['delivery_address'],
                'email' => $validated['new_customer_email'] ?? null,
            ];
        } else {
            $orderData['customer_id'] = $validated['customer_id'];
        }

        try {
            $order = $service->createRemoteSale($orderData, $itemsData, $teamId);

            return redirect()->route('remote-sales.show', $order->id)
                ->with('success', "Remote sale {$order->order_number} created and sent to {$order->warehouse?->name}.");
        } catch (InsufficientStockException | InvalidStockOperationException | \InvalidArgumentException $e) {
            return redirect()->back()->withInput()->withErrors(['items' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('Remote sale creation failed: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return redirect()->back()->withInput()->withErrors(['general' => 'Failed to create remote sale: ' . $e->getMessage()]);
        }
    }

    public function show(SalesOrder $order)
    {
        $teamId = $this->resolveTeamId();
        abort_if($order->team_id !== $teamId || $order->sales_channel !== 'remote', 404);
        abort_unless($this->canManageOutletFor($order, $teamId), 403);

        $order->load(['customer', 'warehouse', 'items.product', 'remoteDelivery.employee', 'remoteDelivery.suggestedOutlet', 'remoteDelivery.assignedOutlet', 'remoteDelivery.challan', 'returns.items.product']);
        $delivery = $order->remoteDelivery;
        $status = $delivery?->fulfillment_status;

        return Inertia::render('RemoteSales/Show', [
            'order' => $order,
            'delivery' => $delivery,
            'isCentralAdmin' => $this->isCentralAdmin(),
            'myOutletId' => $this->strictOutletId($teamId),
            'employees' => fn () => Employee::where('team_id', $teamId)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'employee_code', 'designation', 'phone']),
            'warehouses' => fn () => Warehouse::where('team_id', $teamId)->where('is_active', true)->where('accepts_remote_sales', true)->orderBy('name')->get(['id', 'name', 'code']),
            'financialAccounts' => fn () => app(FinancialAccountService::class)->getActiveAccountsForTeam($teamId),
            'can' => [
                'accept' => $status === RemoteSaleDelivery::STATUS_PENDING_OUTLET,
                'reject' => $status === RemoteSaleDelivery::STATUS_PENDING_OUTLET,
                'reassign' => $this->isCentralAdmin() && in_array($status, [RemoteSaleDelivery::STATUS_PENDING_OUTLET, RemoteSaleDelivery::STATUS_REJECTED], true),
                'assignRider' => in_array($status, [RemoteSaleDelivery::STATUS_ACCEPTED, RemoteSaleDelivery::STATUS_RIDER_ASSIGNED], true),
                'handover' => $status === RemoteSaleDelivery::STATUS_RIDER_ASSIGNED,
                'delivered' => $status === RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY,
                'verifyCash' => $status === RemoteSaleDelivery::STATUS_DELIVERED,
                'fail' => $status === RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY,
                'restock' => $status === RemoteSaleDelivery::STATUS_FAILED_DELIVERY && ! $delivery?->restocked_at,
                'cancel' => in_array($status, [RemoteSaleDelivery::STATUS_PENDING_OUTLET, RemoteSaleDelivery::STATUS_REJECTED, RemoteSaleDelivery::STATUS_ACCEPTED, RemoteSaleDelivery::STATUS_RIDER_ASSIGNED], true),
            ],
        ]);
    }

    public function accept(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        try {
            $service->accept($order, Auth::user());
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Order {$order->order_number} accepted. Stock reserved at outlet.");
    }

    public function reject(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        $validated = $request->validate(['reject_reason' => 'required|string|max:500']);
        try {
            $service->reject($order, Auth::user(), $validated['reject_reason']);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Order {$order->order_number} rejected and returned to Central Admin.");
    }

    public function reassign(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        abort_unless($this->isCentralAdmin(), 403);
        $teamId = $this->resolveTeamId();
        $validated = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('team_id', $teamId)->where('accepts_remote_sales', true)],
            'reason' => 'nullable|string|max:255',
        ]);
        try {
            $service->reassign($order, (int) $validated['warehouse_id'], $validated['reason'] ?? null);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Order {$order->order_number} reassigned and sent to the outlet.");
    }

    public function assignRider(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        $teamId = $this->resolveTeamId();
        $validated = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('team_id', $teamId)->where('status', 'active')],
            'vehicle_no' => 'nullable|string|max:50',
            'vehicle_type' => 'nullable|string|max:100',
        ]);
        try {
            $service->assignRider($order, Auth::user(), (int) $validated['employee_id'], $validated['vehicle_no'] ?? null, $validated['vehicle_type'] ?? null);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Delivery staff assigned for order {$order->order_number}.");
    }

    public function handover(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        try {
            $service->handoverToRider($order, Auth::user());
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Goods handed over to delivery staff for order {$order->order_number}.");
    }

    public function delivered(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        $validated = $request->validate([
            'collected_amount' => 'required|numeric|min:0',
            'delivery_note' => 'nullable|string|max:500',
        ]);
        try {
            $service->markDelivered($order, Auth::user(), (float) $validated['collected_amount'], $validated['delivery_note'] ?? null);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Order {$order->order_number} marked delivered.");
    }

    public function failDelivery(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        $validated = $request->validate(['failed_reason' => 'required|string|max:500']);
        try {
            $service->markFailed($order, Auth::user(), $validated['failed_reason']);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Order {$order->order_number} marked as failed delivery.");
    }

    public function restockFailed(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        try {
            $service->restockFailedDelivery($order, Auth::user());
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Returned goods restocked to outlet for order {$order->order_number}. Sale cancelled.");
    }

    public function codRegister(Request $request)
    {
        abort_unless($this->isCentralAdmin(), 403, 'Only the Central Admin (owner) can view the COD register.');

        $teamId = $this->resolveTeamId();

        $deliveries = RemoteSaleDelivery::where('team_id', $teamId)
            ->with(['salesOrder', 'assignedOutlet'])
            ->orderByDesc('id')
            ->get();

        $heldByRiders = 0.0;
        $verifiedTotal = 0.0;
        $discrepancyTotal = 0.0;
        $overduePending = 0;

        $perRider = [];
        $perOutlet = [];

        foreach ($deliveries as $d) {
            // Cash physically held by the rider right now
            $held = match ($d->fulfillment_status) {
                RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY => (float) $d->expected_cod_amount,
                RemoteSaleDelivery::STATUS_DELIVERED => (float) ($d->collected_amount ?? $d->expected_cod_amount),
                default => 0.0,
            };
            $heldByRiders += $held;
            if ($d->verified_amount !== null) {
                $verifiedTotal += (float) $d->verified_amount;
                $discrepancyTotal += (float) $d->discrepancy_amount;
            }
            if ($d->fulfillment_status === RemoteSaleDelivery::STATUS_PENDING_OUTLET
                && $d->created_at && $d->created_at->lte(now()->subHours(24))) {
                $overduePending++;
            }

            if ($d->delivery_employee_id) {
                $key = (int) $d->delivery_employee_id;
                $perRider[$key] ??= [
                    'employee_id' => $key,
                    'name' => $d->delivery_employee_name,
                    'code' => $d->delivery_employee_code,
                    'designation' => $d->delivery_employee_designation,
                    'phone' => $d->delivery_employee_phone,
                    'deliveries' => 0,
                    'expected' => 0.0,
                    'collected' => 0.0,
                    'verified' => 0.0,
                    'discrepancy' => 0.0,
                    'holding' => 0.0,
                ];
                $perRider[$key]['deliveries']++;
                $perRider[$key]['expected'] += (float) $d->expected_cod_amount;
                $perRider[$key]['collected'] += (float) ($d->collected_amount ?? 0);
                $perRider[$key]['verified'] += (float) ($d->verified_amount ?? 0);
                $perRider[$key]['discrepancy'] += (float) $d->discrepancy_amount;
                $perRider[$key]['holding'] += $held;
            }

            if ($d->assigned_outlet_id) {
                $key = (int) $d->assigned_outlet_id;
                $perOutlet[$key] ??= [
                    'outlet_id' => $key,
                    'outlet_name' => $d->assignedOutlet?->name ?? '—',
                    'deliveries' => 0,
                    'pending_outlet' => 0,
                    'out_for_delivery' => 0,
                    'delivered_awaiting_cash' => 0,
                    'completed' => 0,
                    'verified' => 0.0,
                    'discrepancy' => 0.0,
                    'holding' => 0.0,
                ];
                $perOutlet[$key]['deliveries']++;
                match ($d->fulfillment_status) {
                    RemoteSaleDelivery::STATUS_PENDING_OUTLET, RemoteSaleDelivery::STATUS_REJECTED => $perOutlet[$key]['pending_outlet']++,
                    RemoteSaleDelivery::STATUS_ACCEPTED, RemoteSaleDelivery::STATUS_RIDER_ASSIGNED, RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY => $perOutlet[$key]['out_for_delivery']++,
                    RemoteSaleDelivery::STATUS_DELIVERED => $perOutlet[$key]['delivered_awaiting_cash']++,
                    RemoteSaleDelivery::STATUS_CASH_VERIFIED => $perOutlet[$key]['completed']++,
                    default => null,
                };
                $perOutlet[$key]['verified'] += (float) ($d->verified_amount ?? 0);
                $perOutlet[$key]['discrepancy'] += (float) $d->discrepancy_amount;
                $perOutlet[$key]['holding'] += $held;
            }
        }

        $cashRefunds = \App\Models\ProductReturn::where('team_id', $teamId)
            ->where('status', 'completed')
            ->where('refund_type', 'cash_refund')
            ->whereHas('salesOrder', fn ($q) => $q->where('sales_channel', 'remote'))
            ->get(['id', 'warehouse_id', 'refund_amount']);

        $refundsTotal = round((float) $cashRefunds->sum('refund_amount'), 2);
        $refundsPerOutlet = $cashRefunds->groupBy('warehouse_id')
            ->map(fn ($rows) => round((float) $rows->sum('refund_amount'), 2))
            ->all();

        foreach ($perOutlet as &$outletRow) {
            $outletRow['refunds'] = $refundsPerOutlet[$outletRow['outlet_id']] ?? 0.0;
        }
        unset($outletRow);

        $recent = $deliveries->take(50)->map(fn ($d) => [
            'id' => $d->id,
            'order_number' => $d->salesOrder?->order_number,
            'outlet' => $d->assignedOutlet?->name,
            'rider' => $d->delivery_employee_name,
            'status' => $d->fulfillment_status,
            'expected' => (float) $d->expected_cod_amount,
            'collected' => $d->collected_amount !== null ? (float) $d->collected_amount : null,
            'verified' => $d->verified_amount !== null ? (float) $d->verified_amount : null,
            'discrepancy' => (float) $d->discrepancy_amount,
            'delivered_at' => $d->delivered_at?->toDateTimeString(),
            'verified_at' => $d->verified_at?->toDateTimeString(),
        ])->values()->all();

        return Inertia::render('RemoteSales/CodRegister', [
            'metrics' => [
                'held_by_riders' => round($heldByRiders, 2),
                'verified_total' => round($verifiedTotal, 2),
                'discrepancy_total' => round($discrepancyTotal, 2),
                'refunds_total' => $refundsTotal,
                'overdue_pending' => $overduePending,
                'total_deliveries' => $deliveries->count(),
            ],
            'perRider' => array_values($perRider),
            'perOutlet' => array_values($perOutlet),
            'recent' => $recent,
        ]);
    }

    public function verifyCash(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        $teamId = $this->resolveTeamId();
        $validated = $request->validate([
            'verified_amount' => 'required|numeric|min:0',
            'financial_account_id' => ['required', Rule::exists('financial_accounts', 'id')->where('team_id', $teamId)],
            'discrepancy_note' => 'nullable|string|max:500',
        ]);
        try {
            $service->verifyCash($order, Auth::user(), (float) $validated['verified_amount'], (int) $validated['financial_account_id'], $validated['discrepancy_note'] ?? null);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Cash verified and deposited for order {$order->order_number}.");
    }

    public function cancel(Request $request, SalesOrder $order, RemoteSaleService $service)
    {
        $this->guardManager($order);
        try {
            $service->cancelRemoteSale($order);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', "Remote sale {$order->order_number} cancelled.");
    }

    protected function guardManager(SalesOrder $order): void
    {
        $teamId = $this->resolveTeamId();
        abort_if($order->team_id !== $teamId || $order->sales_channel !== 'remote', 404);
        abort_unless($this->canManageOutletFor($order, $teamId), 403, 'This remote sale belongs to another outlet.');
    }
}
