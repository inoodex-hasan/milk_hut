<?php

namespace App\Services;

use App\Exceptions\InvalidStockOperationException;
use App\Models\DeliveryChallan;
use App\Models\DeliveryChallanItem;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\RemoteSaleDelivery;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RemoteSaleService
{
    public function __construct(
        protected SalesOrderService $salesOrderService,
        protected OutletSuggestionService $suggestionService,
        protected StockService $stockService,
        protected SerialService $serialService,
    ) {
    }

    /**
     * Create a remote sale (status remains `draft` on the order until the
     * outlet accepts; the fulfilment stage lives on the delivery record).
     *
     * $data keys (beyond SalesOrderService::createOrder keys):
     *  order_source, delivery_fee (stored as shipping_cost), delivery_address,
     *  delivery_area, latitude, longitude, suggested_warehouse_id,
     *  advance_financial_account_id, advance_payment_reference
     */
    public function createRemoteSale(array $data, array $items, int $teamId): SalesOrder
    {
        return DB::transaction(function () use ($data, $items, $teamId) {
            $orderData = [
                'team_id' => $teamId,
                'customer_id' => $data['customer_id'] ?? null,
                'new_customer' => $data['new_customer'] ?? null,
                'warehouse_id' => $data['warehouse_id'],
                'order_date' => $data['order_date'] ?? now()->toDateString(),
                'discount_amount' => $data['discount_amount'] ?? 0,
                'tax_amount' => $data['tax_amount'] ?? 0,
                'shipping_cost' => $data['delivery_fee'] ?? 0,
                'additional_charges' => $data['additional_charges'] ?? null,
                'additional_charges_total' => $data['additional_charges_total'] ?? 0,
                'paid_amount' => $data['paid_amount'] ?? 0,
                'notes' => $data['notes'] ?? null,
            ];

            $order = $this->salesOrderService->createOrder($orderData, $items);

            $order->forceFill([
                'sales_channel' => 'remote',
                'order_source' => $data['order_source'] ?? null,
            ])->save();

            // Persist geo data on the customer record for future suggestions
            $geo = array_filter([
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'delivery_area' => $data['delivery_area'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');
            if ($geo && $order->customer) {
                $order->customer->forceFill($geo)->save();
            }

            $suggestedId = $data['suggested_warehouse_id'] ?? null;
            $reason = null;
            if ($suggestedId && (int) $suggestedId === (int) $order->warehouse_id) {
                $suggested = $this->suggestionService->suggest(
                    $teamId,
                    isset($data['latitude']) ? (float) $data['latitude'] : null,
                    isset($data['longitude']) ? (float) $data['longitude'] : null,
                    $items,
                );
                foreach ($suggested as $row) {
                    if ((int) $row['warehouse_id'] === (int) $suggestedId) {
                        $reason = $row['distance_km'] !== null
                            ? "Nearest stocked outlet ({$row['distance_km']} km)"
                            : 'System suggested outlet';
                        break;
                    }
                }
            } elseif ($suggestedId) {
                $reason = 'Outlet manually overridden by Central Admin';
            }

            $delivery = RemoteSaleDelivery::create([
                'team_id' => $teamId,
                'sales_order_id' => $order->id,
                'fulfillment_status' => RemoteSaleDelivery::STATUS_PENDING_OUTLET,
                'suggested_warehouse_id' => $suggestedId,
                'suggestion_reason' => $reason,
                'assigned_outlet_id' => $order->warehouse_id,
                'outlet_override_reason' => $data['outlet_override_reason'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? $order->customer?->delivery_address ?? $order->customer?->address,
                'delivery_area' => $data['delivery_area'] ?? $order->customer?->delivery_area,
                'latitude' => $data['latitude'] ?? $order->customer?->latitude,
                'longitude' => $data['longitude'] ?? $order->customer?->longitude,
            ]);

            // Advance payment deposit (mirrors SalesOrderController::pay)
            $advance = (float) ($data['paid_amount'] ?? 0);
            if ($advance > 0 && !empty($data['advance_financial_account_id'])) {
                $account = FinancialAccount::where('team_id', $teamId)->findOrFail($data['advance_financial_account_id']);
                $txn = $account->deposit($advance, [
                    'reference_type' => SalesOrder::class,
                    'reference_id' => $order->id,
                    'reference_number' => $data['advance_payment_reference'] ?? null,
                    'description' => "Advance payment for Remote Sale #{$order->order_number}",
                ]);
                $delivery->forceFill(['advance_financial_transaction_id' => $txn->id])->save();
            }

            return $order->fresh(['items', 'remoteDelivery', 'customer', 'warehouse']);
        });
    }

    public function accept(SalesOrder $order, User $manager): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_PENDING_OUTLET], 'Accepted');

        return DB::transaction(function () use ($order, $manager, $delivery) {
            // confirmOrder reserves stock at the assigned outlet
            $this->salesOrderService->confirmOrder($order->fresh());

            $delivery->forceFill([
                'fulfillment_status' => RemoteSaleDelivery::STATUS_ACCEPTED,
                'accepted_by' => $manager->id,
                'accepted_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'reject_reason' => null,
            ])->save();

            return $delivery->fresh();
        });
    }

    public function reject(SalesOrder $order, User $manager, string $reason): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_PENDING_OUTLET], 'Rejected');

        $delivery->forceFill([
            'fulfillment_status' => RemoteSaleDelivery::STATUS_REJECTED,
            'rejected_by' => $manager->id,
            'rejected_at' => now(),
            'reject_reason' => $reason,
        ])->save();

        return $delivery->fresh();
    }

    public function reassign(SalesOrder $order, int $warehouseId, ?string $reason = null): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_PENDING_OUTLET, RemoteSaleDelivery::STATUS_REJECTED], 'Reassigned');

        return DB::transaction(function () use ($order, $warehouseId, $reason, $delivery) {
            $order->forceFill(['warehouse_id' => $warehouseId])->save();

            $delivery->forceFill([
                'fulfillment_status' => RemoteSaleDelivery::STATUS_PENDING_OUTLET,
                'assigned_outlet_id' => $warehouseId,
                'outlet_override_reason' => $reason,
                'rejected_by' => null,
                'rejected_at' => null,
                'reject_reason' => null,
                'accepted_by' => null,
                'accepted_at' => null,
            ])->save();

            return $delivery->fresh();
        });
    }

    public function assignRider(SalesOrder $order, User $manager, int $employeeId, ?string $vehicleNo, ?string $vehicleType): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_ACCEPTED, RemoteSaleDelivery::STATUS_RIDER_ASSIGNED], 'Rider assigned');

        $employee = Employee::where('team_id', $order->team_id)->where('status', 'active')->findOrFail($employeeId);

        $delivery->forceFill([
            'fulfillment_status' => RemoteSaleDelivery::STATUS_RIDER_ASSIGNED,
            'delivery_employee_id' => $employee->id,
            'delivery_employee_name' => $employee->name,
            'delivery_employee_code' => $employee->employee_code,
            'delivery_employee_designation' => $employee->designation,
            'delivery_employee_phone' => $employee->phone,
            'vehicle_no' => $vehicleNo,
            'vehicle_type' => $vehicleType,
            'assigned_rider_by' => $manager->id,
            'assigned_rider_at' => now(),
        ])->save();

        return $delivery->fresh();
    }

    public function handoverToRider(SalesOrder $order, User $manager): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_RIDER_ASSIGNED], 'Handed over');

        return DB::transaction(function () use ($order, $manager, $delivery) {
            $fresh = $order->fresh(['items']);

            // Deduct stock (dispatchOrder releases the reservation first)
            $this->salesOrderService->dispatchOrder($fresh);

            $challan = $this->createChallan($fresh, $delivery);

            $expectedCod = max(0.0, (float) $fresh->fresh()->total_amount - (float) $fresh->fresh()->paid_amount);

            $delivery->forceFill([
                'fulfillment_status' => RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY,
                'handed_over_by' => $manager->id,
                'handed_over_at' => now(),
                'delivery_challan_id' => $challan->id,
                'expected_cod_amount' => $expectedCod,
            ])->save();

            return $delivery->fresh();
        });
    }

    public function markDelivered(SalesOrder $order, User $manager, float $collectedAmount, ?string $note = null): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY], 'Delivered');

        $delivery->forceFill([
            'fulfillment_status' => RemoteSaleDelivery::STATUS_DELIVERED,
            'delivered_at' => now(),
            'collected_amount' => $collectedAmount,
            'delivery_note' => $note,
        ])->save();

        if ($delivery->delivery_challan_id) {
            DeliveryChallan::where('id', $delivery->delivery_challan_id)->update(['status' => 'delivered']);
        }

        return $delivery->fresh();
    }

    public function markFailed(SalesOrder $order, User $manager, string $reason): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_OUT_FOR_DELIVERY, RemoteSaleDelivery::STATUS_RIDER_ASSIGNED], 'Marked failed');

        $delivery->forceFill([
            'fulfillment_status' => RemoteSaleDelivery::STATUS_FAILED_DELIVERY,
            'failed_reason' => $reason,
        ])->save();

        return $delivery->fresh();
    }

    /**
     * Goods returned to the outlet after a failed delivery: restock every
     * ordered item, release any allocated serials, and cancel the sale.
     * Any advance already paid stays recorded on the order (customer credit
     * handling remains with the existing dues/returns flows).
     */
    public function restockFailedDelivery(SalesOrder $order, User $manager): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_FAILED_DELIVERY], 'Restocked');
        if ($delivery->restocked_at) {
            throw new InvalidStockOperationException('This failed delivery has already been restocked.');
        }

        return DB::transaction(function () use ($order, $delivery) {
            $fresh = $order->fresh(['items.product']);

            foreach ($fresh->items as $item) {
                $this->stockService->stockIn(
                    warehouseId: (int) $fresh->warehouse_id,
                    productId: (int) $item->product_id,
                    quantity: (float) $item->quantity,
                    unitCost: $item->unit_cost !== null ? (float) $item->unit_cost : null,
                    variantId: $item->product_variant_id ? (int) $item->product_variant_id : null,
                    referenceType: SalesOrder::class,
                    referenceId: (int) $fresh->id,
                    reason: "Failed delivery restock for SO #{$fresh->order_number}",
                );
            }

            $this->serialService->releaseSerialsForCancelledSale($fresh);

            $fresh->forceFill(['status' => 'cancelled'])->save();

            $delivery->forceFill([
                'restocked_at' => now(),
                'expected_cod_amount' => 0,
            ])->save();

            if ($delivery->delivery_challan_id) {
                DeliveryChallan::where('id', $delivery->delivery_challan_id)->update(['status' => 'returned']);
            }

            return $delivery->fresh();
        });
    }

    public function verifyCash(SalesOrder $order, User $manager, float $verifiedAmount, int $financialAccountId, ?string $note = null): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [RemoteSaleDelivery::STATUS_DELIVERED], 'Cash verified');

        return DB::transaction(function () use ($order, $manager, $verifiedAmount, $financialAccountId, $note, $delivery) {
            $fresh = $order->fresh();
            $expected = (float) $delivery->expected_cod_amount;
            $collected = $delivery->collected_amount !== null ? (float) $delivery->collected_amount : $expected;

            // Record what the customer actually paid the rider as settled payment
            $dueBefore = max(0.0, (float) $fresh->total_amount - (float) $fresh->paid_amount);
            $toRecord = min($collected, $dueBefore);
            if ($toRecord > 0) {
                $this->salesOrderService->recordPayment($fresh, $toRecord);
            }

            // Deposit the cash the outlet physically counted
            $txnId = null;
            if ($verifiedAmount > 0) {
                $account = FinancialAccount::where('team_id', $order->team_id)->findOrFail($financialAccountId);
                $txn = $account->deposit($verifiedAmount, [
                    'reference_type' => SalesOrder::class,
                    'reference_id' => $order->id,
                    'reference_number' => $order->order_number,
                    'description' => "COD cash verified at outlet for Remote Sale #{$order->order_number}",
                ]);
                $txnId = $txn->id;
            }

            $delivery->forceFill([
                'fulfillment_status' => RemoteSaleDelivery::STATUS_CASH_VERIFIED,
                'handed_cash_at' => now(),
                'cash_handed_by' => $manager->id,
                'verified_amount' => $verifiedAmount,
                'verified_by' => $manager->id,
                'verified_at' => now(),
                'discrepancy_amount' => round($verifiedAmount - $expected, 2),
                'discrepancy_note' => $note,
                'financial_transaction_id' => $txnId,
            ])->save();

            $this->salesOrderService->completeOrder($order->fresh());

            return $delivery->fresh();
        });
    }

    public function cancelRemoteSale(SalesOrder $order): RemoteSaleDelivery
    {
        $delivery = $this->deliveryOrFail($order);
        $this->assertStatus($delivery, [
            RemoteSaleDelivery::STATUS_PENDING_OUTLET,
            RemoteSaleDelivery::STATUS_REJECTED,
            RemoteSaleDelivery::STATUS_ACCEPTED,
            RemoteSaleDelivery::STATUS_RIDER_ASSIGNED,
        ], 'Cancelled');

        return DB::transaction(function () use ($order, $delivery) {
            // Releases reserved stock when confirmed; no-op stock-wise when draft
            $this->salesOrderService->cancelOrder($order->fresh());

            $delivery->forceFill(['fulfillment_status' => RemoteSaleDelivery::STATUS_CANCELLED])->save();

            return $delivery->fresh();
        });
    }

    protected function createChallan(SalesOrder $order, RemoteSaleDelivery $delivery): DeliveryChallan
    {
        $prefix = 'DC-' . Carbon::now()->format('Ymd') . '-';
        $last = DeliveryChallan::withTrashed()->where('team_id', $order->team_id)
            ->where('challan_number', 'LIKE', $prefix . '%')
            ->latest('id')->first();
        $nextNum = $last ? str_pad((int) substr($last->challan_number, -4) + 1, 4, '0', STR_PAD_LEFT) : '0001';

        $challan = DeliveryChallan::create([
            'team_id' => $order->team_id,
            'challan_number' => $prefix . $nextNum,
            'sales_order_id' => $order->id,
            'warehouse_id' => $order->warehouse_id,
            'customer_id' => $order->customer_id,
            'dispatch_date' => now()->toDateString(),
            'transport_carrier' => 'In-house Fleet',
            'vehicle_no' => $delivery->vehicle_no,
            'driver_name' => $delivery->delivery_employee_name,
            'driver_phone' => $delivery->delivery_employee_phone,
            'delivery_address' => $delivery->delivery_address,
            'status' => 'dispatched',
            'notes' => 'Remote sale delivery',
            'created_by' => auth()->id(),
        ]);

        foreach ($order->items as $item) {
            DeliveryChallanItem::create([
                'team_id' => $order->team_id,
                'delivery_challan_id' => $challan->id,
                'sales_order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => (float) $item->quantity,
            ]);
        }

        return $challan;
    }

    protected function deliveryOrFail(SalesOrder $order): RemoteSaleDelivery
    {
        $delivery = $order->remoteDelivery()->first();
        if (! $delivery) {
            throw new InvalidStockOperationException('This order has no remote delivery record.');
        }

        return $delivery;
    }

    protected function assertStatus(RemoteSaleDelivery $delivery, array $allowed, string $action): void
    {
        if (! in_array($delivery->fulfillment_status, $allowed, true)) {
            throw new InvalidStockOperationException(
                "{$action} is not allowed while fulfilment status is '{$delivery->fulfillment_status}'."
            );
        }
    }
}
