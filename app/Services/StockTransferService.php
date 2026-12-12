<?php

namespace App\Services;

use App\Exceptions\InvalidStockOperationException;
use App\Models\Product;
use App\Models\StockTransferRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StockTransferService
{
    public function __construct(protected StockService $stockService)
    {
    }

    /**
     * @param  array<int, array{product_id:int, quantity:float, product_variant_id?:?int}>  $items
     */
    public function createRequest(array $data, array $items, int $teamId, User $requester): StockTransferRequest
    {
        if (empty($items)) {
            throw new InvalidStockOperationException('A transfer request must contain at least one item.');
        }
        if ((int) $data['from_warehouse_id'] === (int) $data['to_warehouse_id']) {
            throw new InvalidStockOperationException('Source and destination outlets cannot be the same.');
        }

        return DB::transaction(function () use ($data, $items, $teamId, $requester) {
            $productIds = array_unique(array_column($items, 'product_id'));
            $exists = Product::where('team_id', $teamId)->whereIn('id', $productIds)->count();
            if ($exists !== count($productIds)) {
                throw new \InvalidArgumentException('One or more products do not belong to the active organization.');
            }

            $transfer = StockTransferRequest::create([
                'team_id' => $teamId,
                'transfer_number' => $this->generateNumber($teamId),
                'from_warehouse_id' => $data['from_warehouse_id'],
                'to_warehouse_id' => $data['to_warehouse_id'],
                'sales_order_id' => $data['sales_order_id'] ?? null,
                'status' => StockTransferRequest::STATUS_PENDING,
                'reason_code' => $data['reason_code'] ?? 'manual',
                'notes' => $data['notes'] ?? null,
                'requested_by' => $requester->id,
            ]);

            foreach ($items as $item) {
                $transfer->items()->create([
                    'team_id' => $teamId,
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'] ?? null,
                    'requested_qty' => $item['quantity'],
                ]);
            }

            return $transfer->fresh(['items.product']);
        });
    }

    public function approve(StockTransferRequest $transfer, User $user): StockTransferRequest
    {
        $this->assertStatus($transfer, [StockTransferRequest::STATUS_PENDING], 'Approved');
        $transfer->forceFill([
            'status' => StockTransferRequest::STATUS_APPROVED,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ])->save();

        return $transfer->fresh();
    }

    public function reject(StockTransferRequest $transfer, User $user, string $reason): StockTransferRequest
    {
        $this->assertStatus($transfer, [StockTransferRequest::STATUS_PENDING, StockTransferRequest::STATUS_APPROVED], 'Rejected');
        $transfer->forceFill([
            'status' => StockTransferRequest::STATUS_REJECTED,
            'rejected_by' => $user->id,
            'rejected_at' => now(),
            'reject_reason' => $reason,
        ])->save();

        return $transfer->fresh();
    }

    /**
     * Dispatch approved goods from the source outlet (stock-out at source).
     *
     * @param  array<int|string, float>  $quantities  item id => dispatched qty (defaults to requested)
     */
    public function dispatch(StockTransferRequest $transfer, User $user, array $quantities = []): StockTransferRequest
    {
        $this->assertStatus($transfer, [StockTransferRequest::STATUS_APPROVED], 'Dispatched');

        return DB::transaction(function () use ($transfer, $user, $quantities) {
            $transfer->loadMissing(['items.product', 'toOutlet']);

            foreach ($transfer->items as $item) {
                $qty = (float) ($quantities[$item->id] ?? $item->requested_qty);
                if ($qty <= 0) {
                    throw new InvalidStockOperationException("Dispatched quantity for '{$item->product?->name}' must be greater than zero.");
                }
                if ($qty > (float) $item->requested_qty) {
                    throw new InvalidStockOperationException("Dispatched quantity for '{$item->product?->name}' exceeds the requested quantity.");
                }

                $this->stockService->stockOut(
                    warehouseId: (int) $transfer->from_warehouse_id,
                    productId: (int) $item->product_id,
                    quantity: $qty,
                    variantId: $item->product_variant_id ? (int) $item->product_variant_id : null,
                    referenceType: StockTransferRequest::class,
                    referenceId: (int) $transfer->id,
                    reason: "Transfer {$transfer->transfer_number} dispatched to {$transfer->toOutlet?->name}",
                );

                $item->forceFill(['dispatched_qty' => $qty])->save();
            }

            $transfer->forceFill([
                'status' => StockTransferRequest::STATUS_IN_TRANSIT,
                'dispatched_by' => $user->id,
                'dispatched_at' => now(),
            ])->save();

            return $transfer->fresh(['items.product']);
        });
    }

    /**
     * Receive goods at the destination outlet (stock-in). Supports partial
     * receipts across multiple calls until everything dispatched has arrived.
     *
     * @param  array<int|string, float>  $quantities  item id => additional received qty
     */
    public function receive(StockTransferRequest $transfer, User $user, array $quantities): StockTransferRequest
    {
        $this->assertStatus($transfer, [StockTransferRequest::STATUS_IN_TRANSIT, StockTransferRequest::STATUS_PARTIALLY_RECEIVED], 'Received');

        return DB::transaction(function () use ($transfer, $user, $quantities) {
            $transfer->loadMissing(['items.product', 'fromOutlet']);

            $anyReceived = false;
            foreach ($transfer->items as $item) {
                $addQty = (float) ($quantities[$item->id] ?? 0);
                if ($addQty < 0) {
                    throw new InvalidStockOperationException("Received quantity for '{$item->product?->name}' cannot be negative.");
                }
                $newReceived = (float) $item->received_qty + $addQty;
                if ($newReceived > (float) $item->dispatched_qty) {
                    throw new InvalidStockOperationException("Received quantity for '{$item->product?->name}' exceeds the dispatched quantity.");
                }
                if ($addQty <= 0) {
                    continue;
                }
                $anyReceived = true;

                $this->stockService->stockIn(
                    warehouseId: (int) $transfer->to_warehouse_id,
                    productId: (int) $item->product_id,
                    quantity: $addQty,
                    unitCost: $item->product ? (float) $item->product->cost_price : null,
                    variantId: $item->product_variant_id ? (int) $item->product_variant_id : null,
                    referenceType: StockTransferRequest::class,
                    referenceId: (int) $transfer->id,
                    reason: "Transfer {$transfer->transfer_number} received from {$transfer->fromOutlet?->name}",
                );

                $item->forceFill(['received_qty' => $newReceived])->save();
            }

            if (! $anyReceived) {
                throw new InvalidStockOperationException('Enter at least one received quantity greater than zero.');
            }

            $allReceived = $transfer->items->every(
                fn ($item) => (float) $item->received_qty >= (float) $item->dispatched_qty
            );

            $transfer->forceFill([
                'status' => $allReceived ? StockTransferRequest::STATUS_RECEIVED : StockTransferRequest::STATUS_PARTIALLY_RECEIVED,
                'received_by' => $user->id,
                'received_at' => now(),
            ])->save();

            return $transfer->fresh(['items.product']);
        });
    }

    public function cancel(StockTransferRequest $transfer, User $user): StockTransferRequest
    {
        $this->assertStatus($transfer, [StockTransferRequest::STATUS_PENDING, StockTransferRequest::STATUS_APPROVED], 'Cancelled');
        $transfer->forceFill([
            'status' => StockTransferRequest::STATUS_CANCELLED,
            'cancelled_by' => $user->id,
        ])->save();

        return $transfer->fresh();
    }

    protected function generateNumber(int $teamId): string
    {
        $prefix = 'ST-' . Carbon::now()->format('Ymd') . '-';
        $last = StockTransferRequest::withTrashed()
            ->where('team_id', $teamId)
            ->where('transfer_number', 'LIKE', $prefix . '%')
            ->latest('id')
            ->first();

        $nextNum = $last ? str_pad((int) substr($last->transfer_number, -4) + 1, 4, '0', STR_PAD_LEFT) : '0001';

        return $prefix . $nextNum;
    }

    protected function assertStatus(StockTransferRequest $transfer, array $allowed, string $action): void
    {
        if (! in_array($transfer->status, $allowed, true)) {
            throw new InvalidStockOperationException(
                "Transfer can only be {$action} while status is one of [".implode(', ', $allowed)."]; current status is '{$transfer->status}'."
            );
        }
    }
}
