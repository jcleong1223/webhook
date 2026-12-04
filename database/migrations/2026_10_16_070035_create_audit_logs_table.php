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
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('internal_api_client_id');
            $table->string('actor');
            $table->string('targetable_type');
            $table->string('targetable_id', 36);
            $table->string('action')->nullable();
            $table->longText('metadata')->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->index(['targetable_type', 'targetable_id']);
            $table->index('action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
