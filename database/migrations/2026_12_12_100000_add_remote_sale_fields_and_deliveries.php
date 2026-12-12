<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->enum('sales_channel', ['pos', 'remote'])->default('pos')->after('payment_status');
            $table->enum('order_source', ['call', 'whatsapp', 'messenger', 'facebook', 'other'])->nullable()->after('sales_channel');
            $table->index(['team_id', 'sales_channel']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('delivery_area')->nullable();
            $table->string('delivery_address')->nullable();
        });

        Schema::table('warehouses', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('delivery_radius_km', 8, 2)->nullable();
            $table->boolean('accepts_remote_sales')->default(true);
        });

        Schema::create('remote_sale_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->unique()->constrained('sales_orders')->cascadeOnDelete();
            $table->string('fulfillment_status', 30)->default('pending_outlet')->index();
            $table->foreignId('suggested_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('suggestion_reason')->nullable();
            $table->foreignId('assigned_outlet_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('outlet_override_reason')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->text('delivery_address')->nullable();
            $table->string('delivery_area')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->foreignId('delivery_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('delivery_employee_name')->nullable();
            $table->string('delivery_employee_code')->nullable();
            $table->string('delivery_employee_designation')->nullable();
            $table->string('delivery_employee_phone')->nullable();
            $table->string('vehicle_no')->nullable();
            $table->string('vehicle_type')->nullable();
            $table->foreignId('assigned_rider_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_rider_at')->nullable();
            $table->foreignId('handed_over_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('delivery_note')->nullable();
            $table->string('failed_reason')->nullable();
            $table->foreignId('delivery_challan_id')->nullable()->constrained('delivery_challans')->nullOnDelete();
            $table->decimal('expected_cod_amount', 12, 2)->default(0);
            $table->decimal('collected_amount', 12, 2)->nullable();
            $table->timestamp('handed_cash_at')->nullable();
            $table->foreignId('cash_handed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('verified_amount', 12, 2)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->decimal('discrepancy_amount', 12, 2)->default(0);
            $table->string('discrepancy_note')->nullable();
            $table->foreignId('advance_financial_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'fulfillment_status']);
            $table->index(['team_id', 'assigned_outlet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_sale_deliveries');

        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'delivery_radius_km', 'accepts_remote_sales']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'delivery_area', 'delivery_address']);
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn(['sales_channel', 'order_source']);
        });
    }
};
