<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_reference', 100);
            $table->string('status', 30)->default('draft');
            $table->unsignedBigInteger('total_paise')->default(0);
            $table->string('payload_hash', 64);
            $table->timestamp('email_queued_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_reference']);
            $table->index(['user_id', 'status', 'created_at'], 'invoices_user_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
