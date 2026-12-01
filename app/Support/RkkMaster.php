<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Baca master RKK dari DB `doctor` milik HRIS (koneksi hanya baca). Dipakai selama formulir masih draf. */
class RkkMaster
{
    /** Satu-satunya kelompok yang tidak diberi huruf. */
    private const TANPA_HURUF = 'Pelayanan Umum';

    /**
     * Semua butir berurutan seperti formulir; `kelompok` diberi huruf otomatis menurut urutan ("Pelayanan Umum" tanpa
     * huruf). Query & aturan huruf yang sama ada di HRIS (RkkTemplate::butir) - ubah keduanya bersamaan.
     *
     * @return Collection<int, object{id: int, kelompok: string, nama: string}>
     */
    public static function butir(int $templateId): Collection
    {
        $label = [];
        $nomor = 0;

        return DB::connection('doctor')->table('rkk_template_items as i')
            ->join('rkk_template_groups as g', 'g.id', '=', 'i.rkk_template_group_id')
            ->where('g.rkk_template_id', $templateId)
            ->orderBy('g.urutan')->orderBy('g.id')->orderBy('i.urutan')->orderBy('i.id')
            ->select('i.id', 'g.id as grup_id', 'g.nama as grup', 'i.nama')
            ->get()
            ->each(function ($b) use (&$label, &$nomor) {
                $label[$b->grup_id] ??= strcasecmp($b->grup, self::TANPA_HURUF) === 0 ? $b->grup : self::huruf($nomor++).'. '.$b->grup;
                $b->kelompok = $label[$b->grup_id];
            });
    }

    /** 0 => A, 1 => B, … 25 => Z, 26 => AA. */
    private static function huruf(int $n): string
    {
        return ($n < 26 ? '' : chr(64 + intdiv($n, 26))).chr(65 + $n % 26);
    }

    /** Sidik daftar butir: berubah bila master berubah, supaya dokter tidak menandatangani daftar yang belum dilihat. */
    public static function sidik(Collection $butir): string
    {
        return sha1(json_encode($butir->map(fn ($b) => [(int) $b->id, $b->kelompok, $b->nama])->values()));
    }
}
