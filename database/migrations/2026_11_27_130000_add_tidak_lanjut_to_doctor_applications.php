<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lamaran dokter yang tidak dilanjutkan (status `ditolak`): alasan, tahap tempat berhenti, waktu, dan petugasnya.
 * Diisi HRIS (panel Dokter); alasan bersifat internal dan tidak ditampilkan di portal pelamar.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Aman dijalankan ulang: kolom yang sudah ada (mis. dipasang manual di server) dilewati.
        Schema::table('doctor_applications', function (Blueprint $table) {
            $baru = fn (string $kolom) => ! Schema::hasColumn('doctor_applications', $kolom);

            $baru('tidak_lanjut_alasan') && $table->text('tidak_lanjut_alasan')->nullable();
            $baru('tidak_lanjut_tahap') && $table->string('tidak_lanjut_tahap', 30)->nullable();
            $baru('tidak_lanjut_at') && $table->timestamp('tidak_lanjut_at')->nullable();
            $baru('tidak_lanjut_by') && $table->string('tidak_lanjut_by', 26)->nullable(); // users.id HRIS
        });
    }

    public function down(): void
    {
        Schema::table('doctor_applications', function (Blueprint $table) {
            $table->dropColumn(['tidak_lanjut_alasan', 'tidak_lanjut_tahap', 'tidak_lanjut_at', 'tidak_lanjut_by']);
        });
    }
};
