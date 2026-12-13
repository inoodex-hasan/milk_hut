<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockTransferRequest;
use App\Models\Team;
use App\Models\Warehouse;
use App\Services\StockTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class StockTransferController extends Controller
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

    protected function isCentralAdmin(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }
        if ($user->currentTeam && $user->ownsTeam($user->currentTeam)) {
            return true;
        }
        $membership = Membership::where('user_id', $user->id)->where('team_id', $user->current_team_id)->first();

        return $membership && $membership->role === 'owner';
    }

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

    public function index(Request $request)
    {
        $teamId = $this->resolveTeamId();
        $outletId = $this->strictOutletId($teamId);
        $isAdmin = $this->isCentralAdmin();

        $query = StockTransferRequest::where('team_id', $teamId)
            ->with(['fromOutlet', 'toOutlet', 'salesOrder', 'requester', 'items.product'])
            ->when(!$isAdmin, function ($q) use ($outletId) {
                // Managers see transfers touching their outlet only
                $q->where(function ($sub) use ($outletId) {
                    $sub->where('from_warehouse_id', $outletId)
                        ->orWhere('to_warehouse_id', $outletId);
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->input('search');
                $q->where(function ($sub) use ($search) {
                    $sub->where('transfer_number', 'like', "%{$search}%")
                        ->orWhereHas('salesOrder', fn ($so) => $so->where('order_number', 'like', "%{$search}%"));
                });
            });

        return Inertia::render('Transfers/Index', [
            'transfers' => $query->latest('id')->paginate(15)->withQueryString(),
            'myOutletId' => $outletId,
            'isCentralAdmin' => $isAdmin,
            'filters' => [
                'status' => $request->input('status'),
                'search' => $request->input('search'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $teamId = $this->resolveTeamId();

        $products = Product::where('team_id', $teamId)
            ->where('is_active', true)
            ->with(['stockLevels' => fn ($q) => $q->where('team_id', $teamId)])
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'unit' => $p->unit,
                'stock_levels' => $p->stockLevels->map(fn ($sl) => [
                    'warehouse_id' => $sl->warehouse_id,
                    'available' => max(0, (float) $sl->quantity - (float) $sl->reserved_quantity),
                ])->values()->all(),
            ]);

        return Inertia::render('Transfers/Create', [
            'warehouses' => fn () => Warehouse::where('team_id', $teamId)->where('is_active', true)->orderBy('name')->get(),
            'products' => $products,
            'myOutletId' => $this->strictOutletId($teamId),
            'prefill' => [
                'sales_order_id' => $request->input('sales_order_id') ? (int) $request->input('sales_order_id') : null,
                'to_warehouse_id' => $request->input('to_warehouse_id') ? (int) $request->input('to_warehouse_id') : null,
            ],
        ]);
    }

    public function store(Request $request, StockTransferService $service)
    {
        $teamId = $this->resolveTeamId();

        $validated = $request->validate([
            'from_warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('team_id', $teamId)],
            'to_warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('team_id', $teamId), 'different:from_warehouse_id'],
            'sales_order_id' => ['nullable', Rule::exists('sales_orders', 'id')->where('team_id', $teamId)],
            'reason_code' => 'nullable|in:remote_sale,replenish,manual',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('team_id', $teamId)],
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.product_variant_id' => 'nullable|integer',
        ]);

        // Managers may only request transfers INTO their own outlet
        abort_unless(
            $this->isCentralAdmin() || $this->strictOutletId($teamId) === (int) $validated['to_warehouse_id'],
            403,
            'You can only request transfers into your assigned outlet.'
        );

        if (!empty($validated['sales_order_id'])) {
            $sale = SalesOrder::where('team_id', $teamId)->findOrFail($validated['sales_order_id']);
            if ((int) $sale->warehouse_id !== (int) $validated['to_warehouse_id']) {
                return back()->withInput()->withErrors([
                    'sales_order_id' => 'Linked sale belongs to a different outlet — destination must match the sale outlet.',
                ]);
            }
        }

        try {
            $transfer = $service->createRequest([
                'from_warehouse_id' => $validated['from_warehouse_id'],
                'to_warehouse_id' => $validated['to_warehouse_id'],
                'sales_order_id' => $validated['sales_order_id'] ?? null,
                'reason_code' => $validated['reason_code'] ?? (!empty($validated['sales_order_id']) ? 'remote_sale' : 'manual'),
                'notes' => $validated['notes'] ?? null,
            ], $validated['items'], $teamId, Auth::user());
        } catch (\App\Exceptions\InsufficientStockException | \App\Exceptions\InvalidStockOperationException | \InvalidArgumentException | \DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Stock transfer creation failed: ' . $e->getMessage());
            return back()->withInput()->withErrors(['general' => 'Failed to create transfer request. Please try again.']);
        }

        return redirect()->route('stock-transfers.show', $transfer->id)
            ->with('success', "Transfer {$transfer->transfer_number} created and sent to the source outlet.");
    }

    public function show(Request $request, StockTransferRequest $transfer)
    {
        $teamId = $this->resolveTeamId();
        abort_if($transfer->team_id !== $teamId, 404);

        $outletId = $this->strictOutletId($teamId);
        $isAdmin = $this->isCentralAdmin();
        abort_unless(
            $isAdmin || $outletId === (int) $transfer->from_warehouse_id || $outletId === (int) $transfer->to_warehouse_id,
            403
        );

        $transfer->load(['fromOutlet', 'toOutlet', 'salesOrder.customer', 'requester', 'approver', 'dispatcher', 'receiver', 'items.product', 'items.variant']);

        $isSource = $isAdmin || $outletId === (int) $transfer->from_warehouse_id;
        $isDest = $isAdmin || $outletId === (int) $transfer->to_warehouse_id;

        return Inertia::render('Transfers/Show', [
            'transfer' => $transfer,
            'can' => [
                'approve' => $isSource && $transfer->status === StockTransferRequest::STATUS_PENDING,
                'reject' => $isSource && in_array($transfer->status, [StockTransferRequest::STATUS_PENDING, StockTransferRequest::STATUS_APPROVED], true),
                'dispatch' => $isSource && $transfer->status === StockTransferRequest::STATUS_APPROVED,
                'receive' => $isDest && in_array($transfer->status, [StockTransferRequest::STATUS_IN_TRANSIT, StockTransferRequest::STATUS_PARTIALLY_RECEIVED], true),
                'cancel' => ($isAdmin || (int) $transfer->requested_by === (int) Auth::id())
                    && in_array($transfer->status, [StockTransferRequest::STATUS_PENDING, StockTransferRequest::STATUS_APPROVED], true),
            ],
        ]);
    }

    public function approve(Request $request, StockTransferRequest $transfer, StockTransferService $service)
    {
        $this->guardSource($transfer);
        return $this->runTransferAction(
            fn () => $service->approve($transfer, Auth::user()),
            "Transfer {$transfer->transfer_number} approved. You can now dispatch the goods."
        );
    }

    public function reject(Request $request, StockTransferRequest $transfer, StockTransferService $service)
    {
        $this->guardSource($transfer);
        $validated = $request->validate(['reject_reason' => 'required|string|max:500']);
        return $this->runTransferAction(
            fn () => $service->reject($transfer, Auth::user(), $validated['reject_reason']),
            "Transfer {$transfer->transfer_number} rejected."
        );
    }

    public function dispatch(Request $request, StockTransferRequest $transfer, StockTransferService $service)
    {
        $this->guardSource($transfer);
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer',
            'items.*.dispatched_qty' => 'required|numeric|min:0.01',
        ]);

        $quantities = collect($validated['items'])->pluck('dispatched_qty', 'id')->all();

        return $this->runTransferAction(
            fn () => $service->dispatch($transfer, Auth::user(), $quantities),
            "Transfer {$transfer->transfer_number} dispatched from {$transfer->fromOutlet?->name}."
        );
    }

    public function receive(Request $request, StockTransferRequest $transfer, StockTransferService $service)
    {
        $this->guardDestination($transfer);
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer',
            'items.*.received_qty' => 'required|numeric|min:0',
        ]);

        $quantities = collect($validated['items'])->pluck('received_qty', 'id')->all();

        return $this->runTransferAction(
            fn () => $service->receive($transfer, Auth::user(), $quantities),
            "Goods received for transfer {$transfer->transfer_number}."
        );
    }

    public function cancel(Request $request, StockTransferRequest $transfer, StockTransferService $service)
    {
        $teamId = $this->resolveTeamId();
        abort_if($transfer->team_id !== $teamId, 404);
        abort_unless(
            $this->isCentralAdmin() || (int) $transfer->requested_by === (int) Auth::id(),
            403,
            'Only the requester or Central Admin can cancel this transfer.'
        );

        return $this->runTransferAction(
            fn () => $service->cancel($transfer, Auth::user()),
            "Transfer {$transfer->transfer_number} cancelled."
        );
    }

    protected function runTransferAction(callable $fn, string $successMessage)
    {
        try {
            $fn();
            return back()->with('success', $successMessage);
        } catch (\App\Exceptions\InsufficientStockException | \App\Exceptions\InvalidStockOperationException | \InvalidArgumentException | \DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Stock transfer action failed: ' . $e->getMessage());
            return back()->withErrors(['general' => 'Operation failed. Please try again.']);
        }
    }

    protected function guardSource(StockTransferRequest $transfer): void
    {
        $teamId = $this->resolveTeamId();
        abort_if($transfer->team_id !== $teamId, 404);
        abort_unless(
            $this->isCentralAdmin() || $this->strictOutletId($teamId) === (int) $transfer->from_warehouse_id,
            403,
            'Only the source outlet manager can do this.'
        );
    }

    protected function guardDestination(StockTransferRequest $transfer): void
    {
        $teamId = $this->resolveTeamId();
        abort_if($transfer->team_id !== $teamId, 404);
        abort_unless(
            $this->isCentralAdmin() || $this->strictOutletId($teamId) === (int) $transfer->to_warehouse_id,
            403,
            'Only the destination outlet manager can receive this transfer.'
        );
    }
}
