<?php

namespace App\Http\Controllers;

use App\Models\DoctorApplication;
use App\Models\QuizAttempt;
use App\Services\DokterTesService;
use App\Support\SeleksiDokter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tes online dokter umum dari portal. Semua aksi membawa ?lamaran=id seperti halaman riwayat. */
class DokterTesController extends Controller
{
    public function __construct(private DokterTesService $tes) {}

    /** Lamaran milik akun yang sedang boleh mengerjakan tes (status Ditinjau); selain itu 403. */
    private function lamaran(): DoctorApplication
    {
        $app = DoctorApplication::milik(auth()->id(), request()->query('lamaran'));
        abort_unless($app && $this->tes->boleh($app), 403, 'Tes belum tersedia untuk lamaran ini.');

        return $app;
    }

    private function keRiwayat(DoctorApplication $app, string $pesan): RedirectResponse
    {
        return redirect()->route('dokter.riwayat', ['lamaran' => $app->id])->with('status', $pesan);
    }

    /** Form Bagian 1. */
    public function data(): View|RedirectResponse
    {
        $app = $this->lamaran();
        if ($app->tes_selesai_at) {
            return $this->keRiwayat($app, 'Tes sudah selesai, isian tidak bisa diubah lagi.');
        }

        return view('dokter.tes.data', ['application' => $app, 'bagian' => SeleksiDokter::bagian(), 'isi' => SeleksiDokter::awal($app)]);
    }

    public function simpanData(Request $request): RedirectResponse
    {
        $app = $this->lamaran();
        abort_if((bool) $app->tes_selesai_at, 403);

        $data = $request->validate(SeleksiDokter::rules(), attributes: SeleksiDokter::labels());
        $app->forceFill(['seleksi' => SeleksiDokter::keSimpanan($data)])->save();

        // Belum mulai: tawarkan langsung memulai Bagian 2 & 3 (peringatan 30 menit di halaman riwayat).
        return $this->keRiwayat($app, 'Bagian 1 tersimpan.')->with('tanya_mulai', ! $app->tes_mulai_at);
    }

    public function mulai(): RedirectResponse
    {
        $app = $this->lamaran();
        if (! $app->seleksi) {
            return redirect()->route('dokter.tes', ['lamaran' => $app->id])->withErrors(['nama' => 'Isi Bagian 1 dulu.']);
        }
        $this->tes->mulai($app);

        return redirect()->route('dokter.tes.kerjakan', ['lamaran' => $app->id]);
    }

    public function kerjakan(): View|RedirectResponse
    {
        $app = $this->lamaran();
        $this->tes->tutupBilaHabis($app);
        if (! $this->tes->berjalan($app)) {
            return $this->keRiwayat($app, $app->tes_selesai_at ? 'Tes sudah selesai.' : 'Tes belum dimulai.');
        }

        [$kompetensi, $disc] = $this->tes->kuis()->all();
        $jawaban = QuizAttempt::with('answers')->where('doctor_application_id', $app->id)->get()
            ->flatMap->answers->pluck('selected_option', 'quiz_question_id');

        // Hanya teks soal & pilihan yang dikirim ke halaman; kunci dan pembahasan tidak.
        return view('dokter.tes.kerjakan', ['application' => $app, 'kompetensi' => $kompetensi, 'disc' => $disc, 'jawaban' => $jawaban]);
    }

    /** Simpan otomatis satu jawaban (AJAX). */
    public function jawab(Request $request)
    {
        $app = $this->lamaran();
        $data = $request->validate(['soal' => ['required', 'string', 'max:26'], 'nilai' => ['nullable', 'string', 'max:2000']]);

        return $this->tes->jawab($app, $data['soal'], $data['nilai'] ?? null)
            ? response()->json(['ok' => true])
            : response()->json(['ok' => false, 'habis' => ! $this->tes->berjalan($app)], 422);
    }

    public function selesai(): RedirectResponse
    {
        $app = $this->lamaran();
        $this->tes->selesaikan($app);

        // Riwayat menampilkan modal "jawaban diterima" (dikirim sendiri maupun karena waktu habis).
        return redirect()->route('dokter.riwayat', ['lamaran' => $app->id])->with('tes_terkirim', true);
    }
}
