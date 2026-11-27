<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onu_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->string('onu_id');
            $table->string('pon_port')->nullable();
            $table->string('sn')->nullable()->index();
            $table->string('mac')->nullable()->index();
            $table->string('name')->nullable();
            $table->string('status')->nullable()->index();
            $table->decimal('rx_power', 6, 2)->nullable();
            $table->decimal('tx_power', 6, 2)->nullable();
            $table->unsignedInteger('distance')->nullable();
            $table->string('reason')->nullable();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['device_id', 'onu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onu_inventory');
    }
};
