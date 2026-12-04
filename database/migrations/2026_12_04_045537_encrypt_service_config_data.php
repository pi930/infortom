<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */

public function up(): void
{
    Schema::table('service_configs', function (Blueprint $table) {
        $table->text('data')->change();
    });

    DB::table('service_configs')
        ->orderBy('id')
        ->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $data = json_decode($row->data, true, 512, JSON_THROW_ON_ERROR);

                DB::table('service_configs')
                    ->where('id', $row->id)
                    ->update([
                        'data' => Crypt::encryptString(
                            json_encode($data, JSON_THROW_ON_ERROR)
                        ),
                    ]);
            }
        });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_configs', function (Blueprint $table) {
            //
        });
    }
};
