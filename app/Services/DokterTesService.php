<?php

namespace App\Services;

use App\Models\DoctorApplication;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aturan tes online dokter umum. Kompetensi dan DISC memakai satu timer (doctor_applications.tes_deadline_at).
 * Jawaban disimpan satu per satu saat diisi, jadi tidak hilang walau browser tertutup sampai waktu habis.
 */
class DokterTesService
{
    /** Toleransi detik setelah deadline untuk kiriman yang tiba telat (sama dengan tes pelamar). */
    private const GRACE = 15;

    /** @return Collection<int, Quiz> kompetensi lalu DISC; kosong bila soal belum lengkap diisi (seeder belum jalan). */
    public function kuis(): Collection
    {
        $kuis = Quiz::with('questions.section')->where('dokter_umum', true)->get()->keyBy('type');

        return isset($kuis['bidang'], $kuis['disc']) ? collect([$kuis['bidang'], $kuis['disc']]) : collect();
    }

    /** Tes hanya untuk dokter umum yang lamarannya di tahap Tes (dibuka HR setelah lamaran ditinjau). */
    public function boleh(DoctorApplication $app): bool
    {
        return $app->jenis === 'umum' && $app->status === 'tes' && $this->kuis()->isNotEmpty();
    }

    /** Sedang dikerjakan: sudah mulai, belum dikirim, waktu belum habis. */
    public function berjalan(DoctorApplication $app): bool
    {
        return $app->tes_mulai_at && ! $app->tes_selesai_at && now()->lte($app->tes_deadline_at->copy()->addSeconds(self::GRACE));
    }

    /** Waktu habis tanpa dikirim: kunci hasilnya saat halaman dibuka lagi. */
    public function tutupBilaHabis(DoctorApplication $app): void
    {
        if ($app->tes_mulai_at && ! $app->tes_selesai_at && ! $this->berjalan($app)) {
            $this->selesaikan($app);
        }
    }

    /** Mulai timer. Klik kedua tidak mengulang waktu. Jawaban tes sebelumnya (akun sama) disalin, masih bisa diubah. */
    public function mulai(DoctorApplication $app): void
    {
        $kuis = $this->kuis();

        DB::transaction(function () use ($app, $kuis) {
            $app->setRawAttributes(DoctorApplication::whereKey($app->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            if ($app->tes_mulai_at) {
                return;
            }

            $deadline = now()->addMinutes($kuis->first()->duration_minutes ?? 30);
            $lama = QuizAttempt::with('answers')->whereIn('doctor_application_id', DoctorApplication::where('user_id', $app->user_id)->where('id', '!=', $app->id)->pluck('id'))
                ->latest('started_at')->get();

            foreach ($kuis as $quiz) {
                $attempt = QuizAttempt::create([
                    'doctor_application_id' => $app->id, 'quiz_id' => $quiz->id,
                    'started_at' => now(), 'deadline_at' => $deadline, 'status' => 'in_progress',
                ]);
                $soal = $quiz->questions->keyBy('id');
                foreach ($lama->firstWhere('quiz_id', $quiz->id)?->answers ?? [] as $a) {
                    $q = $soal->get($a->quiz_question_id);
                    // Pilihan yang sudah diubah/dihapus dari soal tidak ikut disalin.
                    if ($q && $this->sah($q, $a->selected_option)) {
                        $attempt->answers()->create([
                            'quiz_question_id' => $q->id, 'selected_option' => $a->selected_option,
                            'is_correct' => $a->selected_option === $q->correct_option,
                        ]);
                    }
                }
            }

            $app->forceFill(['tes_mulai_at' => now(), 'tes_deadline_at' => $deadline])->save();
        });
    }

    /** Esai (tanpa pilihan) menerima teks bebas; pilihan ganda & DISC hanya pilihan milik soalnya. */
    private function sah(QuizQuestion $q, ?string $nilai): bool
    {
        return filled($nilai) && (empty($q->options) || in_array($nilai, $q->options, true));
    }

    /** Simpan (atau hapus bila kosong) satu jawaban. False = ditolak: waktu habis, soal asing, atau pilihan tidak sah. */
    public function jawab(DoctorApplication $app, string $questionId, ?string $nilai): bool
    {
        if (! $this->berjalan($app)) {
            return false;
        }

        $quiz = $this->kuis()->first(fn (Quiz $k) => $k->questions->contains('id', $questionId));
        $q = $quiz?->questions->firstWhere('id', $questionId);
        $attempt = $quiz ? QuizAttempt::where('doctor_application_id', $app->id)->where('quiz_id', $quiz->id)->first() : null;
        if (! $attempt) {
            return false;
        }

        // Berurutan: Bagian 3 (kompetensi) baru menerima jawaban setelah semua nomor Bagian 2 (DISC) terjawab.
        if ($quiz->type === 'bidang' && ! $this->bagian2Lengkap($app)) {
            return false;
        }

        if (blank($nilai)) {
            $attempt->answers()->where('quiz_question_id', $q->id)->delete();

            return true;
        }
        if (! $this->sah($q, $nilai)) {
            return false;
        }

        // DISC: satu pernyataan tidak boleh sekaligus MOST dan LEAST pada nomor yang sama.
        if ($quiz->type === 'disc') {
            $pasangan = $quiz->questions->where('quiz_section_id', $q->quiz_section_id)->where('id', '!=', $q->id)->pluck('id');
            $attempt->answers()->whereIn('quiz_question_id', $pasangan)->where('selected_option', $nilai)->delete();
        }

        $attempt->answers()->updateOrCreate(
            ['quiz_question_id' => $q->id],
            ['selected_option' => $nilai, 'is_correct' => $nilai === $q->correct_option],
        );

        return true;
    }

    private function bagian2Lengkap(DoctorApplication $app): bool
    {
        $disc = $this->kuis()->firstWhere('type', 'disc');
        $attempt = QuizAttempt::where('doctor_application_id', $app->id)->where('quiz_id', $disc->id)->first();

        return $attempt && $attempt->answers()->count() >= $disc->questions->count();
    }

    /** Kunci tes. Skor kompetensi = benar / jumlah soal pilihan ganda; esai dinilai manual di HRIS. */
    public function selesaikan(DoctorApplication $app): void
    {
        if (! $app->tes_mulai_at || $app->tes_selesai_at) {
            return;
        }

        $selesai = now()->min($app->tes_deadline_at);
        foreach (QuizAttempt::with(['answers', 'quiz.questions'])->where('doctor_application_id', $app->id)->get() as $attempt) {
            $pg = $attempt->quiz->questions->filter(fn ($q) => ! empty($q->options))->count();
            $attempt->update([
                'submitted_at' => $selesai,
                'status' => 'submitted',
                'score' => $attempt->quiz->type === 'disc' || ! $pg ? null : round($attempt->answers->where('is_correct', true)->count() / $pg * 100, 2),
            ]);
        }

        $app->forceFill(['tes_selesai_at' => $selesai])->save();
    }
}
