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
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'aes_key')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('aes_key', 32)
                    ->default('Qwertyui87651234')
                    ->after('kode_pesanan')
                    ->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'aes_key')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('aes_key');
            });
        }
    }
};
