<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RemoteSaleTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected $team;
    protected Warehouse $outletA; // far
    protected Warehouse $outletB; // near customer
    protected Product $product;
    protected Customer $customer;
    protected Employee $rider;
    protected FinancialAccount $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->withPersonalTeam()->create([
            'name' => 'Central Admin Owner',
        ]);
        $this->team = $this->owner->currentTeam;
        RolesAndPermissionsSeeder::seedRolesForTeam($this->team->id);

        $this->outletA = Warehouse::create([
            'team_id' => $this->team->id, 'name' => 'Far Outlet', 'code' => 'OUT-A',
            'type' => 'outlet', 'address' => 'Far area', 'is_active' => true,
            'latitude' => 23.9200, 'longitude' => 90.4000, 'delivery_radius_km' => 5,
            'accepts_remote_sales' => true,
        ]);
        $this->outletB = Warehouse::create([
            'team_id' => $this->team->id, 'name' => 'Near Outlet', 'code' => 'OUT-B',
            'type' => 'outlet', 'address' => 'Near area', 'is_active' => true,
            'latitude' => 23.8200, 'longitude' => 90.4200, 'delivery_radius_km' => null,
            'accepts_remote_sales' => true,
        ]);

        $this->product = Product::create([
            'team_id' => $this->team->id,
            'name' => 'Test Milk Powder 1kg',
            'sku' => 'MILK-001',
            'unit' => 'pcs',
            'cost_price' => 800,
            'selling_price' => 1000,
            'unit_price' => 1000,
            'reorder_level' => 5,
            'reorder_quantity' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner);
        app(StockService::class)->stockIn($this->outletA->id, $this->product->id, 10, 800, null, null, null, 'Opening');
        app(StockService::class)->stockIn($this->outletB->id, $this->product->id, 10, 800, null, null, null, 'Opening');

        $this->customer = Customer::create([
            'team_id' => $this->team->id,
            'name' => 'Rina Customer',
            'phone' => '01712345678',
            'address' => 'House 1, Road 2',
            'latitude' => 23.8150,
            'longitude' => 90.4200,
            'is_active' => true,
        ]);

        $this->rider = Employee::create([
            'team_id' => $this->team->id,
            'employee_code' => 'EMP-RIDER-1',
            'name' => 'Rider Karim',
            'phone' => '01811111111',
            'designation' => 'Delivery Staff',
            'status' => 'active',
        ]);

        $this->cashAccount = FinancialAccount::create([
            'team_id' => $this->team->id,
            'name' => 'Outlet Cash',
            'type' => 'cash',
            'account_type' => 'cash',
            'opening_balance' => 0,
            'current_balance' => 0,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    protected function attachManager(Warehouse $outlet): User
    {
        $manager = User::factory()->create();
        $this->team->users()->attach($manager->id, ['role' => 'staff', 'warehouse_id' => $outlet->id]);
        $manager->forceFill(['current_team_id' => $this->team->id])->save();

        return $manager;
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'order_source' => 'whatsapp',
            'customer_mode' => 'existing',
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->outletB->id,
            'suggested_warehouse_id' => $this->outletB->id,
            'order_date' => now()->toDateString(),
            'delivery_address' => 'House 1, Road 2, Dhaka',
            'delivery_area' => 'Near area',
            'latitude' => 23.8150,
            'longitude' => 90.4200,
            'delivery_fee' => 60,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 1000, 'warranty_days' => 0],
            ],
        ], $overrides);
    }

    protected function createRemoteSale(array $overrides = []): SalesOrder
    {
        $response = $this->actingAs($this->owner)->post(route('remote-sales.store'), $this->payload($overrides));
        $response->assertRedirect();
        $order = SalesOrder::where('sales_channel', 'remote')->latest('id')->firstOrFail();
        $response->assertRedirect(route('remote-sales.show', $order->id, absolute: false));

        return $order;
    }

    protected function availableAt(Warehouse $outlet): float
    {
        $level = StockLevel::where('warehouse_id', $outlet->id)->where('product_id', $this->product->id)->first();
        return $level ? (float) $level->quantity - (float) $level->reserved_quantity : 0.0;
    }

    protected function reservedAt(Warehouse $outlet): float
    {
        $level = StockLevel::where('warehouse_id', $outlet->id)->where('product_id', $this->product->id)->first();
        return $level ? (float) $level->reserved_quantity : 0.0;
    }

    public function test_owner_can_create_remote_sale_pending_outlet_without_reserving_stock(): void
    {
        $order = $this->createRemoteSale();

        $this->assertEquals('remote', $order->sales_channel);
        $this->assertEquals('draft', $order->status);
        $this->assertEquals('pending_outlet', $order->remoteDelivery->fulfillment_status);
        $this->assertEquals($this->outletB->id, $order->remoteDelivery->assigned_outlet_id);
        $this->assertEquals(2060.0, (float) $order->total_amount);
        $this->assertEquals(0.0, $this->reservedAt($this->outletB));
        $this->assertEquals(10.0, $this->availableAt($this->outletB));
    }

    public function test_non_owner_cannot_create_remote_sale(): void
    {
        $manager = $this->attachManager($this->outletB);

        $this->actingAs($manager)->get(route('remote-sales.create'))->assertForbidden();
        $this->actingAs($manager)->post(route('remote-sales.store'), $this->payload())->assertForbidden();
        $this->assertEquals(0, SalesOrder::where('sales_channel', 'remote')->count());
        $this->actingAs($manager)->get(route('remote-sales.index'))->assertForbidden();
    }

    public function test_only_assigned_outlet_manager_can_accept(): void
    {
        $order = $this->createRemoteSale();
        $managerA = $this->attachManager($this->outletA);
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerA)->post(route('remote-sales.accept', $order->id))->assertForbidden();
        $this->assertEquals(0.0, $this->reservedAt($this->outletB));

        $this->actingAs($managerB)->post(route('remote-sales.accept', $order->id))->assertRedirect();
        $this->assertEquals('accepted', $order->remoteDelivery->fresh()->fulfillment_status);
        $this->assertEquals('confirmed', $order->fresh()->status);
        $this->assertEquals(2.0, $this->reservedAt($this->outletB));
    }

    public function test_manager_rejects_then_owner_reassigns_to_another_outlet(): void
    {
        $order = $this->createRemoteSale();
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->post(route('remote-sales.reject', $order->id), [])
            ->assertSessionHasErrors(['reject_reason']);

        $this->actingAs($managerB)->post(route('remote-sales.reject', $order->id), [
            'reject_reason' => 'Road closed today',
        ])->assertRedirect();

        $this->assertEquals('rejected', $order->remoteDelivery->fresh()->fulfillment_status);

        $this->actingAs($this->owner)->post(route('remote-sales.reassign', $order->id), [
            'warehouse_id' => $this->outletA->id,
            'reason' => 'Customer agreed to wait',
        ])->assertRedirect();

        $order->refresh();
        $this->assertEquals($this->outletA->id, $order->warehouse_id);
        $this->assertEquals('pending_outlet', $order->remoteDelivery->fulfillment_status);
        $this->assertNull($order->remoteDelivery->reject_reason);
    }

    public function test_full_flow_cash_verified_completes_and_deposits(): void
    {
        $order = $this->createRemoteSale();
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->post(route('remote-sales.accept', $order->id))->assertRedirect();

        $this->actingAs($managerB)->post(route('remote-sales.assign-rider', $order->id), [
            'employee_id' => $this->rider->id,
            'vehicle_no' => 'DHAKA-1234',
            'vehicle_type' => 'Motorcycle',
        ])->assertRedirect();

        $delivery = $order->remoteDelivery->fresh();
        $this->assertEquals('Rider Karim', $delivery->delivery_employee_name);
        $this->assertEquals('EMP-RIDER-1', $delivery->delivery_employee_code);
        $this->assertEquals('01811111111', $delivery->delivery_employee_phone);

        $this->actingAs($managerB)->post(route('remote-sales.handover', $order->id))->assertRedirect();

        $delivery = $order->remoteDelivery->fresh();
        $this->assertEquals('out_for_delivery', $delivery->fulfillment_status);
        $this->assertEquals(2060.0, (float) $delivery->expected_cod_amount);
        $this->assertNotNull($delivery->delivery_challan_id);
        $this->assertEquals(8.0, (float) StockLevel::where('warehouse_id', $this->outletB->id)->first()->quantity);
        $this->assertEquals(0.0, $this->reservedAt($this->outletB));

        $this->actingAs($managerB)->post(route('remote-sales.delivered', $order->id), [
            'collected_amount' => 2060,
        ])->assertRedirect();

        $balanceBefore = (float) $this->cashAccount->fresh()->current_balance;

        $this->actingAs($managerB)->post(route('remote-sales.verify-cash', $order->id), [
            'verified_amount' => 2060,
            'financial_account_id' => $this->cashAccount->id,
        ])->assertRedirect();

        $order->refresh();
        $delivery = $order->remoteDelivery->fresh();
        $this->assertEquals('completed', $order->status);
        $this->assertEquals('paid', $order->payment_status);
        $this->assertEquals('cash_verified', $delivery->fulfillment_status);
        $this->assertEquals(0.0, (float) $delivery->discrepancy_amount);
        $this->assertEquals($balanceBefore + 2060.0, (float) $this->cashAccount->fresh()->current_balance);
        $this->assertNotNull($delivery->financial_transaction_id);
    }

    public function test_verify_short_cash_records_negative_discrepancy(): void
    {
        $order = $this->createRemoteSale();
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->post(route('remote-sales.accept', $order->id));
        $this->actingAs($managerB)->post(route('remote-sales.assign-rider', $order->id), ['employee_id' => $this->rider->id]);
        $this->actingAs($managerB)->post(route('remote-sales.handover', $order->id));
        $this->actingAs($managerB)->post(route('remote-sales.delivered', $order->id), ['collected_amount' => 2000]);

        $this->actingAs($managerB)->post(route('remote-sales.verify-cash', $order->id), [
            'verified_amount' => 2000,
            'financial_account_id' => $this->cashAccount->id,
            'discrepancy_note' => 'Customer paid 2000 only',
        ])->assertRedirect();

        $delivery = $order->remoteDelivery->fresh();
        $this->assertEquals(-60.0, (float) $delivery->discrepancy_amount);
        $this->assertEquals(2000.0, (float) $order->fresh()->paid_amount);
        $this->assertEquals(60.0, (float) $order->fresh()->due_amount);
    }

    public function test_advance_payment_reduces_expected_cod(): void
    {
        $order = $this->createRemoteSale([
            'paid_amount' => 500,
            'advance_financial_account_id' => $this->cashAccount->id,
        ]);
        $managerB = $this->attachManager($this->outletB);

        $this->assertEquals('partially_paid', $order->payment_status);
        $this->assertEquals(500.0, (float) $this->cashAccount->fresh()->current_balance);
        $this->assertNotNull($order->remoteDelivery->advance_financial_transaction_id);

        $this->actingAs($managerB)->post(route('remote-sales.accept', $order->id));
        $this->actingAs($managerB)->post(route('remote-sales.assign-rider', $order->id), ['employee_id' => $this->rider->id]);
        $this->actingAs($managerB)->post(route('remote-sales.handover', $order->id));

        $this->assertEquals(1560.0, (float) $order->remoteDelivery->fresh()->expected_cod_amount);
    }

    public function test_cancel_after_accept_releases_reservation(): void
    {
        $order = $this->createRemoteSale();
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->post(route('remote-sales.accept', $order->id));
        $this->assertEquals(2.0, $this->reservedAt($this->outletB));

        $this->actingAs($managerB)->post(route('remote-sales.cancel', $order->id))->assertRedirect();

        $this->assertEquals('cancelled', $order->fresh()->status);
        $this->assertEquals('cancelled', $order->remoteDelivery->fresh()->fulfillment_status);
        $this->assertEquals(0.0, $this->reservedAt($this->outletB));
    }

    public function test_suggestion_ranks_nearest_stocked_outlet_first(): void
    {
        $response = $this->actingAs($this->owner)->getJson(route('remote-sales.suggest', [
            'latitude' => 23.8150,
            'longitude' => 90.4200,
        ]));

        $response->assertOk();
        $suggestions = $response->json('suggestions');
        $this->assertEquals($this->outletB->id, $suggestions[0]['warehouse_id']);
        $this->assertLessThan($suggestions[1]['distance_km'], $suggestions[0]['distance_km']);
    }

    public function test_suggestion_prefers_stocked_outlet_over_nearest_dry_one(): void
    {
        // Drain Near Outlet below the requested quantity
        $this->actingAs($this->owner);
        app(StockService::class)->adjust($this->outletB->id, $this->product->id, 1, 'Cycle count');

        $response = $this->actingAs($this->owner)->getJson(route('remote-sales.suggest', [
            'latitude' => 23.8150,
            'longitude' => 90.4200,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ]));

        $response->assertOk();
        $suggestions = $response->json('suggestions');
        $this->assertTrue($suggestions[0]['stock_ok']);
        $this->assertEquals($this->outletA->id, $suggestions[0]['warehouse_id']);
    }

    public function test_outlet_inbox_only_shows_managers_outlet(): void
    {
        $this->createRemoteSale();
        $this->createRemoteSale(['warehouse_id' => $this->outletA->id, 'suggested_warehouse_id' => $this->outletA->id]);

        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->get(route('outlet-orders.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('OutletOrders/Index')
                ->has('orders.data', 1)
                ->where('orders.data.0.warehouse_id', $this->outletB->id)
            );
    }

    public function test_index_warns_about_outlets_without_manager(): void
    {
        $this->actingAs($this->owner)->get(route('remote-sales.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('RemoteSales/Index')
                ->has('unassignedOutlets', 2)
            );

        $this->attachManager($this->outletA);

        $this->actingAs($this->owner)->get(route('remote-sales.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('unassignedOutlets', 1)
                ->where('unassignedOutlets.0.id', $this->outletB->id)
            );
    }

    protected function driveToOutForDelivery(): array
    {
        $order = $this->createRemoteSale();
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->post(route('remote-sales.accept', $order->id));
        $this->actingAs($managerB)->post(route('remote-sales.assign-rider', $order->id), ['employee_id' => $this->rider->id]);
        $this->actingAs($managerB)->post(route('remote-sales.handover', $order->id));

        return [$order, $managerB];
    }

    public function test_failed_delivery_restock_returns_stock_and_cancels_sale(): void
    {
        [$order, $managerB] = $this->driveToOutForDelivery();
        $managerA = $this->attachManager($this->outletA);

        $this->assertEquals(8.0, (float) StockLevel::where('warehouse_id', $this->outletB->id)->first()->quantity);

        // Other outlet's manager cannot fail/restock this sale
        $this->actingAs($managerA)->post(route('remote-sales.fail', $order->id), [
            'failed_reason' => 'Customer refused',
        ])->assertForbidden();

        $this->actingAs($managerB)->post(route('remote-sales.fail', $order->id), [
            'failed_reason' => 'Customer refused at door',
        ])->assertRedirect();

        $this->assertEquals('failed_delivery', $order->remoteDelivery->fresh()->fulfillment_status);

        $this->actingAs($managerB)->post(route('remote-sales.restock', $order->id))->assertRedirect();

        $order->refresh();
        $delivery = $order->remoteDelivery->fresh();
        $this->assertEquals('cancelled', $order->status);
        $this->assertNotNull($delivery->restocked_at);
        $this->assertEquals(10.0, (float) StockLevel::where('warehouse_id', $this->outletB->id)->first()->quantity);
        $this->assertEquals(0.0, (float) $delivery->expected_cod_amount);

        // Second restock attempt is rejected
        $this->actingAs($managerB)->post(route('remote-sales.restock', $order->id))
            ->assertSessionHasErrors(['general']);
    }

    public function test_cod_register_aggregates_rider_and_outlet_totals(): void
    {
        [$order, $managerB] = $this->driveToOutForDelivery();

        // One delivered-but-unverified sale (cash held by rider)
        $this->actingAs($managerB)->post(route('remote-sales.delivered', $order->id), [
            'collected_amount' => 2060,
        ]);

        // One fully verified sale
        [$order2, $managerB2] = $this->driveToOutForDelivery();
        $this->actingAs($managerB2)->post(route('remote-sales.delivered', $order2->id), [
            'collected_amount' => 2060,
        ]);
        $this->actingAs($managerB2)->post(route('remote-sales.verify-cash', $order2->id), [
            'verified_amount' => 2000,
            'financial_account_id' => $this->cashAccount->id,
            'discrepancy_note' => 'Short by 60',
        ]);

        $this->actingAs($this->owner)->get(route('cod-register.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('RemoteSales/CodRegister')
                ->where('metrics.held_by_riders', 2060)
                ->where('metrics.verified_total', 2000)
                ->where('metrics.discrepancy_total', -60)
                ->has('perRider', 1)
                ->where('perRider.0.name', 'Rider Karim')
                ->where('perRider.0.verified', 2000)
                ->where('perRider.0.discrepancy', -60)
                ->where('perRider.0.holding', 2060)
                ->has('perOutlet', 1)
                ->where('perOutlet.0.completed', 1)
                ->where('perOutlet.0.delivered_awaiting_cash', 1)
            );

        // Managers cannot view the register
        $this->actingAs($managerB)->get(route('cod-register.index'))->assertForbidden();
    }

    public function test_cod_handover_slip_pdf_generates_after_verification(): void
    {
        [$order, $managerB] = $this->driveToOutForDelivery();

        $this->actingAs($managerB)->post(route('remote-sales.delivered', $order->id), ['collected_amount' => 2060]);
        $this->actingAs($managerB)->post(route('remote-sales.verify-cash', $order->id), [
            'verified_amount' => 2060,
            'financial_account_id' => $this->cashAccount->id,
        ]);

        $this->actingAs($managerB)->get(route('sales.cod-handover-slip', $order->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_index_flags_orders_waiting_over_24h_for_acceptance(): void
    {
        $order = $this->createRemoteSale();

        // Fresh sale is not overdue
        $this->actingAs($this->owner)->get(route('remote-sales.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('metrics.overdue_pending', 0)
            );

        // Backdate the delivery record by 30 hours
        $order->remoteDelivery->forceFill(['created_at' => now()->subHours(30)])->save();

        $this->actingAs($this->owner)->get(route('remote-sales.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('metrics.overdue_pending', 1)
            );
    }

    protected function driveToCashVerified(): array
    {
        [$order, $managerB] = $this->driveToOutForDelivery();

        $this->actingAs($managerB)->post(route('remote-sales.delivered', $order->id), ['collected_amount' => 2060]);
        $this->actingAs($managerB)->post(route('remote-sales.verify-cash', $order->id), [
            'verified_amount' => 2060,
            'financial_account_id' => $this->cashAccount->id,
        ]);

        return [$order->fresh(), $managerB];
    }

    public function test_cash_refund_return_withdraws_from_outlet_and_reduces_paid(): void
    {
        [$order, $managerB] = $this->driveToCashVerified();
        $this->assertEquals(2060.0, (float) $this->cashAccount->fresh()->current_balance);
        $this->assertEquals(8.0, (float) StockLevel::where('warehouse_id', $this->outletB->id)->first()->quantity);

        $this->actingAs($managerB);
        $return = app(\App\Services\ReturnService::class)->createReturn([
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->outletB->id,
            'refund_type' => 'cash_refund',
            'refund_amount' => 1000,
            'reason' => 'Customer changed mind',
        ], [[
            'sales_order_item_id' => $order->items->first()->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 1000,
            'condition' => 'sellable',
            'action_taken' => 'restock',
        ]]);

        app(\App\Services\ReturnService::class)->approveReturn($return, $managerB->id);

        $this->actingAs($managerB)->post(route('returns.complete', $return->id), [
            'financial_account_id' => $this->cashAccount->id,
        ])->assertRedirect();

        $return->refresh();
        $this->assertEquals('completed', $return->status);
        $this->assertNotNull($return->refund_financial_transaction_id);
        $this->assertEquals($this->cashAccount->id, $return->refund_financial_account_id);
        $this->assertEquals(1060.0, (float) $this->cashAccount->fresh()->current_balance);
        $this->assertEquals(1060.0, (float) $order->fresh()->paid_amount);
        $this->assertEquals('partially_paid', $order->fresh()->payment_status);
        $this->assertEquals(9.0, (float) StockLevel::where('warehouse_id', $this->outletB->id)->first()->quantity);
    }

    public function test_credit_note_return_does_not_withdraw_cash(): void
    {
        [$order, $managerB] = $this->driveToCashVerified();

        $this->actingAs($managerB);
        $return = app(\App\Services\ReturnService::class)->createReturn([
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->outletB->id,
            'refund_type' => 'credit_note',
            'refund_amount' => 500,
            'reason' => 'Exchange later',
        ], [[
            'sales_order_item_id' => $order->items->first()->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 1000,
            'condition' => 'sellable',
            'action_taken' => 'restock',
        ]]);

        app(\App\Services\ReturnService::class)->approveReturn($return, $managerB->id);
        $this->actingAs($managerB)->post(route('returns.complete', $return->id), [])->assertRedirect();

        $this->assertEquals(2060.0, (float) $this->cashAccount->fresh()->current_balance);
        $this->assertNull($return->fresh()->refund_financial_transaction_id);
        $this->assertEquals(2060.0, (float) $order->fresh()->paid_amount);
    }

    public function test_cod_register_includes_cash_refunds(): void
    {
        [$order, $managerB] = $this->driveToCashVerified();

        $this->actingAs($managerB);
        $return = app(\App\Services\ReturnService::class)->createReturn([
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->outletB->id,
            'refund_type' => 'cash_refund',
            'refund_amount' => 1000,
            'reason' => 'Damaged item',
        ], [[
            'sales_order_item_id' => $order->items->first()->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 1000,
            'condition' => 'sellable',
            'action_taken' => 'restock',
        ]]);
        app(\App\Services\ReturnService::class)->approveReturn($return, $managerB->id);
        $this->actingAs($managerB)->post(route('returns.complete', $return->id), [
            'financial_account_id' => $this->cashAccount->id,
        ]);

        $this->actingAs($this->owner)->get(route('cod-register.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('metrics.refunds_total', 1000)
                ->where('perOutlet.0.refunds', 1000)
            );
    }
}
