<?php

namespace Database\Seeders;

use App\Models\Quiz;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Soal tes dokter umum: kompetensi klinis (30 soal + kunci, bobot, pembahasan) dan DISC 24 nomor.
 * Data dari database/seeders/data/dokter-umum-tes.json. Aman diulang: kuis yang sudah ada dilewati.
 * Jalankan: php artisan db:seed --class=DokterUmumQuizSeeder
 */
class DokterUmumQuizSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/dokter-umum-tes.json'), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            $this->kompetensi($data['kompetensi']);
            $this->disc($data['disc']);
        });
    }

    private function sudahAda(string $type): bool
    {
        return Quiz::where('dokter_umum', true)->where('type', $type)->exists();
    }

    private function kompetensi(array $sections): void
    {
        if ($this->sudahAda('bidang')) {
            return;
        }

        $quiz = Quiz::create([
            'name' => 'Tes Kompetensi Klinis Dokter Umum',
            'type' => 'bidang',
            'dokter_umum' => true,
            'duration_minutes' => 30, // dipakai bersama DISC
            'instructions' => 'Soal pilihan ganda: pilih satu jawaban yang paling tepat. Soal etika: jawab singkat, cukup 1-2 kalimat.',
        ]);

        $sort = 0;
        foreach ($sections as $i => $s) {
            $section = $quiz->sections()->create(['name' => $s['name'], 'bobot' => $s['bobot'], 'sort_order' => $i]);
            foreach ($s['questions'] as $q) {
                $quiz->questions()->create(['quiz_section_id' => $section->id, 'sort_order' => $sort++] + $q);
            }
        }
    }

    /** Sama strukturnya dengan DiscQuizSeeder: tiap nomor = 1 subtes berisi soal MOST lalu LEAST. */
    private function disc(array $items): void
    {
        if ($this->sudahAda('disc')) {
            return;
        }

        $quiz = Quiz::create([
            'name' => 'DISC Dokter Umum',
            'type' => 'disc',
            'dokter_umum' => true,
            'instructions' => 'Pada setiap nomor pilih satu pernyataan yang PALING (P) dan satu yang PALING TIDAK (K) menggambarkan diri Anda.',
        ]);

        $sort = 0;
        foreach ($items as $i => $options) {
            $section = $quiz->sections()->create(['name' => 'Nomor '.($i + 1), 'sort_order' => $i]);
            foreach (['MOST', 'LEAST'] as $question) {
                $quiz->questions()->create([
                    'quiz_section_id' => $section->id,
                    'question' => $question,
                    'options' => $options,
                    'correct_option' => '',
                    'sort_order' => $sort++,
                ]);
            }
        }
    }
}
