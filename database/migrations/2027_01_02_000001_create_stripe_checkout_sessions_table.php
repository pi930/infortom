<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stripe_checkout_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devis_id')->constrained('devis')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('idempotency_key')->unique();
            $table->string('stripe_session_id')->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->string('status', 20)->default('creating');
            $table->foreignId('facture_id')->nullable()->constrained('factures')->nullOnDelete();
            $table->timestamps();

            $table->index(['devis_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_checkout_sessions');
    }
};
