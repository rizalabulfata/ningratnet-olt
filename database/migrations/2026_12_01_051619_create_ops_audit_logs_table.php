<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('token_label', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->json('query_params')->nullable();
            $table->unsignedSmallInteger('status_code');
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_audit_logs');
    }
};
