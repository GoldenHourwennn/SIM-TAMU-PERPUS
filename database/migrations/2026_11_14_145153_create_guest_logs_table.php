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
        Schema::create('guest_logs', function (Blueprint $table) {
            $table->id();
            $table->string('log_code', 50)->nullable()->unique();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('purpose_id')->nullable()->constrained('visit_purposes')->nullOnDelete();
            $table->string('purpose_text', 200)->nullable();
            $table->string('visitor_name', 120);
            $table->string('member_number', 50)->nullable();
            $table->string('phone_number', 20)->nullable();
            $table->enum('category', ['Pelajar', 'Mahasiswa', 'ASN/Pegawai', 'Umum']);
            $table->string('institution_or_district', 150);
            $table->dateTime('check_in_at');
            $table->dateTime('check_out_at')->nullable();
            $table->enum('entry_method', ['qr_scan', 'manual_admin', 'google_form'])->default('qr_scan');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('guest_logs');
    }
};
