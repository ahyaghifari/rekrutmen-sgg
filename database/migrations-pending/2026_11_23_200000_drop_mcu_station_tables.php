<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus 4 tabel stasiun MCU (perawat, lab, radiologi, dokter) — berkas & keputusan dokter sudah di-copy ke
 * mcu_invitees oleh 2026_11_23_100000_simplify_mcu_invitees.php. TIDAK ikut `php artisan migrate`
 * (folder ini di luar database/migrations).
 *
 * Pindahkan ke database/migrations/ HANYA setelah:
 *   1. Kode baru (HRIS + rekrutmen) yang membaca kolom baru sudah stabil di produksi beberapa hari.
 *   2. HRIS tidak lagi memakai 4 model stasiun.
 *   3. Backup database dibuat.
 *
 * Berkas fisik di disk TIDAK dihapus (data kesehatan, mungkin dibutuhkan audit) — hanya tabelnya.
 * Hanya berkas DOKTER yang dibawa ke mcu_invitees.file_path; berkas perawat/lab/radiologi lama sengaja tidak
 * dibawa (keputusan user 2026-11-23), jadi referensinya hilang dari DB begitu tabel ini di-drop.
 * up() menolak jalan kalau masih ada berkas dokter di tabel lama yang belum tercermin di mcu_invitees.file_path.
 */
return new class extends Migration
{
    private const TABEL = ['mcu_nurse_assessments', 'mcu_lab_results', 'mcu_radiology_results', 'mcu_doctor_examinations'];

    public function up(): void
    {
        $hilang = 0;

        if (Schema::hasTable('mcu_doctor_examinations')) {
            DB::table('mcu_doctor_examinations')->whereNotNull('file_path')->where('file_path', '!=', '')->orderBy('id')
                ->each(function ($row) use (&$hilang) {
                    $path = DB::table('mcu_invitees')->where('id', $row->mcu_invitee_id)->value('file_path');

                    if ($path !== $row->file_path) {
                        $hilang++;
                    }
                });
        }

        if ($hilang > 0) {
            throw new RuntimeException("Drop dibatalkan: {$hilang} berkas dokter belum ada di mcu_invitees.file_path. Jalankan ulang 2026_11_23_100000_simplify_mcu_invitees (backfill idempoten) lalu coba lagi.");
        }

        foreach (self::TABEL as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }

    public function down(): void
    {
        // Struktur lama (puluhan kolom rincian) tidak dibuat ulang: pulihkan dari backup bila perlu.
        throw new RuntimeException('Tidak bisa di-rollback: pulihkan 4 tabel stasiun MCU dari backup database.');
    }
};
