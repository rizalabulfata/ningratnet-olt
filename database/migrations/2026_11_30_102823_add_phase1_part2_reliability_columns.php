<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_actions', function (Blueprint $table) {
            $table->string('success_pattern')->nullable()->after('status');
            $table->string('failure_pattern')->nullable()->after('success_pattern');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->unsignedSmallInteger('inventory_sync_minutes')->nullable()->after('allow_unverified');
            $table->string('inventory_status', 32)->nullable()->after('inventory_sync_minutes');
            $table->unsignedInteger('last_sync_duration_ms')->nullable()->after('inventory_status');
            $table->text('last_sync_error')->nullable()->after('last_sync_duration_ms');
        });

        Schema::table('onu_inventory', function (Blueprint $table) {
            $table->timestamp('missing_since')->nullable()->after('synced_at')->index();
        });

        Schema::table('command_logs', function (Blueprint $table) {
            $table->string('error_class', 100)->nullable()->after('error');
            $table->boolean('session_reused')->default(false)->after('error_class');
            $table->unsignedInteger('connect_ms')->nullable()->after('session_reused');
            $table->unsignedInteger('login_ms')->nullable()->after('connect_ms');
            $table->unsignedInteger('exec_ms')->nullable()->after('login_ms');
            $table->unsignedInteger('parse_ms')->nullable()->after('exec_ms');
        });
    }

    public function down(): void
    {
        Schema::table('command_logs', function (Blueprint $table) {
            $table->dropColumn([
                'error_class',
                'session_reused',
                'connect_ms',
                'login_ms',
                'exec_ms',
                'parse_ms',
            ]);
        });

        Schema::table('onu_inventory', function (Blueprint $table) {
            $table->dropIndex(['missing_since']);
            $table->dropColumn('missing_since');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn([
                'inventory_sync_minutes',
                'inventory_status',
                'last_sync_duration_ms',
                'last_sync_error',
            ]);
        });

        Schema::table('profile_actions', function (Blueprint $table) {
            $table->dropColumn([
                'success_pattern',
                'failure_pattern',
            ]);
        });
    }
};
