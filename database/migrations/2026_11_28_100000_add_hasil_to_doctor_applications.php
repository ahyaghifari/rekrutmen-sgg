<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil lamaran dokter yang selesai, diisi HRIS saat "Selesaikan lamaran" supaya portal pelamar bisa menampilkannya
 * (portal tidak membaca database dokter): tanggal mulai tugas dan waktu diselesaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Aman dijalankan ulang: kolom yang sudah ada (mis. dipasang manual di server) dilewati.
        Schema::table('doctor_applications', function (Blueprint $table) {
            Schema::hasColumn('doctor_applications', 'tmt') || $table->date('tmt')->nullable();
            Schema::hasColumn('doctor_applications', 'selesai_at') || $table->timestamp('selesai_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('doctor_applications', function (Blueprint $table) {
            $table->dropColumn(['tmt', 'selesai_at']);
        });
    }
};
