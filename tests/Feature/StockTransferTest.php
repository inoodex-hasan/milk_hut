<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\StockTransferRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected $team;
    protected Warehouse $outletA;
    protected Warehouse $outletB;
    protected Warehouse $outletC;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->withPersonalTeam()->create(['name' => 'Central Admin Owner']);
        $this->team = $this->owner->currentTeam;
        RolesAndPermissionsSeeder::seedRolesForTeam($this->team->id);

        $this->outletA = Warehouse::create([
            'team_id' => $this->team->id, 'name' => 'Outlet A', 'code' => 'OUT-A',
            'type' => 'outlet', 'is_active' => true, 'accepts_remote_sales' => true,
        ]);
        $this->outletB = Warehouse::create([
            'team_id' => $this->team->id, 'name' => 'Outlet B', 'code' => 'OUT-B',
            'type' => 'outlet', 'is_active' => true, 'accepts_remote_sales' => true,
        ]);
        $this->outletC = Warehouse::create([
            'team_id' => $this->team->id, 'name' => 'Outlet C', 'code' => 'OUT-C',
            'type' => 'outlet', 'is_active' => true, 'accepts_remote_sales' => true,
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
        app(StockService::class)->stockIn($this->outletA->id, $this->product->id, 20, 800, null, null, null, 'Opening');
        app(StockService::class)->stockIn($this->outletB->id, $this->product->id, 1, 800, null, null, null, 'Opening');
    }

    protected function attachManager(Warehouse $outlet): User
    {
        $manager = User::factory()->create();
        $this->team->users()->attach($manager->id, ['role' => 'staff', 'warehouse_id' => $outlet->id]);
        $manager->forceFill(['current_team_id' => $this->team->id])->save();

        return $manager;
    }

    protected function quantityAt(Warehouse $outlet): float
    {
        $level = StockLevel::where('warehouse_id', $outlet->id)->where('product_id', $this->product->id)->first();
        return $level ? (float) $level->quantity : 0.0;
    }

    protected function createTransferAsDestinationManager(User $managerB, array $overrides = []): StockTransferRequest
    {
        $payload = array_merge([
            'from_warehouse_id' => $this->outletA->id,
            'to_warehouse_id' => $this->outletB->id,
            'reason_code' => 'replenish',
            'items' => [['product_id' => $this->product->id, 'quantity' => 5]],
        ], $overrides);

        $this->actingAs($managerB)->post(route('stock-transfers.store'), $payload)->assertRedirect();

        return StockTransferRequest::latest('id')->firstOrFail();
    }

    public function test_destination_manager_creates_request_without_moving_stock(): void
    {
        $managerB = $this->attachManager($this->outletB);
        $transfer = $this->createTransferAsDestinationManager($managerB);

        $this->assertEquals('pending_approval', $transfer->status);
        $this->assertStringStartsWith('ST-', $transfer->transfer_number);
        $this->assertEquals(5.0, (float) $transfer->items->first()->requested_qty);
        $this->assertEquals(20.0, $this->quantityAt($this->outletA));
        $this->assertEquals(1.0, $this->quantityAt($this->outletB));
    }

    public function test_manager_cannot_request_into_another_outlet(): void
    {
        $managerB = $this->attachManager($this->outletB);

        $this->actingAs($managerB)->post(route('stock-transfers.store'), [
            'from_warehouse_id' => $this->outletA->id,
            'to_warehouse_id' => $this->outletC->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertForbidden();

        $this->assertEquals(0, StockTransferRequest::count());
    }

    public function test_source_manager_approves_and_dispatches_stock(): void
    {
        $managerA = $this->attachManager($this->outletA);
        $managerB = $this->attachManager($this->outletB);
        $transfer = $this->createTransferAsDestinationManager($managerB);

        // Destination manager cannot approve own request
        $this->actingAs($managerB)->post(route('stock-transfers.approve', $transfer->id))->assertForbidden();

        $this->actingAs($managerA)->post(route('stock-transfers.approve', $transfer->id))->assertRedirect();
        $this->assertEquals('approved', $transfer->fresh()->status);

        $itemId = $transfer->items->first()->id;
        $this->actingAs($managerA)->post(route('stock-transfers.dispatch', $transfer->id), [
            'items' => [['id' => $itemId, 'dispatched_qty' => 5]],
        ])->assertRedirect();

        $transfer->refresh();
        $this->assertEquals('in_transit', $transfer->status);
        $this->assertEquals(15.0, $this->quantityAt($this->outletA));
        $this->assertEquals(1.0, $this->quantityAt($this->outletB), 'Destination stock must not increase before receipt');
    }

    public function test_destination_receives_partial_then_full(): void
    {
        $managerA = $this->attachManager($this->outletA);
        $managerB = $this->attachManager($this->outletB);
        $transfer = $this->createTransferAsDestinationManager($managerB);
        $itemId = $transfer->items->first()->id;

        $this->actingAs($managerA)->post(route('stock-transfers.approve', $transfer->id));
        $this->actingAs($managerA)->post(route('stock-transfers.dispatch', $transfer->id), [
            'items' => [['id' => $itemId, 'dispatched_qty' => 5]],
        ]);

        $this->actingAs($managerB)->post(route('stock-transfers.receive', $transfer->id), [
            'items' => [['id' => $itemId, 'received_qty' => 2]],
        ])->assertRedirect();

        $this->assertEquals('partially_received', $transfer->fresh()->status);
        $this->assertEquals(3.0, $this->quantityAt($this->outletB));

        $this->actingAs($managerB)->post(route('stock-transfers.receive', $transfer->id), [
            'items' => [['id' => $itemId, 'received_qty' => 3]],
        ])->assertRedirect();

        $this->assertEquals('received', $transfer->fresh()->status);
        $this->assertEquals(6.0, $this->quantityAt($this->outletB));
        $this->assertEquals(5.0, (float) $transfer->items->first()->fresh()->received_qty);
    }

    public function test_source_manager_can_reject_with_reason(): void
    {
        $managerA = $this->attachManager($this->outletA);
        $managerB = $this->attachManager($this->outletB);
        $transfer = $this->createTransferAsDestinationManager($managerB);

        $this->actingAs($managerA)->post(route('stock-transfers.reject', $transfer->id), [
            'reject_reason' => 'Stock reserved for local sales',
        ])->assertRedirect();

        $this->assertEquals('rejected', $transfer->fresh()->status);
        $this->assertEquals('Stock reserved for local sales', $transfer->fresh()->reject_reason);
        $this->assertEquals(20.0, $this->quantityAt($this->outletA));
    }

    public function test_requester_can_cancel_before_dispatch(): void
    {
        $managerB = $this->attachManager($this->outletB);
        $transfer = $this->createTransferAsDestinationManager($managerB);

        $this->actingAs($managerB)->post(route('stock-transfers.cancel', $transfer->id))->assertRedirect();

        $this->assertEquals('cancelled', $transfer->fresh()->status);
    }

    public function test_dispatch_beyond_available_stock_fails(): void
    {
        $managerA = $this->attachManager($this->outletA);
        $managerB = $this->attachManager($this->outletB);

        $transfer = $this->createTransferAsDestinationManager($managerB, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 25]],
        ]);
        $itemId = $transfer->items->first()->id;

        $this->actingAs($managerA)->post(route('stock-transfers.approve', $transfer->id));
        $this->actingAs($managerA)->post(route('stock-transfers.dispatch', $transfer->id), [
            'items' => [['id' => $itemId, 'dispatched_qty' => 25]],
        ])->assertSessionHasErrors(['general']);

        $this->assertEquals('approved', $transfer->fresh()->status);
        $this->assertEquals(20.0, $this->quantityAt($this->outletA));
    }

    public function test_linked_sale_must_match_destination_outlet(): void
    {
        $customer = Customer::create([
            'team_id' => $this->team->id, 'name' => 'Sale Customer', 'phone' => '01700000000', 'is_active' => true,
        ]);
        $sale = SalesOrder::create([
            'team_id' => $this->team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $this->outletB->id,
            'order_number' => 'SO-TEST-LINK',
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'order_date' => now()->toDateString(),
            'total_amount' => 1000,
            'sales_channel' => 'remote',
            'order_source' => 'whatsapp',
            'created_by' => $this->owner->id,
        ]);

        $managerB = $this->attachManager($this->outletB);
        $managerC = $this->attachManager($this->outletC);

        // Destination C does not match the sale outlet B
        $this->actingAs($managerC)->post(route('stock-transfers.store'), [
            'from_warehouse_id' => $this->outletA->id,
            'to_warehouse_id' => $this->outletC->id,
            'sales_order_id' => $sale->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertSessionHasErrors(['sales_order_id']);

        // Matching destination B links successfully
        $transfer = $this->createTransferAsDestinationManager($managerB, [
            'sales_order_id' => $sale->id,
            'reason_code' => 'remote_sale',
        ]);
        $this->assertEquals($sale->id, $transfer->sales_order_id);
    }

    public function test_index_scopes_managers_to_their_outlet_transfers(): void
    {
        $managerA = $this->attachManager($this->outletA);
        $managerB = $this->attachManager($this->outletB);
        $managerC = $this->attachManager($this->outletC);

        $this->createTransferAsDestinationManager($managerB); // A -> B
        $this->actingAs($managerC)->post(route('stock-transfers.store'), [
            'from_warehouse_id' => $this->outletA->id,
            'to_warehouse_id' => $this->outletC->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertRedirect();

        $this->actingAs($managerB)->get(route('stock-transfers.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Transfers/Index')
                ->has('transfers.data', 1)
                ->where('transfers.data.0.to_warehouse_id', $this->outletB->id)
            );

        $this->actingAs($this->owner)->get(route('stock-transfers.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('transfers.data', 2)
            );
    }
}
