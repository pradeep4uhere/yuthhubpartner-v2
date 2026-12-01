<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the audit table for Admin Field Agent impersonation sessions.
     */
    public function up(): void
    {
        Schema::create('field_agent_impersonation_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('field_agent_id');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['admin_id', 'started_at']);
            $table->index(['field_agent_id', 'started_at']);
        });
    }

    /**
     * Drop the Admin Field Agent impersonation audit table.
     */
    public function down(): void
    {
        Schema::dropIfExists('field_agent_impersonation_logs');
    }
};
