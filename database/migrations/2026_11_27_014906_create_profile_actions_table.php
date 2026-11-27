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
        Schema::create('profile_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('command_profile_id')->constrained('command_profiles')->cascadeOnDelete();
            $table->string('action_key');
            $table->json('commands');
            $table->json('parser')->nullable();
            $table->boolean('is_write')->default(false);
            $table->unsignedInteger('cache_ttl')->default(60);
            $table->timestamps();

            $table->unique(['command_profile_id', 'action_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profile_actions');
    }
};
