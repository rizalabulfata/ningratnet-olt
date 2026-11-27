<?php

use App\Models\OnuInventory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onu_inventory', function (Blueprint $table) {
            $table->string('name_normalized')->nullable()->after('name')->index();
            $table->index(['device_id', 'pon_port'], 'onu_inventory_device_pon_idx');
        });

        DB::table('onu_inventory')
            ->whereNotNull('name')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('onu_inventory')
                        ->where('id', $row->id)
                        ->update([
                            'name_normalized' => OnuInventory::normalizeName((string) $row->name),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('onu_inventory', function (Blueprint $table) {
            $table->dropIndex('onu_inventory_device_pon_idx');
            $table->dropIndex(['name_normalized']);
            $table->dropColumn('name_normalized');
        });
    }
};
