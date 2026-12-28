<?php

namespace App\Http\Controllers;

use App\Models\DoctorApplication;
use App\Models\DoctorApplicationRkk;
use App\Support\RkkAcuanSkdi;
use App\Support\RkkMaster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * RKK di portal dokter: isi kode kewenangan (draf), lalu selesaikan & tanda tangan. Tanda tangan membekukan daftar butir
 * (snapshot) dan memberi kode verifikasi yang QR-nya disajikan HRIS. Hasil telaah tidak ditampilkan ke dokter.
 */
class DokterRkkController extends Controller
{
    public function show()
    {
        [$application, $rkk] = $this->milikSaya();

        if ($rkk->status === 'draf') {
            $butir = RkkMaster::butir($rkk->rkk_template_id, $rkk->umum());
            $sidik = RkkMaster::sidik($butir);
            $isian = $rkk->draf ?? [];
            // Dokter umum: butir yang belum pernah diisi diberi kode acuan SKDI sebagai isian awal (belum tersimpan sampai dokter
            // menyimpan draf). Isian dokter yang sudah tersimpan tidak pernah ditimpa; spesialis tidak diisi otomatis.
            $acuan = $rkk->umum() ? RkkAcuanSkdi::untuk($butir) : [];
            $isian += $acuan;
        } else {
            $acuan = [];
            $butir = $rkk->items;
            $sidik = null;
            $isian = $butir->pluck('permintaan', 'id')->all();
        }

        return view('dokter.rkk', [
            'application' => $application,
            'rkk' => $rkk,
            // Judul halaman: nama dokter (beku sesudah tanda tangan; saat draf dari isian lamaran).
            'nama' => $rkk->kepala['nama'] ?? $this->kepalaDokter($application)['nama'],
            'umum' => $rkk->umum(),
            // Pelatihan pada kepala formulir: perbaikan dokter bila sudah pernah disimpan, selain itu isian lamaran.
            'pelatihan' => $rkk->kepala['pelatihan'] ?? $this->pelatihanLamaran($application),
            'kode' => $rkk->kode(),
            // Blok per kelompok (di bawah bidang untuk dokter umum), nomor awal sudah dihitung seperti di PDF.
            'blok' => RkkMaster::kelompokkan($butir, $rkk->umum()),
            'total' => $butir->count(),
            'isian' => $isian,
            // Jumlah butir yang terisi otomatis (hanya bila dokter umum belum menyimpan isian untuk butir itu).
            'terisiOtomatis' => count(array_diff_key($acuan, $rkk->draf ?? [])),
            'sidik' => $sidik,
            'bisaIsi' => $rkk->status === 'draf' && $application->status === 'kredensial',
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        [$application, $rkk] = $this->milikSaya();
        abort_unless($rkk->status === 'draf' && $application->status === 'kredensial', 403);

        // Semua isian dikirim sebagai satu field JSON: ratusan field terpisah bisa terpotong batas max_input_vars PHP.
        $umum = $rkk->umum();
        $data = $request->validate([
            'isian' => ['required', 'json', 'max:100000'],
            'sidik' => ['required', 'string'],
            'aksi' => ['required', 'in:draf,selesai'],
            // Pendidikan pada kepala formulir diketik dokter; boleh kosong selama draf. Dokter umum: tanggal lulus
            // lengkap; spesialis: tahun saja.
            'universitas' => ['nullable', 'string', 'max:200'],
            'tahun_lulus' => $umum ? ['prohibited'] : ['nullable', 'integer', 'between:1950,'.date('Y')],
            'tanggal_lulus' => $umum ? ['nullable', 'date', 'after_or_equal:1950-01-01', 'before_or_equal:today'] : ['prohibited'],
            // Pelatihan (umum dan spesialis): baris yang diperbarui dokter, awalnya dari isian lamaran. Baris tanpa nama dibuang.
            'pelatihan' => ['nullable', 'array', 'max:30'],
            'pelatihan.*.nama' => ['nullable', 'string', 'max:200'],
            'pelatihan.*.tanggal' => ['nullable', 'date', 'before_or_equal:today'],
            'pelatihan.*.penyelenggara' => ['nullable', 'string', 'max:200'],
        ], attributes: ['tahun_lulus' => 'tahun lulus', 'tanggal_lulus' => 'tanggal lulus', 'pelatihan.*.tanggal' => 'tanggal pelatihan']);

        $butir = RkkMaster::butir($rkk->rkk_template_id, $umum);
        $masuk = (array) json_decode($data['isian'], true);
        $kodeSah = $rkk->kode();
        $isian = [];
        foreach ($butir as $b) {
            $kode = (int) ($masuk[$b->id] ?? 0);
            if (isset($kodeSah[$kode])) {
                $isian[$b->id] = $kode;
            }
        }
        $lulus = $umum ? ['tanggal_lulus' => $data['tanggal_lulus'] ?? null] : ['tahun_lulus' => $data['tahun_lulus'] ?? null];
        $rkk->update([
            'draf' => $isian,
            'kepala' => array_merge($rkk->kepala ?? [], ['universitas' => $data['universitas'] ?? null, 'pelatihan' => $this->bersihkanPelatihan($data['pelatihan'] ?? [])] + $lulus),
        ]);

        if ($data['aksi'] === 'draf') {
            return back()->with('status', 'Draf tersimpan: '.count($isian).' dari '.$butir->count().' butir terisi.');
        }
        if (blank($data['universitas'] ?? null) || blank(reset($lulus))) {
            return back()->withErrors(['rkk' => 'Isi universitas dan '.($umum ? 'tanggal' : 'tahun').' lulus dulu. Isian Anda sudah tersimpan sebagai draf.']);
        }
        if (! hash_equals(RkkMaster::sidik($butir), $data['sidik'])) {
            return back()->withErrors(['rkk' => 'Daftar kewenangan baru saja diperbarui rumah sakit. Isian Anda tersimpan; periksa lagi lalu tanda tangani.']);
        }
        if ($butir->isEmpty() || count($isian) !== $butir->count()) {
            return back()->withErrors(['rkk' => 'Masih ada '.($butir->count() - count($isian)).' butir yang belum diisi.']);
        }

        $this->tandaTangan($application, $rkk, $butir, $isian);

        return redirect()->route('dokter.rkk', ['lamaran' => $application->id])->with('status', 'RKK selesai dan sudah Anda tanda tangani.');
    }

    private function tandaTangan(DoctorApplication $application, DoctorApplicationRkk $rkk, $butir, array $isian): void
    {
        $rkk->getConnection()->transaction(function () use ($application, $rkk, $butir, $isian) {
            // Kunci baris: dua kiriman bersamaan tidak boleh membuat snapshot ganda.
            abort_unless(DoctorApplicationRkk::whereKey($rkk->id)->lockForUpdate()->value('status') === 'draf', 409);

            $baris = $butir->values()->map(fn ($b, $n) => [
                'rkk_id' => $rkk->id, 'rkk_template_item_id' => $b->id, 'urutan' => $n + 1,
                'bidang' => $b->bidang ?? null, 'kelompok' => $b->kelompok, 'nama' => $b->nama,
                // Telaah dikosongkan; diisi rumah sakit di HRIS.
                'permintaan' => $isian[$b->id], 'telaah' => null,
            ]);
            foreach ($baris->chunk(200) as $potong) {
                $rkk->items()->getRelated()->newQuery()->insert($potong->values()->all());
            }

            $rkk->update([
                'status' => 'diajukan',
                'draf' => null,
                // Pelatihan: hasil perbaikan dokter di halaman ini; belum pernah disimpan = isian lamaran.
                'kepala' => array_merge($rkk->kepala ?? [], $this->kepalaDokter($application), ['pelatihan' => $rkk->kepala['pelatihan'] ?? $this->pelatihanLamaran($application)]),
                'dokter_signed_at' => now(),
                'dokter_kode' => $this->kodeBaru(),
                'dokter_hash' => $rkk->hashIsi(),
            ]);
        });
    }

    /**
     * Data diri pada kepala formulir, dari isian lamaran (universitas & tanggal/tahun lulus diketik di halaman RKK).
     */
    private function kepalaDokter(DoctorApplication $application): array
    {
        $d = $application->data ?? [];

        return [
            'nama' => trim(($d['gelar_depan'] ?? '').' '.($d['nama'] ?? '').(! empty($d['gelar_belakang']) ? ', '.$d['gelar_belakang'] : '')),
            'str_nomor' => $d['str_nomor'] ?? null,
            'str_berlaku' => 'Seumur Hidup',
        ];
    }

    /** Pelatihan dari isian lamaran: isian awal form pelatihan di halaman RKK (umum dan spesialis). */
    private function pelatihanLamaran(DoctorApplication $application): array
    {
        return $this->bersihkanPelatihan($application->data['pelatihan'] ?? []);
    }

    /** Buang baris tanpa nama dan kolom di luar nama, tanggal, penyelenggara. @return list<array{nama: string, tanggal: ?string, penyelenggara: ?string}> */
    private function bersihkanPelatihan(array $baris): array
    {
        return collect($baris)->filter(fn ($p) => is_array($p) && filled($p['nama'] ?? null))
            ->map(fn ($p) => ['nama' => trim($p['nama']), 'tanggal' => ($p['tanggal'] ?? null) ?: null, 'penyelenggara' => trim((string) ($p['penyelenggara'] ?? '')) ?: null])->values()->all();
    }

    /** Pola kode verifikasi HRIS: RKK-{YYMM}-{6 karakter}. */
    private function kodeBaru(): string
    {
        $abjad = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

        return 'RKK-'.now()->format('ym').'-'.implode('', array_map(fn () => $abjad[random_int(0, 31)], range(1, 6)));
    }

    /** @return array{0: DoctorApplication, 1: DoctorApplicationRkk} lamaran milik akun ini dan RKK yang berlaku */
    private function milikSaya(): array
    {
        $application = DoctorApplication::milik(Auth::id(), request()->query('lamaran')) ?? abort(404);
        $rkk = $application->rkkAktif() ?? abort(404);

        return [$application, $rkk];
    }
}
