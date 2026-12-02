<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RKK (Rincian Kewenangan Klinis) lamaran dokter. Master butirnya di DB `doctor` milik HRIS (dibaca saja).
 * Draf: hanya jawaban (`draf`). Saat dokter tanda tangan, butir disalin ke tabel items (snapshot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_application_rkk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_application_id')->constrained('doctor_applications')->cascadeOnDelete();
            $table->unsignedSmallInteger('versi')->default(1);
            $table->string('status', 20); // draf | diajukan | final | diganti
            $table->unsignedBigInteger('rkk_template_id'); // master di DB doctor (lintas DB, tanpa FK)
            $table->json('draf')->nullable(); // {id butir master: kode 1-5}
            $table->json('kepala')->nullable(); // isian kepala formulir
            $table->timestamp('dokter_signed_at')->nullable();
            $table->string('dokter_kode', 30)->nullable()->unique();
            $table->char('dokter_hash', 64)->nullable();
            // Kapan dan oleh siapa telaah diselesaikan di HRIS (catatan, bukan tanda tangan).
            $table->timestamp('telaah_at')->nullable();
            $table->char('telaah_by', 26)->nullable();
            $table->string('telaah_nama')->nullable();
            $table->char('dibuat_by', 26)->nullable();
            $table->timestamps();
            $table->unique(['doctor_application_id', 'versi']);
        });

        Schema::create('doctor_application_rkk_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rkk_id')->constrained('doctor_application_rkk')->cascadeOnDelete();
            $table->unsignedBigInteger('rkk_template_item_id'); // untuk mengisi ulang jawaban saat revisi
            $table->unsignedInteger('urutan');
            $table->string('kelompok', 200);
            $table->string('nama', 500);
            $table->unsignedTinyInteger('permintaan');
            // Kosong sampai ditelaah rumah sakit (diisi dari HRIS).
            $table->unsignedTinyInteger('telaah')->nullable();
            $table->string('keterangan', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_application_rkk_items');
        Schema::dropIfExists('doctor_application_rkk');
    }
};
