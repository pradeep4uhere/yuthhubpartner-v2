<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the Field Agent password reset OTP table.
     */
    public function up(): void
    {
        Schema::create('field_agent_password_resets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('field_agent_id')
                ->unique()
                ->constrained('field_agents')
                ->cascadeOnDelete();

            $table->string('mobile', 10);

            // Store only the hashed OTP, never the plain OTP.
            $table->string('otp_hash');

            $table->timestamp('expires_at')->nullable();

            $table->timestamp('last_sent_at')->nullable();

            $table->unsignedTinyInteger('attempts')->default(0);

            $table->timestamp('verified_at')->nullable();

            // One-time password reset token.
            $table->string('reset_token_hash')->nullable();

            $table->timestamp('reset_token_expires_at')->nullable();

            $table->timestamps();

            $table->index('mobile');
        });
    }

    /**
     * Drop the Field Agent password reset OTP table.
     */
    public function down(): void
    {
        Schema::dropIfExists('field_agent_password_resets');
    }
};
