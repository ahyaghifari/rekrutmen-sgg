<?php

namespace App\Support;

use App\Models\DoctorApplication;

/**
 * Bagian 1 tes dokter umum (data dan kecocokan, tanpa batas waktu). Definisi isian di resources/data/seleksi-dokter.json.
 * Disimpan di doctor_applications.seleksi sebagai daftar [{id, g: judul kelompok, l: label, v: isi}] supaya HRIS
 * bisa menampilkannya tanpa definisi ini (daftar, bukan objek: urutan kunci objek tidak dijaga MySQL).
 */
class SeleksiDokter
{
    /** @return array<int, array{judul:string, isian:array<int, array<string, mixed>>}> */
    public static function bagian(): array
    {
        return once(fn () => json_decode(file_get_contents(resource_path('data/seleksi-dokter.json')), true, flags: JSON_THROW_ON_ERROR));
    }

    /** Aturan validasi Laravel dari definisi isian. */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::bagian() as $g) {
            foreach ($g['isian'] as $f) {
                $id = $f['id'];
                $wajib = $f['wajib'] ? 'required' : 'nullable';
                $rules[$id] = match ($f['type']) {
                    'radio' => [$wajib, 'string', 'in:'.self::daftar($f['opts'])],
                    'check' => [$wajib, 'array'],
                    'table' => [$wajib, 'array', 'max:30'],
                    'date' => [$wajib, 'date'],
                    'area' => [$wajib, 'string', 'max:3000'],
                    default => [$wajib, 'string', 'max:500'],
                };
                if ($f['type'] === 'check') {
                    $rules["$id.*"] = ['string', 'in:'.self::daftar($f['opts'])];
                }
                if ($f['type'] === 'table') {
                    $rules["$id.*"] = ['array', 'max:'.count($f['cols'])];
                    $rules["$id.*.*"] = ['nullable', 'string', 'max:255'];
                }
            }
        }

        return $rules;
    }

    /** Pilihan dikutip supaya koma di dalam pilihan tidak memecahnya. */
    private static function daftar(array $opts): string
    {
        return implode(',', array_map(fn ($o) => '"'.str_replace('"', '""', $o).'"', $opts));
    }

    public static function labels(): array
    {
        return collect(self::bagian())->flatMap(fn ($g) => $g['isian'])->pluck('label', 'id')->all();
    }

    /** Isian tervalidasi -> bentuk simpanan. Baris tabel kosong dibuang. */
    public static function keSimpanan(array $input): array
    {
        $out = [];
        foreach (self::bagian() as $g) {
            foreach ($g['isian'] as $f) {
                $v = $input[$f['id']] ?? null;
                if ($f['type'] === 'table') {
                    $v = array_values(array_filter(array_map(
                        fn ($r) => array_map(fn ($c) => (string) ($r[$c] ?? ''), array_keys($f['cols'])),
                        $v ?? [],
                    ), fn ($r) => trim(implode('', $r)) !== ''));
                }
                $out[] = ['id' => $f['id'], 'g' => $g['judul'], 'l' => $f['label'], 'v' => $v];
            }
        }

        return $out;
    }

    /**
     * Isi awal formulir [id => isi]: simpanan lamaran ini; kalau belum ada, dari tes pada lamaran sebelumnya akun yang sama;
     * kalau belum pernah, dari data lamaran. Semuanya masih bisa diubah.
     */
    public static function awal(DoctorApplication $app): array
    {
        $simpanan = $app->seleksi ?: DoctorApplication::where('user_id', $app->user_id)->where('id', '!=', $app->id)
            ->whereNotNull('seleksi')->latest('id')->first()?->seleksi;
        if ($simpanan) {
            return collect($simpanan)->pluck('v', 'id')->all();
        }

        $d = $app->data ?? [];
        $baris = fn (string $key, callable $fn) => collect($d[$key] ?? [])->map($fn)->filter()->implode("\n");

        return array_filter([
            'nama' => trim(($d['gelar_depan'] ?? '').' '.($d['nama'] ?? '').' '.($d['gelar_belakang'] ?? '')),
            'domisili' => $d['dokter_city'] ?? null,
            'univ' => $baris('pendidikan', fn ($r) => collect([$r['institusi'] ?? null, $r['tahun_lulus'] ?? null])->filter()->implode(', ')),
            'riwayat' => $baris('pengalaman', fn ($r) => collect([$r['faskes'] ?? null, $r['jabatan'] ?? null, $r['mulai'] ?? null, $r['selesai'] ?? null])->filter()->implode(', ')),
            'pindah' => $baris('pengalaman', fn ($r) => $r['alasan'] ?? null),
            'referensi' => $baris('pengalaman', fn ($r) => $r['referensi'] ?? null),
            'pelatihan' => collect($d['pelatihan'] ?? [])->map(fn ($r) => [
                (string) ($r['nama'] ?? ''), (string) ($r['penyelenggara'] ?? ''), substr((string) ($r['tanggal'] ?? ''), 0, 4), (string) ($r['berlaku'] ?? ''),
            ])->values()->all(),
        ]);
    }
}
