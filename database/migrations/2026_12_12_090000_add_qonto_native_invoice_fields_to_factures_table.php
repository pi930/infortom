<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->string('qonto_invoice_url')->nullable()->after('qonto_invoice_id');
            $table->string('qonto_einvoicing_status')->nullable()->after('qonto_status');
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropColumn(['qonto_invoice_url', 'qonto_einvoicing_status']);
        });
    }
};
