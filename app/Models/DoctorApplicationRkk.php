<?php

namespace App\Models;

use App\Support\RkkMaster;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * RKK satu lamaran dokter. Diterbitkan HRIS (status draf), diisi & ditandatangani dokter di portal (diajukan), lalu
 * ditelaah HRIS (final). `diganti` = versi lama sesudah revisi.
 */
class DoctorApplicationRkk extends Model
{
    protected $table = 'doctor_application_rkk';

    protected $guarded = ['id'];

    protected $casts = ['draf' => 'array', 'kepala' => 'array', 'dokter_signed_at' => 'datetime'];

    public const STATUS = ['draf' => 'Belum diselesaikan', 'diajukan' => 'Sudah ditandatangani', 'final' => 'Sudah ditelaah'];

    /** Kode kewenangan pada formulir (sama dengan HRIS). */
    public const KODE = [
        1 => 'Kompetensi sepenuhnya',
        2 => 'Kompetensi sebagian, memerlukan supervisi/konsultasi/raber',
        3 => 'Kompetensi melakukan diagnosis/terapi awal, memerlukan rujukan ke faskes lain',
        4 => 'Tidak dimintakan kewenangannya / di luar kompetensi',
        5 => 'Tidak dimintakan kewenangannya, karena fasilitas/sarpras/SDM tidak tersedia',
    ];

    /** Kode untuk dokter umum (4 kode, sama dengan HRIS). Spesialis memakai KODE (5 kode). */
    public const KODE_UMUM = [
        1 => 'Kompetensi sepenuhnya.',
        2 => 'Memerlukan supervisi.',
        3 => 'Tidak dimintakan kewenangannya, karena di luar kompetensinya.',
        4 => 'Tidak dimintakan kewenangannya, karena fasilitas tidak tersedia.',
    ];

    /** Dokter umum? Dari nama spesialis pada kepala formulir ("Dokter Umum" untuk master tanpa spesialis). */
    public function umum(): bool
    {
        return ($this->kepala['spesialis'] ?? null) === 'Dokter Umum';
    }

    /** Kode yang boleh diisi dokter pada RKK ini. */
    public function kode(): array
    {
        return $this->umum() ? self::KODE_UMUM : self::KODE;
    }

    /**
     * Butir draf yang belum diisi, dihitung terhadap master saat ini. Null bila master tidak terbaca atau kosong,
     * supaya halaman riwayat tetap tampil.
     *
     * @return ?array{sisa: int, total: int}
     */
    public function sisaButir(): ?array
    {
        $ids = rescue(fn () => RkkMaster::butir($this->rkk_template_id)->pluck('id'));

        return $ids?->isNotEmpty()
            ? ['sisa' => $ids->diff(array_keys($this->draf ?? []))->count(), 'total' => $ids->count()]
            : null;
    }

    public function items(): HasMany
    {
        return $this->hasMany(DoctorApplicationRkkItem::class, 'rkk_id')->orderBy('urutan');
    }

    /**
     * Hash isi yang ditandatangani dokter (butir + permintaan). Halaman verifikasi HRIS menghitung ulang dengan rumus
     * yang sama (App\Models\Rekrutmen\DoctorApplicationRkk) - ubah keduanya bersamaan.
     */
    public function hashIsi(): string
    {
        $baris = $this->items()->get()
            ->map(fn ($i) => [(int) $i->urutan, (string) $i->kelompok, (string) $i->nama, (int) $i->permintaan])->all();

        return hash('sha256', json_encode([(int) $this->doctor_application_id, (int) $this->versi, $baris]));
    }
}
