<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_returns', function (Blueprint $table) {
            $table->foreignId('refund_financial_transaction_id')->nullable()->after('refund_amount')
                ->constrained('financial_transactions')->nullOnDelete();
            $table->foreignId('refund_financial_account_id')->nullable()->after('refund_financial_transaction_id')
                ->constrained('financial_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_financial_transaction_id');
            $table->dropConstrainedForeignId('refund_financial_account_id');
        });
    }
};
