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
        Schema::table('doctor_applications', function (Blueprint $table) {
            $table->text('tidak_lanjut_alasan')->nullable();
            $table->string('tidak_lanjut_tahap', 30)->nullable();
            $table->timestamp('tidak_lanjut_at')->nullable();
            $table->string('tidak_lanjut_by', 26)->nullable(); // users.id HRIS
        });
    }

    public function down(): void
    {
        Schema::table('doctor_applications', function (Blueprint $table) {
            $table->dropColumn(['tidak_lanjut_alasan', 'tidak_lanjut_tahap', 'tidak_lanjut_at', 'tidak_lanjut_by']);
        });
    }
};
