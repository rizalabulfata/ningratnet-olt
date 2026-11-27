<?php

use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->nullable()->constrained('device_groups')->nullOnDelete();
            $table->unsignedBigInteger('command_profile_id')->nullable()->index();
            $table->string('name')->unique();
            $table->string('host');
            $table->unsignedSmallInteger('port')->default(23);
            $table->string('type')->default(DeviceType::Olt->value)->index();
            $table->string('vendor')->nullable()->index();
            $table->string('model')->nullable();
            $table->string('username');
            $table->text('password');
            $table->text('enable_password')->nullable();
            $table->string('driver')->nullable();
            $table->unsignedTinyInteger('max_sessions')->default(1);
            $table->string('status')->default(DeviceStatus::Unknown->value)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->json('tags')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
