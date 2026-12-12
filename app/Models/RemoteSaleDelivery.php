<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemoteSaleDelivery extends Model
{
    use HasFactory, BelongsToTenant;

    public const STATUS_PENDING_OUTLET = 'pending_outlet';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_RIDER_ASSIGNED = 'rider_assigned';
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED_DELIVERY = 'failed_delivery';
    public const STATUS_CASH_VERIFIED = 'cash_verified';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'team_id',
        'sales_order_id',
        'fulfillment_status',
        'suggested_warehouse_id',
        'suggestion_reason',
        'assigned_outlet_id',
        'outlet_override_reason',
        'accepted_by',
        'accepted_at',
        'rejected_by',
        'rejected_at',
        'reject_reason',
        'delivery_address',
        'delivery_area',
        'latitude',
        'longitude',
        'delivery_employee_id',
        'delivery_employee_name',
        'delivery_employee_code',
        'delivery_employee_designation',
        'delivery_employee_phone',
        'vehicle_no',
        'vehicle_type',
        'assigned_rider_by',
        'assigned_rider_at',
        'handed_over_by',
        'handed_over_at',
        'delivered_at',
        'delivery_note',
        'failed_reason',
        'restocked_at',
        'delivery_challan_id',
        'expected_cod_amount',
        'collected_amount',
        'handed_cash_at',
        'cash_handed_by',
        'verified_amount',
        'verified_by',
        'verified_at',
        'discrepancy_amount',
        'discrepancy_note',
        'advance_financial_transaction_id',
        'financial_transaction_id',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'expected_cod_amount' => 'decimal:2',
        'collected_amount' => 'decimal:2',
        'verified_amount' => 'decimal:2',
        'discrepancy_amount' => 'decimal:2',
        'accepted_at' => 'datetime',
        'rejected_at' => 'datetime',
        'assigned_rider_at' => 'datetime',
        'handed_over_at' => 'datetime',
        'delivered_at' => 'datetime',
        'handed_cash_at' => 'datetime',
        'verified_at' => 'datetime',
        'restocked_at' => 'datetime',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function suggestedOutlet(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'suggested_warehouse_id');
    }

    public function assignedOutlet(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'assigned_outlet_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'delivery_employee_id');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function challan(): BelongsTo
    {
        return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id');
    }
}
