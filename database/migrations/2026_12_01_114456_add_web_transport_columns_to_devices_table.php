<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table): void {
            $table->string('transport', 20)->default('telnet')->after('port');
            $table->unsignedInteger('web_port')->nullable()->after('transport');
            $table->string('web_username', 120)->nullable()->after('enable_password');
            $table->text('web_password')->nullable()->after('web_username');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table): void {
            $table->dropColumn(['transport', 'web_port', 'web_username', 'web_password']);
        });
    }
};
