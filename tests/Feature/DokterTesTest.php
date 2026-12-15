<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DoctorApplication;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\SeleksiDokter;
use Database\Seeders\DokterUmumQuizSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Tes online dokter umum: Bagian 1, timer 30 menit, simpan per jawaban, skor, dan isian ulang lamaran berikutnya. */
class DokterTesTest extends TestCase
{
    /** Tabel minimal dibuat manual (sebagian migrasi project memakai sintaks MySQL), lalu migrasi tes yang asli. */
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->string('account_type')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('doctor_applications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('jenis');
            $t->unsignedBigInteger('company_id');
            $t->string('status')->default('baru');
            $t->json('data');
            $t->json('files')->nullable();
            $t->timestamps();
        });
        Schema::create('quizzes', function (Blueprint $t) {
            $t->char('id', 26)->primary();
            $t->string('name');
            $t->string('type')->default('bidang');
            $t->unsignedInteger('duration_minutes')->nullable();
            $t->text('instructions')->nullable();
            $t->timestamps();
        });
        Schema::create('quiz_sections', function (Blueprint $t) {
            $t->char('id', 26)->primary();
            $t->char('quiz_id', 26);
            $t->string('name');
            $t->text('instructions')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('quiz_questions', function (Blueprint $t) {
            $t->char('id', 26)->primary();
            $t->char('quiz_id', 26);
            $t->char('quiz_section_id', 26)->nullable();
            $t->text('question');
            $t->string('image_path')->nullable();
            $t->json('options');
            $t->json('option_images')->nullable();
            $t->string('correct_option');
            $t->unsignedTinyInteger('max_select')->nullable();
            $t->unsignedInteger('points')->default(1);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('quiz_attempts', function (Blueprint $t) {
            $t->char('id', 26)->primary();
            $t->char('job_application_id', 26);
            $t->char('quiz_id', 26);
            $t->timestamp('started_at');
            $t->timestamp('deadline_at');
            $t->timestamp('submitted_at')->nullable();
            $t->decimal('score', 5, 2)->nullable();
            $t->string('status')->default('in_progress');
            $t->timestamps();
        });
        Schema::create('quiz_answers', function (Blueprint $t) {
            $t->char('id', 26)->primary();
            $t->char('quiz_attempt_id', 26);
            $t->char('quiz_question_id', 26);
            $t->string('selected_option')->nullable();
            $t->boolean('is_correct')->default(false);
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_15_100000_add_tes_dokter_umum.php'))->up();
        (new DokterUmumQuizSeeder)->run();
    }

    private function lamaran(User $user, string $status = 'tes'): DoctorApplication
    {
        $company = Company::first() ?? Company::forceCreate(['name' => 'RS Uji']);

        return DoctorApplication::create([
            'user_id' => $user->id, 'jenis' => 'umum', 'company_id' => $company->id, 'status' => $status,
            'data' => ['nama' => 'Rina', 'pendidikan' => [['institusi' => 'ULM', 'tahun_lulus' => '2024']]],
        ]);
    }

    /** Isian wajib Bagian 1 yang sah. */
    private function bagianSatu(): array
    {
        $isi = [];
        foreach (SeleksiDokter::bagian() as $g) {
            foreach ($g['isian'] as $f) {
                if ($f['wajib']) {
                    $isi[$f['id']] = match ($f['type']) {
                        'radio' => $f['opts'][0],
                        'check' => [$f['opts'][0]],
                        'table' => [['ACLS', 'PERKI', '2025', ''], ['', '', '', '']],
                        'date' => '2027-01-04',
                        default => 'isi',
                    };
                }
            }
        }

        return $isi;
    }

    private function jawab(string $soal, ?string $nilai, DoctorApplication $app)
    {
        return $this->postJson(route('dokter.tes.jawab', ['lamaran' => $app->id]), ['soal' => $soal, 'nilai' => $nilai]);
    }

    public function test_seeder_mengisi_soal_dan_aman_diulang(): void
    {
        (new DokterUmumQuizSeeder)->run();

        $this->assertSame(2, Quiz::count());
        $kompetensi = Quiz::where('type', 'bidang')->first();
        $this->assertSame(30, $kompetensi->questions()->count());
        $this->assertSame(100, (int) $kompetensi->sections()->sum('bobot'));
        $this->assertSame(48, Quiz::where('type', 'disc')->first()->questions()->count());
    }

    public function test_alur_tes_dokter_umum(): void
    {
        $user = User::factory()->create(['account_type' => 'dokter', 'email_verified_at' => now()]);
        $app = $this->lamaran($user);
        $this->actingAs($user);
        $p = ['lamaran' => $app->id];

        // Belum isi Bagian 1: timer tidak bisa dimulai. Isian awal diambil dari data lamaran.
        $this->post(route('dokter.tes.mulai', $p))->assertRedirect(route('dokter.tes', $p));
        $this->get(route('dokter.tes', $p))->assertOk()->assertSee('ULM, 2024');

        $this->post(route('dokter.tes.data', $p), $this->bagianSatu())->assertSessionHasNoErrors()->assertSessionHas('tanya_mulai', true);
        $this->post(route('dokter.tes.mulai', $p))->assertRedirect(route('dokter.tes.kerjakan', $p));
        $deadline = $app->fresh()->tes_deadline_at;
        $this->assertEqualsWithDelta(30 * 60, now()->diffInSeconds($deadline), 5);

        // Klik "mulai" lagi tidak mengulang waktu.
        $this->travel(5)->minutes();
        $this->post(route('dokter.tes.mulai', $p));
        $this->assertTrue($deadline->equalTo($app->fresh()->tes_deadline_at));

        $kompetensi = Quiz::with('questions')->where('type', 'bidang')->first()->questions;
        [$pg, $esai] = [$kompetensi->first(), $kompetensi->last()];
        $html = $this->get(route('dokter.tes.kerjakan', $p))->assertOk()->getContent();
        $this->assertStringNotContainsString('perfusi tidak perlu dinilai lagi', $html); // pembahasan tidak bocor

        [$most, $least] = Quiz::with('questions')->where('type', 'disc')->first()->questions->take(2)->values()->all();

        // Berurutan: Bagian 2 (DISC) dulu; soal kompetensi ditolak selama DISC belum lengkap.
        $this->jawab($pg->id, $pg->correct_option, $app)->assertStatus(422)->assertJson(['habis' => false]);

        // DISC: pernyataan yang sama tidak boleh sekaligus MOST dan LEAST.
        $this->jawab($most->id, $most->options[0], $app)->assertOk();
        $this->jawab($least->id, $most->options[0], $app)->assertOk();
        $this->assertDatabaseMissing('quiz_answers', ['quiz_question_id' => $most->id]);

        // Lengkapi seluruh DISC (pilihan tiap pernyataan dalam satu nomor berbeda), lalu kompetensi terbuka.
        foreach (Quiz::with('questions')->where('type', 'disc')->first()->questions->groupBy('quiz_section_id') as $pasang) {
            foreach ($pasang->values() as $i => $q) {
                $this->jawab($q->id, $q->options[$i], $app)->assertOk();
            }
        }
        $this->jawab($pg->id, $pg->correct_option, $app)->assertOk();
        $this->jawab($pg->id, 'bukan pilihan', $app)->assertStatus(422);
        $this->jawab($esai->id, 'Ditolong dulu.', $app)->assertOk();
        foreach ($kompetensi->slice(1, -1) as $q) {
            $this->jawab($q->id, $q->options ? collect($q->options)->first(fn ($o) => $o !== $q->correct_option) : 'Jawab.', $app)->assertOk();
        }

        // Waktu habis: jawaban ditolak, hasil yang sudah tersimpan tetap dinilai.
        $this->travel(40)->minutes();
        $this->jawab($pg->id, $pg->options[0], $app)->assertStatus(422)->assertJson(['habis' => true]);
        $this->get(route('dokter.riwayat', $p))->assertOk()->assertSee('Tes sudah kami terima');
        $app->refresh();
        $this->assertTrue($app->tes_selesai_at->equalTo($deadline));
        $attempt = QuizAttempt::where('quiz_id', $kompetensi->first()->quiz_id)->first();
        $this->assertSame('submitted', $attempt->status);
        $this->assertEqualsWithDelta(3.85, (float) $attempt->score, 0.01); // 1 dari 26 pilihan ganda

        // Lamaran berikutnya dari akun yang sama: Bagian 1 dan jawaban terisi dari tes sebelumnya.
        $app->update(['status' => 'ditolak']);
        $baru = $this->lamaran($user);
        $this->assertSame('isi', SeleksiDokter::awal($baru)['domisili']);
        $this->post(route('dokter.tes.data', ['lamaran' => $baru->id]), $this->bagianSatu());
        $this->post(route('dokter.tes.mulai', ['lamaran' => $baru->id]));
        $salinan = QuizAttempt::with('answers')->where('doctor_application_id', $baru->id)->get()->flatMap->answers;
        $this->assertCount(78, $salinan); // 48 pilihan DISC (Bagian 2) + 30 soal kompetensi (Bagian 3)

        // Sesudah dikirim, riwayat menampilkan tanda terima.
        $this->post(route('dokter.tes.selesai', ['lamaran' => $baru->id]))->assertSessionHas('tes_terkirim', true);
        $this->get(route('dokter.riwayat', ['lamaran' => $baru->id]))->assertSee('Jawaban Anda sudah diterima');
    }

    public function test_tes_hanya_untuk_tahap_tes_dan_milik_sendiri(): void
    {
        $user = User::factory()->create(['account_type' => 'dokter', 'email_verified_at' => now()]);
        $baru = $this->lamaran($user, 'baru');
        $ditinjau = $this->lamaran($user, 'ditinjau');
        $orangLain = $this->lamaran(User::factory()->create(['email_verified_at' => now()]));
        $this->actingAs($user);

        $this->get(route('dokter.tes', ['lamaran' => $baru->id]))->assertForbidden();
        $this->get(route('dokter.tes', ['lamaran' => $ditinjau->id]))->assertForbidden(); // baru ditinjau, belum dibuka tesnya
        $this->get(route('dokter.tes', ['lamaran' => $orangLain->id]))->assertNotFound();
    }
}
