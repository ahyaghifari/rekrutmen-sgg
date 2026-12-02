<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Baca master RKK dari DB `doctor` milik HRIS (koneksi hanya baca). Dipakai selama formulir masih draf. */
class RkkMaster
{
    /** Satu-satunya kelompok spesialis yang tidak diberi huruf. */
    private const TANPA_HURUF = 'Pelayanan Umum';

    /**
     * Semua butir berurutan seperti formulir. Spesialis: `kelompok` diberi huruf otomatis menurut urutan ("Pelayanan
     * Umum" tanpa huruf). Dokter umum ($umum): tanpa huruf, kelompok berada di bawah `bidang`. Query & aturan huruf yang
     * sama ada di HRIS (RkkTemplate::butir) - ubah keduanya bersamaan.
     *
     * @return Collection<int, object{id: int, bidang: ?string, kelompok: string, nama: string}>
     */
    public static function butir(int $templateId, bool $umum = false): Collection
    {
        $label = [];
        $nomor = 0;

        return DB::connection('doctor')->table('rkk_template_items as i')
            ->join('rkk_template_groups as g', 'g.id', '=', 'i.rkk_template_group_id')
            ->where('g.rkk_template_id', $templateId)
            ->orderBy('g.urutan')->orderBy('g.id')->orderBy('i.urutan')->orderBy('i.id')
            ->select('i.id', 'g.id as grup_id', 'g.nama as grup', 'g.bidang', 'i.nama')
            ->get()
            ->each(function ($b) use (&$label, &$nomor, $umum) {
                $label[$b->grup_id] ??= $umum || strcasecmp($b->grup, self::TANPA_HURUF) === 0 ? $b->grup : self::huruf($nomor++).'. '.$b->grup;
                $b->kelompok = $label[$b->grup_id];
            });
    }

    /**
     * Butir berurutan -> daftar blok per kelompok (di bawah bidang, bila ada), lengkap dengan nomor awal: spesialis
     * bersambung dan mulai lagi sesudah "Pelayanan Umum"; dokter umum mulai lagi tiap bidang. Aturan yang sama dengan
     * HRIS (RkkService::kelompokkan) supaya nomor di portal sama dengan di PDF.
     *
     * @return Collection<int, array{bidang: ?string, kelompok: string, mulai: int, bidangBaru: bool, butir: Collection}>
     */
    public static function kelompokkan(Collection $butir, bool $umum = false): Collection
    {
        $blok = [];
        $no = 0;

        foreach ($butir as $i) {
            $bidang = filled($i->bidang ?? null) ? (string) $i->bidang : null;
            $kelompok = (string) $i->kelompok;
            $akhir = $blok ? $blok[array_key_last($blok)] : null;

            if (! $akhir || $akhir['bidang'] !== $bidang || $akhir['kelompok'] !== $kelompok) {
                $bidangBaru = ! $akhir || $akhir['bidang'] !== $bidang;
                if ($umum ? $bidangBaru : ($akhir && $akhir['kelompok'] === self::TANPA_HURUF)) {
                    $no = 0;
                }
                $blok[] = ['bidang' => $bidang, 'kelompok' => $kelompok, 'mulai' => $no + 1, 'bidangBaru' => $bidangBaru && $bidang !== null, 'butir' => collect()];
            }

            $blok[array_key_last($blok)]['butir']->push($i);
            $no++;
        }

        return collect($blok);
    }

    /** 0 => A, 1 => B, … 25 => Z, 26 => AA. */
    private static function huruf(int $n): string
    {
        return ($n < 26 ? '' : chr(64 + intdiv($n, 26))).chr(65 + $n % 26);
    }

    /** Sidik daftar butir: berubah bila master berubah, supaya dokter tidak menandatangani daftar yang belum dilihat. */
    public static function sidik(Collection $butir): string
    {
        return sha1(json_encode($butir->map(fn ($b) => [(int) $b->id, $b->bidang ?? null, $b->kelompok, $b->nama])->values()));
    }
}
