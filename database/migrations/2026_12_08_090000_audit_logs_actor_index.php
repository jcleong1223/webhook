<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The audit list filters on actor (the dropdown) and sorts on it, but the
     * column had no index, so every filtered request scanned the whole table.
     *
     * actor stays a string because it must also hold the literal "system" for
     * console and cron actions; the index only helps the equality filter, which
     * is the common case.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('actor', 'audit_logs_actor_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_actor_index');
        });
    }
};
