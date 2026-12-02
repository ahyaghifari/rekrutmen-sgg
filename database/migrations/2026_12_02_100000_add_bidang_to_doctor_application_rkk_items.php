<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RKK dokter umum bertingkat: Bidang di atas Kelompok. Kosong untuk RKK spesialis (hanya kelompok). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_application_rkk_items', fn (Blueprint $table) => $table->string('bidang', 200)->nullable()->after('urutan'));
    }

    public function down(): void
    {
        Schema::table('doctor_application_rkk_items', fn (Blueprint $table) => $table->dropColumn('bidang'));
    }
};
