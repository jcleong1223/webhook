<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * audit_logs.internal_api_client_id is written by AuditLog::record() from the
     * audited target's own column. Targets that have no client (global endpoints,
     * and the api clients themselves) therefore produced NULL and the insert blew
     * up on the NOT NULL constraint, so the column has to be nullable.
     *
     * The two indexes cover the audit list's tenant filter and default sort, which
     * were full scans on a table that only grows.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('internal_api_client_id')->nullable()->change();
            $table->index('internal_api_client_id', 'audit_logs_internal_api_client_id_index');
            $table->index('created_at', 'audit_logs_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_internal_api_client_id_index');
            $table->dropIndex('audit_logs_created_at_index');
            $table->unsignedBigInteger('internal_api_client_id')->change();
        });
    }
};
