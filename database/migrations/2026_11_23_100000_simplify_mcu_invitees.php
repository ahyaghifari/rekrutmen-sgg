<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MCU rekrutmen disederhanakan (keputusan user 2026-11-23): 4 stasiun (perawat, lab, radiologi, dokter)
 * tidak dipakai lagi — hasilnya cukup 1 inputan dokter (keputusan + dokumen) yang disimpan LANGSUNG di
 * mcu_invitees. Keputusan dokter dan keputusan HR dibedakan:
 *   - keputusan_dokter / catatan_dokter  → dari dokter
 *   - status_mcu / catatan_mcu           → keputusan akhir (HR, atau otomatis ikut dokter)
 * Perusahaan menentukan lewat companies.mcu_ikut_dokter apakah keputusan dokter langsung jadi keputusan akhir.
 *
 * Migrasi ini hanya MENAMBAH & MEN-COPY data (hanya berkas & keputusan DOKTER; berkas perawat/lab/radiologi
 * lama tidak dibawa, file fisiknya tetap di disk). Tabel stasiun TIDAK dihapus di sini — penghapusan ada di
 * database/migrations-pending/, jalankan setelah kode baru stabil di produksi.
 * Rencana lengkap: HRIS knowledge/planning/2026-11-23-mcu-rekrutmen-satu-hasil-dokter.md
 */
return new class extends Migration
{
    /** Aman dijalankan ulang: kolom yang sudah ada (mis. dipasang manual di server) dilewati. */
    public function up(): void
    {
        Schema::table('mcu_invitees', function (Blueprint $table) {
            $baru = fn (string $kolom) => ! Schema::hasColumn('mcu_invitees', $kolom);

            // Dokumen hasil MCU dari dokter (path di disk `rekrutmen`, lihat McuBerkas di HRIS).
            $baru('file_path') && $table->string('file_path')->nullable()->after('catatan_mcu');
            $baru('keputusan_dokter') && $table->enum('keputusan_dokter', ['fit', 'fit_with_note', 'unfit'])->nullable()->after('file_path');
            $baru('catatan_dokter') && $table->text('catatan_dokter')->nullable()->after('keputusan_dokter');
            // id user HRIS (bukan FK: user ada di DB lain), string supaya tidak terikat tipe id.
            $baru('dokter_user_id') && $table->string('dokter_user_id')->nullable()->after('catatan_dokter');
            $baru('dokter_at') && $table->timestamp('dokter_at')->nullable()->after('dokter_user_id');
            $baru('decided_by') && $table->string('decided_by')->nullable()->after('dokter_at');
            $baru('decided_at') && $table->timestamp('decided_at')->nullable()->after('decided_by');
        });

        if (! Schema::hasColumn('companies', 'mcu_ikut_dokter')) {
            Schema::table('companies', function (Blueprint $table) {
                // true: keputusan dokter langsung jadi keputusan akhir (tanpa langkah HR). false: HR memutuskan terpisah.
                $table->boolean('mcu_ikut_dokter')->default(false)->after('requires_mcu');
            });
        }

        // enum status_mcu tambah fit_with_note. MODIFY khusus MySQL (sama dengan migrasi reschedule_status).
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE mcu_invitees MODIFY COLUMN status_mcu ENUM('pending','fit','fit_with_note','unfit') NOT NULL DEFAULT 'pending'");
        }

        $this->backfill();
    }

    /**
     * Salin berkas & keputusan dari mcu_doctor_examinations ke mcu_invitees (relasi 1-1).
     * Idempoten: kolom yang sudah terisi tidak ditimpa, aman dijalankan ulang.
     */
    private function backfill(): void
    {
        DB::table('mcu_doctor_examinations')->orderBy('id')->each(function ($dokter) {
            $inv = DB::table('mcu_invitees')->where('id', $dokter->mcu_invitee_id)->first();

            if (! $inv) {
                return;
            }

            $update = [];

            if ($inv->file_path === null && $dokter->file_path) {
                $update['file_path'] = $dokter->file_path;
            }

            if ($inv->keputusan_dokter === null) {
                // Data lama hanya punya fit/unfit (belum ada fit_with_note).
                $update['keputusan_dokter'] = $dokter->rekomendasi_fit;
                $update['catatan_dokter'] = trim(implode("\n\n", array_filter([
                    trim((string) $dokter->rekomendasi),
                    trim((string) $dokter->catatan),
                ]))) ?: null;
                // Pengguna dokter tidak tercatat di data lama; waktu terbaik yang ada.
                $update['dokter_at'] = $dokter->updated_at;
            }

            if ($update) {
                DB::table('mcu_invitees')->where('id', $inv->id)->update($update);
            }
        });
    }

    public function down(): void
    {
        // fit_with_note belum dikenal enum lama — dianggap lulus, jadi dipetakan ke fit.
        DB::table('mcu_invitees')->where('status_mcu', 'fit_with_note')->update(['status_mcu' => 'fit']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE mcu_invitees MODIFY COLUMN status_mcu ENUM('pending','fit','unfit') NOT NULL DEFAULT 'pending'");
        }

        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('mcu_ikut_dokter'));

        Schema::table('mcu_invitees', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'keputusan_dokter', 'catatan_dokter', 'dokter_user_id', 'dokter_at', 'decided_by', 'decided_at']);
        });
    }
};
