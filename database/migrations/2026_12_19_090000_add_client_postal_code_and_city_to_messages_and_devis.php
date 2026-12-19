<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('client_postal_code', 10)->nullable();
            $table->string('client_city', 100)->nullable();
        });

        Schema::table('devis', function (Blueprint $table) {
            $table->string('client_postal_code', 10)->nullable();
            $table->string('client_city', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('devis', function (Blueprint $table) {
            $table->dropColumn(['client_postal_code', 'client_city']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['client_postal_code', 'client_city']);
        });
    }
};
