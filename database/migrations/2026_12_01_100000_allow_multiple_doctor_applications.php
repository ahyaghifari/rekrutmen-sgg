<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Satu akun dokter boleh melamar lebih dari sekali: unique user_id diganti index biasa. */
return new class extends Migration
{
    public function up(): void
    {
        // Index biasa dibuat dulu: MySQL butuh index untuk foreign key user_id sebelum unique-nya boleh dihapus.
        Schema::table('doctor_applications', fn (Blueprint $table) => $table->index('user_id'));
        Schema::table('doctor_applications', fn (Blueprint $table) => $table->dropUnique(['user_id']));
    }

    public function down(): void
    {
        // Gagal bila sudah ada akun dengan lebih dari satu lamaran.
        Schema::table('doctor_applications', fn (Blueprint $table) => $table->unique('user_id'));
        Schema::table('doctor_applications', fn (Blueprint $table) => $table->dropIndex(['user_id']));
    }
};
