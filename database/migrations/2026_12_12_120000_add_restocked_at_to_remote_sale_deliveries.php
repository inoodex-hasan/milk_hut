<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remote_sale_deliveries', function (Blueprint $table) {
            $table->timestamp('restocked_at')->nullable()->after('failed_reason');
        });
    }

    public function down(): void
    {
        Schema::table('remote_sale_deliveries', function (Blueprint $table) {
            $table->dropColumn('restocked_at');
        });
    }
};
