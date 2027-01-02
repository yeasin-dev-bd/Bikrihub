<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Why the parcel came back (OrderStatusService::RETURN_REASONS), chosen when marking Returned.
            $table->string('return_reason', 40)->nullable()->after('return_condition');
            $table->timestamp('returned_at')->nullable()->index()->after('return_reason');
        });

        // Backfill: when each already-returned order reached Returned (latest such history row).
        DB::table('order_status_histories')
            ->where('to_status', 'returned')
            ->selectRaw('order_id, max(created_at) as returned_at')
            ->groupBy('order_id')
            ->orderBy('order_id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('orders')->where('id', $row->order_id)
                        ->update(['returned_at' => $row->returned_at]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['return_reason', 'returned_at']);
        });
    }
};
