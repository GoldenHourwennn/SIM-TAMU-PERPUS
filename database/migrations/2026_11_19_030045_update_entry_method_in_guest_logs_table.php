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
        Schema::table('guest_logs', function (Blueprint $table) {
            $table->string('entry_method', 30)->default('qr_scan')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guest_logs', function (Blueprint $table) {
            $table->enum('entry_method', ['qr_scan', 'manual_admin'])->default('qr_scan')->change();
        });
    }
};
