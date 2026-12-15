<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DoctorApplication;
use App\Models\User;
use App\Support\DokterForm;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Rekening & NPWP dokter tidak diminta saat melamar; baru bisa diisi setelah lulus kredensial. */
class DokterRekeningTest extends TestCase
{
    /** Tabel minimal dibuat manual: sebagian migrasi project memakai sintaks MySQL sehingga gagal di sqlite. */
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
        // Riwayat dokter umum yang Ditinjau memeriksa soal tes; di sini soalnya sengaja kosong.
        Schema::create('quizzes', function (Blueprint $t) {
            $t->char('id', 26)->primary();
            $t->string('type');
            $t->boolean('dokter_umum');
        });
        Schema::create('doctor_applications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('jenis');
            $t->unsignedBigInteger('company_id');
            $t->string('unit_minat')->nullable();
            $t->string('status');
            $t->json('data');
            $t->json('files')->nullable();
            $t->date('wawancara_tanggal')->nullable();
            $t->string('wawancara_jam')->nullable();
            $t->string('wawancara_tempat')->nullable();
            $t->date('tmt')->nullable();
            $t->timestamp('selesai_at')->nullable();
            $t->json('seleksi')->nullable();
            foreach (['tes_mulai_at', 'tes_deadline_at', 'tes_selesai_at'] as $kolom) {
                $t->timestamp($kolom)->nullable();
            }
            $t->timestamps();
        });
        // Riwayat lamaran membaca tabel RKK.
        (require database_path('migrations/2026_11_30_100000_create_doctor_application_rkk_tables.php'))->up();
    }

    public function test_ktp_dan_ijazah_baru_bisa_diunggah_setelah_lolos(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->assertSame(['pas_foto', 'str_file', 'strkt_file', 'd_cv', 'd_lamaran'], array_keys(DokterForm::documents()));

        $user = User::factory()->create(['account_type' => 'dokter']);
        $app = DoctorApplication::create([
            'user_id' => $user->id, 'jenis' => 'umum', 'company_id' => Company::forceCreate(['name' => 'RS Uji'])->id, 'status' => 'baru', 'data' => [],
        ]);
        $berkas = fn () => ['berkas' => UploadedFile::fake()->create('ktp.pdf', 10, 'application/pdf')];

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('setelah Anda dinyatakan lolos seleksi')->assertDontSee('Ijazah dokter');
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_ktp'), $berkas())->assertNotFound();

        $app->update(['status' => 'ditinjau']);
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_ktp'), $berkas())->assertNotFound(); // ditinjau saja belum cukup
        $app->update(['status' => 'diterima']);

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('Ijazah dokter');
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_ktp'), $berkas())->assertSessionHasNoErrors();
        $this->assertSame('ktp.pdf', $app->fresh()->files['d_ktp']['name']);
    }

    public function test_rekening_dan_npwp_baru_bisa_diisi_setelah_lulus_kredensial(): void
    {
        $this->assertArrayNotHasKey('d_npwp', DokterForm::documents());
        $this->assertArrayNotHasKey('d_rekening', DokterForm::documents());

        $user = User::factory()->create(['account_type' => 'dokter']);
        $company = Company::forceCreate(['name' => 'RS Uji']);
        $app = DoctorApplication::create([
            'user_id' => $user->id, 'jenis' => 'umum', 'company_id' => $company->id, 'status' => 'kredensial', 'data' => ['nama' => 'Uji'],
        ]);
        $isi = ['nama_bank' => 'Bank Uji', 'nomor_rekening' => '123', 'atas_nama' => 'Uji'];

        // Sebelum lulus kredensial tidak ada bagian rekening; tiap berkas menampilkan format & ukuran maksimalnya.
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertDontSee('Halaman depan buku rekening')
            ->assertDontSee('lulus kredensial')->assertSee('Maks. 2 MB')->assertSee('Maks. 5 MB');
        $this->actingAs($user)->post(route('dokter.dokumen', 'pas_foto'), ['berkas' => UploadedFile::fake()->create('foto.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('berkas');
        $this->actingAs($user)->post(route('dokter.rekening'), $isi)->assertForbidden();
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_npwp'))->assertNotFound();

        // Semua isian pelamar tampil di bagian Data Lamaran, termasuk baris riwayat.
        $app->update(['data' => $app->data + ['pengalaman' => [['faskes' => 'Klinik Riwayat Uji', 'mulai' => '2021-01-04']]]]);
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()
            ->assertSeeInOrder(['Data Lamaran', 'Pengalaman Kerja', 'Klinik Riwayat Uji', '04 Januari 2021', 'Kelengkapan Berkas']);

        // Tahap Wawancara: tampil di atas Data Lamaran, dengan atau tanpa tanggal.
        $app->update(['status' => 'wawancara']);
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertSeeInOrder(['Jadwal wawancara akan segera diinformasikan.', 'Data Lamaran']);
        $app->forceFill(['wawancara_tanggal' => '2026-12-01', 'wawancara_jam' => '09:00:00', 'wawancara_tempat' => 'Aula Uji'])->save();
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertSeeInOrder(['01 Desember 2026', '09:00 WITA', 'Aula Uji', 'Data Lamaran'])
            ->assertDontSee('akan segera diinformasikan');

        $app->update(['status' => 'pemberkasan']);

        // Data rekening dan kedua unggahan ada di bagian Pemberkasan, di atas Kelengkapan Berkas (tidak terulang di sana).
        $halaman = $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertDontSee('Rekening &amp; Pajak', false)
            ->assertSeeInOrder(['>Pemberkasan</h2>', 'Nama bank', 'Scan NPWP', 'Halaman depan buku rekening', 'Kelengkapan Berkas'], false);
        $this->assertSame(1, substr_count($halaman->getContent(), route('dokter.dokumen', 'd_npwp')));
        $this->actingAs($user)->post(route('dokter.rekening'), $isi)->assertSessionHasNoErrors();
        $this->assertSame('Bank Uji', $app->fresh()->data['nama_bank']);
        $this->assertSame('Uji', $app->fresh()->data['nama']); // data lamaran lain tidak hilang

        // Selesai: hanya bisa dilihat.
        $app->update(['status' => 'selesai']);

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('data tidak bisa diubah');

        // Hasil lamaran tampil: diterima beserta tanggal mulai bertugas.
        $app->forceFill(['tmt' => '2026-12-01', 'selesai_at' => '2026-11-28 10:00:00'])->save();
        $this->actingAs($user)->get(route('dokter.riwayat'))
            ->assertSeeInOrder(['Lamaran Selesai', 'Selamat, Anda dinyatakan diterima', 'Mulai bertugas', '01 Desember 2026', '28 November 2026']);
        $this->actingAs($user)->post(route('dokter.rekening'), $isi)->assertForbidden();
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_npwp'))->assertForbidden();

        // Tidak dilanjutkan: status terbaca jelas dan unggahan ditolak.
        $app->update(['status' => 'ditolak']);

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('Tidak Dilanjutkan')->assertDontSee('setelah Anda dinyatakan lulus kredensial');
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_cv'))->assertForbidden();
    }

    public function test_penanda_wawancara_dan_tes_mengikuti_status_tinjau(): void
    {
        $user = User::factory()->create(['account_type' => 'dokter']);
        $app = DoctorApplication::create([
            'user_id' => $user->id, 'jenis' => 'umum', 'company_id' => Company::forceCreate(['name' => 'RS Uji'])->id,
            'status' => 'wawancara', 'data' => [],
        ]);
        $app->forceFill(['tes_mulai_at' => now()->subHour(), 'tes_deadline_at' => now()->subMinutes(30), 'tes_selesai_at' => now()->subMinutes(35)])->save(); // kolom tes diisi lewat service, tidak mass-assignable
        $lihat = fn () => $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk();

        $lihat()->assertSee('Menunggu pelaksanaan wawancara')->assertDontSee('sedang ditinjau rumah sakit');

        $app->update(['status' => 'tinjau_wawancara']);
        $lihat()->assertSee('Wawancara Anda sudah selesai')->assertSee('sedang ditinjau rumah sakit')->assertSee('Hasil Wawancara Ditinjau');

        $app->update(['status' => 'tinjau_tes']);
        $lihat()->assertSee('Hasilnya sedang ditinjau rumah sakit')->assertDontSee('Menunggu pelaksanaan wawancara');
    }
}
