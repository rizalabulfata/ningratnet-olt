<?php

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
        Schema::create('command_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extends_id')->nullable()->constrained('command_profiles')->nullOnDelete();
            $table->string('name')->unique();
            $table->string('vendor')->nullable()->index();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->json('login')->nullable();
            $table->json('timeouts')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('command_profiles');
    }
};
