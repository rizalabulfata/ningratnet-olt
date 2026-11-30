<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_actions', function (Blueprint $table) {
            $table->string('status')->default('verified')->after('cache_ttl')->index();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->boolean('allow_unverified')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('profile_actions', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('allow_unverified');
        });
    }
};
