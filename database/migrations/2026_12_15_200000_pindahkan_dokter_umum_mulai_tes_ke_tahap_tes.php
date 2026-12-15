<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tes dokter umum kini punya tahap sendiri (`tes`) di antara Ditinjau dan Wawancara.
 * Lamaran dokter umum yang sudah terlanjur memulai tes saat masih berstatus ditinjau dipindah ke tahap Tes,
 * supaya tes yang sedang/sudah dikerjakan tetap bisa dilanjutkan dan dilihat.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('doctor_applications')
            ->where('status', 'ditinjau')->where('jenis', 'umum')->whereNotNull('tes_mulai_at')
            ->update(['status' => 'tes']);
    }

    public function down(): void
    {
        DB::table('doctor_applications')->where('status', 'tes')->update(['status' => 'ditinjau']);
    }
};
