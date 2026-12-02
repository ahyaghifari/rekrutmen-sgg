<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token link telaah RKK untuk penelaah tanpa login (halaman publik di HRIS: /telaah-rkk/{token}). Satu token per lamaran,
 * dibuat petugas HRIS; kosong = belum ada link. Dibaca & ditulis HRIS, portal dokter tidak memakainya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_applications', function (Blueprint $table) {
            $table->char('telaah_token', 80)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('doctor_applications', fn (Blueprint $table) => $table->dropColumn('telaah_token'));
    }
};
