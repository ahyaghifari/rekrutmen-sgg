<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DoctorApplication;
use App\Models\DoctorApplicationRkk;
use App\Models\User;
use App\Support\RkkMaster;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** RKK di portal: draf mengikuti master, tanda tangan hanya bila penuh, lalu dibekukan (snapshot). */
class DokterRkkTest extends TestCase
{
    /** Tabel minimal dibuat manual (sebagian migrasi project memakai sintaks MySQL). Koneksi `doctor` = sqlite terpisah. */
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
        (require database_path('migrations/2026_11_30_100000_create_doctor_application_rkk_tables.php'))->up();
        (require database_path('migrations/2026_12_02_100000_add_bidang_to_doctor_application_rkk_items.php'))->up();

        config(['database.connections.doctor' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('doctor');
        Schema::connection('doctor')->create('rkk_template_groups', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('rkk_template_id');
            $t->string('nama');
            $t->string('bidang')->nullable();
            $t->unsignedInteger('urutan');
        });
        Schema::connection('doctor')->create('rkk_template_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('rkk_template_group_id');
            $t->string('nama');
            $t->unsignedInteger('urutan');
        });
        DB::connection('doctor')->table('rkk_template_groups')->insert([
            ['id' => 2, 'rkk_template_id' => 7, 'nama' => 'Alergi', 'bidang' => null, 'urutan' => 1],
            // Master dokter umum (8): dua bidang, kelompok dengan nama yang sama di tiap bidang.
            ['id' => 3, 'rkk_template_id' => 8, 'nama' => 'Tata Laksana di Instalasi Gawat Darurat', 'bidang' => 'BIDANG SISTEM SARAF', 'urutan' => 1],
            ['id' => 4, 'rkk_template_id' => 8, 'nama' => 'Tata Laksana di Instalasi Gawat Darurat', 'bidang' => 'BIDANG SISTEM RESPIRASI', 'urutan' => 2],
        ]);
        DB::connection('doctor')->table('rkk_template_items')->insert([
            ['id' => 11, 'rkk_template_group_id' => 2, 'nama' => 'Rinitis alergika', 'urutan' => 1],
            ['id' => 12, 'rkk_template_group_id' => 2, 'nama' => 'Asma bronkial', 'urutan' => 2],
            ['id' => 21, 'rkk_template_group_id' => 3, 'nama' => 'Kejang demam', 'urutan' => 1],
            ['id' => 22, 'rkk_template_group_id' => 3, 'nama' => 'Vertigo', 'urutan' => 2],
            ['id' => 23, 'rkk_template_group_id' => 4, 'nama' => 'Influenza', 'urutan' => 1],
        ]);
    }

    /** Dokter umum: daftar bertingkat (bidang > kelompok) tanpa huruf, 4 kode, tanggal lulus lengkap, pelatihan ikut tercatat. */
    public function test_dokter_umum_bertingkat_empat_kode_dan_tanggal_lulus(): void
    {
        $user = User::factory()->create(['account_type' => 'dokter']);
        $company = Company::forceCreate(['name' => 'RS Uji']);
        $app = DoctorApplication::create([
            'user_id' => $user->id, 'jenis' => 'umum', 'company_id' => $company->id, 'status' => 'kredensial',
            'data' => ['nama' => 'Rina', 'gelar_depan' => 'dr.', 'pelatihan' => [
                ['nama' => 'ACLS', 'tanggal' => '2023-03-17', 'penyelenggara' => 'IHA Primaya'],
                ['nama' => '', 'tanggal' => null],
            ]],
        ]);
        $rkk = DoctorApplicationRkk::create(['doctor_application_id' => $app->id, 'status' => 'draf', 'rkk_template_id' => 8, 'kepala' => ['spesialis' => 'Dokter Umum']]);

        // Master dibaca tanpa huruf; nomor mulai lagi di tiap bidang.
        $butir = RkkMaster::butir(8, true);
        $this->assertSame(['Tata Laksana di Instalasi Gawat Darurat'], $butir->pluck('kelompok')->unique()->all());
        $blok = RkkMaster::kelompokkan($butir, true);
        $this->assertSame([[1, true], [1, true]], $blok->map(fn ($b) => [$b['mulai'], $b['bidangBaru']])->all());

        $this->actingAs($user)->get(route('dokter.rkk'))->assertOk()
            ->assertSeeInOrder(['BIDANG SISTEM SARAF', 'Kejang demam', 'BIDANG SISTEM RESPIRASI', 'Influenza'])
            ->assertSee('class="bidang', false)->assertSee('hitung-bidang', false) // bidang = lipatan dengan jumlah butir
            ->assertSee('– Bidang Sistem Saraf', false) // nama bidang di ujung judul kelompok
            ->assertSee('Memerlukan supervisi.')->assertDontSee('Kompetensi sebagian')->assertSee('Pendidikan Profesi Dokter')
            ->assertSee('Tanggal lulus')->assertDontSee('Tahun lulus')->assertSee('ACLS')->assertSee('IHA Primaya')
            ->assertSee('CV Anda wajib memuat daftar pelatihan'); // pemberitahuan bila pelatihan dikosongkan

        $sidik = RkkMaster::sidik($butir);
        $kirim = fn (array $isian, string $aksi, array $lulus) => $this->actingAs($user)
            ->post(route('dokter.rkk.simpan'), ['isian' => json_encode($isian), 'sidik' => $sidik, 'aksi' => $aksi, 'universitas' => 'Universitas Uji',
                // Pelatihan diperbarui dokter di halaman RKK (ACLS dari lamaran diganti, baris tanpa nama dibuang).
                'pelatihan' => [['nama' => 'ACLS Baru', 'tanggal' => '2023-03-17', 'penyelenggara' => 'IHA Primaya'], ['nama' => '', 'tanggal' => '']]] + $lulus);

        // Kode 5 tidak ada untuk dokter umum; tahun lulus tidak berlaku; tanggal di masa depan ditolak.
        $kirim([21 => 1, 22 => 5], 'draf', ['tanggal_lulus' => '2020-02-03'])->assertSessionHasNoErrors();
        $this->assertSame([21 => 1], $rkk->fresh()->draf);
        $kirim([21 => 1], 'draf', ['tahun_lulus' => '2020'])->assertSessionHasErrors('tahun_lulus');
        $kirim([21 => 1], 'draf', ['tanggal_lulus' => now()->addYear()->toDateString()])->assertSessionHasErrors('tanggal_lulus');
        $kirim([21 => 1, 22 => 4, 23 => 2], 'selesai', [])->assertSessionHasErrors('rkk'); // tanggal lulus belum diisi

        $kirim([21 => 1, 22 => 4, 23 => 2], 'selesai', ['tanggal_lulus' => '2020-02-03'])->assertSessionHasNoErrors();
        $rkk->refresh();
        $this->assertSame('diajukan', $rkk->status);
        $this->assertSame(['BIDANG SISTEM SARAF', 'BIDANG SISTEM SARAF', 'BIDANG SISTEM RESPIRASI'], $rkk->items->pluck('bidang')->all());
        $this->assertSame('2020-02-03', $rkk->kepala['tanggal_lulus']);
        $this->assertSame([['nama' => 'ACLS Baru', 'tanggal' => '2023-03-17', 'penyelenggara' => 'IHA Primaya']], $rkk->kepala['pelatihan']); // hasil perbaikan dokter, baris kosong dibuang
        $this->assertSame($rkk->hashIsi(), $rkk->dokter_hash);
    }

    /** Dokter umum: butir yang cocok dengan acuan SKDI terisi awal (4 -> 1, 3B -> 2, 2 -> 3); isian dokter yang sudah tersimpan tidak ditimpa. */
    public function test_dokter_umum_terisi_otomatis_menurut_acuan_skdi(): void
    {
        $user = User::factory()->create(['account_type' => 'dokter']);
        $company = Company::forceCreate(['name' => 'RS Uji']);
        $app = DoctorApplication::create(['user_id' => $user->id, 'jenis' => 'umum', 'company_id' => $company->id, 'status' => 'kredensial', 'data' => ['nama' => 'Rina']]);
        // Dokter sudah menyimpan butir 31 dengan kode 2 (acuannya 1): tidak boleh ditimpa.
        DoctorApplicationRkk::create(['doctor_application_id' => $app->id, 'status' => 'draf', 'rkk_template_id' => 9, 'kepala' => ['spesialis' => 'Dokter Umum'], 'draf' => [31 => 2]]);
        DB::connection('doctor')->table('rkk_template_groups')->insert(['id' => 5, 'rkk_template_id' => 9, 'nama' => 'Penyakit - Infeksi', 'bidang' => 'BIDANG SISTEM SARAF', 'urutan' => 1]);
        DB::connection('doctor')->table('rkk_template_items')->insert([
            ['id' => 31, 'rkk_template_group_id' => 5, 'nama' => 'HIV AIDS tanpa komplikasi', 'urutan' => 1], // SKDI 4
            ['id' => 32, 'rkk_template_group_id' => 5, 'nama' => 'Meningitis', 'urutan' => 2], // 3B
            ['id' => 33, 'rkk_template_group_id' => 5, 'nama' => 'Abses otak', 'urutan' => 3], // 2
            ['id' => 34, 'rkk_template_group_id' => 5, 'nama' => 'Butir yang tidak ada di acuan', 'urutan' => 4],
        ]);

        $this->actingAs($user)->get(route('dokter.rkk'))->assertOk()
            ->assertViewHas('isian', fn ($i) => $i === [31 => 2, 32 => 2, 33 => 3])
            ->assertViewHas('terisiOtomatis', 2)
            ->assertSee('2 butir sudah terisi otomatis');
    }

    public function test_isi_draf_tanda_tangan_dan_snapshot(): void
    {
        config(['services.hris.url' => 'http://hris.uji']);
        $user = User::factory()->create(['account_type' => 'dokter']);
        $company = Company::forceCreate(['name' => 'RS Uji']);
        $app = DoctorApplication::create([
            'user_id' => $user->id, 'jenis' => 'spesialis', 'company_id' => $company->id, 'status' => 'kredensial',
            'data' => ['nama' => 'Budi', 'gelar_belakang' => 'Sp.PD', 'str_nomor' => 'STR-1', 'pendidikan' => [
                ['jenjang' => 'Spesialis', 'institusi' => 'Universitas Uji', 'tahun_lulus' => '2021'],
            ]],
        ]);
        $this->actingAs($user)->get(route('dokter.rkk'))->assertNotFound(); // belum diterbitkan
        $rkk = DoctorApplicationRkk::create(['doctor_application_id' => $app->id, 'status' => 'draf', 'rkk_template_id' => 7, 'kepala' => ['spesialis' => 'Penyakit Dalam']]);

        $this->actingAs($user)->get(route('dokter.rkk'))->assertOk()->assertSee('Rinitis alergika')->assertSee('Selesaikan &amp; tanda tangan', false)
            ->assertSee('id="kode-lengket"', false) // arti kode menempel di atas saat mengisi
            ->assertSeeInOrder(['RKK Budi, Sp.PD', 'Dokter Spesialis Penyakit Dalam']);
        $sidik = RkkMaster::sidik(RkkMaster::butir(7));
        $sekolah = ['universitas' => 'Universitas Ketikan', 'tahun_lulus' => '2021'];
        $kirim = fn (array $isian, string $aksi, string $s, ?array $pendidikan = null) => $this->actingAs($user)
            ->post(route('dokter.rkk.simpan'), ['isian' => json_encode($isian), 'sidik' => $s, 'aksi' => $aksi] + ($pendidikan ?? $sekolah));

        // Draf: kode di luar 1-5 dan butir asing dibuang.
        $kirim([11 => 1, 12 => 9, 99 => 1], 'draf', $sidik)->assertSessionHasNoErrors();
        $this->assertSame([11 => 1], $rkk->fresh()->draf);

        // Riwayat lamaran menampilkan sisa butir.
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()
            ->assertSee('Silahkan isi seluruh butir sebelum Anda melaksanakan kredensial.')
            ->assertSee('Tinggal 1 dari 2 butir yang perlu diisi');

        // Pendidikan diketik dokter: tersimpan di draf, tahun tidak masuk akal ditolak, wajib saat tanda tangan.
        $this->actingAs($user)->get(route('dokter.rkk'))->assertSee('Universitas Ketikan')
            ->assertSee('Pendidikan Spesialis')->assertSee('data spesialistik pada formulir RKK');
        $kirim([11 => 1, 12 => 3], 'draf', $sidik, ['tahun_lulus' => '3000'])->assertSessionHasErrors('tahun_lulus');
        $kirim([11 => 1, 12 => 3], 'selesai', $sidik, [])->assertSessionHasErrors('rkk');
        $this->assertSame('draf', $rkk->fresh()->status);

        // Belum penuh = tidak bisa tanda tangan.
        $kirim([11 => 1], 'selesai', $sidik)->assertSessionHasErrors('rkk');

        // Master berubah sesudah halaman dibuka: ditolak, isian tetap tersimpan.
        DB::connection('doctor')->table('rkk_template_items')->where('id', 12)->update(['nama' => 'Asma bronkial berat']);
        $kirim([11 => 1, 12 => 3], 'selesai', $sidik)->assertSessionHasErrors('rkk');
        $this->assertSame('draf', $rkk->fresh()->status);

        $kirim([11 => 1, 12 => 3], 'selesai', RkkMaster::sidik(RkkMaster::butir(7)))->assertSessionHasNoErrors();
        $rkk->refresh();
        $this->assertSame('diajukan', $rkk->status);
        $this->assertSame([[1, null], [3, null]], $rkk->items->map(fn ($i) => [$i->permintaan, $i->telaah])->all()); // telaah kosong sampai ditelaah
        $this->assertSame('A. Alergi', $rkk->items->first()->kelompok); // huruf otomatis ikut dibekukan
        $this->assertSame('Universitas Ketikan', $rkk->kepala['universitas']); // dari ketikan, bukan riwayat lamaran
        $this->assertSame('Penyakit Dalam', $rkk->kepala['spesialis']);
        $this->assertSame('Budi, Sp.PD', $rkk->kepala['nama']);
        $this->assertSame($rkk->hashIsi(), $rkk->dokter_hash);

        // Snapshot tidak ikut berubah, dan isian terkunci. Telaah tidak ditampilkan.
        DB::connection('doctor')->table('rkk_template_items')->delete();
        $this->actingAs($user)->get(route('dokter.rkk'))->assertOk()->assertSee('Asma bronkial berat')
            ->assertSee('http://hris.uji/verifikasi/'.$rkk->dokter_kode.'/qr.png', false)->assertDontSee('Simpan draf');
        $kirim([11 => 2, 12 => 2], 'draf', 'x')->assertForbidden();
    }

    /**
     * Spesialisasi dipilih dari master HRIS (disimpan ID + nama), yang di luar daftar diketik lewat "Lainnya", dan form
     * tidak gagal bila tabelnya tidak terbaca.
     */
    public function test_form_lamaran_memilih_spesialisasi(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->boolean('is_active')->default(true);
            $t->boolean('is_hospital')->default(true);
            $t->boolean('dokter_umum_open')->default(false);
            $t->string('logo_path')->nullable();
        });
        // Master tidak terbaca: formulir tetap tampil dengan pilihan "Lainnya".
        $this->get(route('dokter.lamar', ['jenis' => 'spesialis']))->assertOk()->assertSee('name="specialty_id"', false)
            ->assertSee('Lainnya (tidak ada di daftar)')->assertDontSee('Poli / unit yang diminati')->assertDontSee('Spesialisasi utama');

        Schema::connection('doctor')->create('specialties', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('status');
        });
        DB::connection('doctor')->table('specialties')->insert([
            ['id' => 5, 'nama' => 'Penyakit Dalam', 'status' => 'aktif'], ['id' => 6, 'nama' => 'Spesialis Lama', 'status' => 'nonaktif'],
        ]);
        $this->get(route('dokter.lamar', ['jenis' => 'spesialis']))->assertOk()
            ->assertSee('<option value="5" >Penyakit Dalam</option>', false)->assertDontSee('Spesialis Lama')
            // Rumah sakit dipilih dulu (nomor 1), spesialisasi terkunci sampai itu (nomor 2).
            ->assertSeeInOrder(['1. Rumah sakit tujuan', '2. Spesialisasi', 'Pilih rumah sakit tujuan dulu'])
            // Yang wajib ditandai bintang disusul "wajib diisi"; yang boleh kosong ditandai opsional (tanpa kartu ringkasan).
            ->assertSee('wajib diisi', false)->assertSee('(opsional)', false)->assertDontSee('Yang perlu disiapkan');

        // Kirim lamaran: semua isian wajib diisi dari definisi form.
        \Illuminate\Support\Facades\Storage::fake('local');
        $company = Company::forceCreate(['name' => 'RS Uji']);
        $isian = ['jenis' => 'spesialis', 'company_id' => $company->id, 'nik' => '6371000000000001', 'dokter_province' => 'KALSEL', 'dokter_city' => 'Banjarbaru',
            'pas_foto' => \Illuminate\Http\UploadedFile::fake()->image('foto.jpg')];
        foreach (\App\Support\DokterForm::sections() as [, , $fields]) {
            foreach ($fields as $fl) {
                if ($fl['req'] && $fl['name'] !== 'nik') {
                    $isian[$fl['name']] = match ($fl['type']) {
                        'file' => \Illuminate\Http\UploadedFile::fake()->create($fl['name'].'.pdf', 10, 'application/pdf'),
                        'date' => '2020-01-01', 'email' => 'uji@example.test', 'select' => $fl['opts'][0], default => 'Uji',
                    };
                }
            }
        }
        foreach (\App\Support\DokterForm::repeaters() as [$key, , , $cols, $wajib]) {
            if ($key === 'pendidikan') {
                $isian[$key] = [collect($cols)->mapWithKeys(fn ($c) => [$c[0] => ($c[2] ?? 'text') === 'number' ? 2020 : 'Uji'])->all()];
            }
        }
        $kirim = function (array $spesialis) use ($isian) {
            DoctorApplication::query()->delete();
            $user = User::factory()->create(['account_type' => 'dokter']);

            return $this->actingAs($user)->post(route('dokter.kirim'), $isian + $spesialis);
        };

        $kirim(['specialty_id' => 6])->assertSessionHasErrors('specialty_id'); // nonaktif / di luar daftar
        $kirim(['specialty_id' => 'lainnya'])->assertSessionHasErrors('spesialisasi_lain');

        $kirim(['specialty_id' => 5])->assertSessionHasNoErrors();
        $data = DoctorApplication::sole()->data;
        $this->assertSame([5, 'Penyakit Dalam'], [$data['specialty_id'], $data['spesialisasi']]);

        $kirim(['specialty_id' => 'lainnya', 'spesialisasi_lain' => 'Kedokteran Nuklir'])->assertSessionHasNoErrors();
        $data = DoctorApplication::sole()->data;
        $this->assertSame([null, 'Kedokteran Nuklir'], [$data['specialty_id'], $data['spesialisasi']]);

        // Satu akun boleh melamar berkali-kali, tetapi hanya satu lamaran berjalan di seluruh rumah sakit.
        DoctorApplication::query()->delete();
        $lain = Company::forceCreate(['name' => 'RS Lain']);
        $user = User::factory()->create(['account_type' => 'dokter']);
        $lamar = fn (Company $rs) => $this->actingAs($user)->post(route('dokter.kirim'), array_merge($isian, ['company_id' => $rs->id, 'specialty_id' => 5]));

        $lamar($company)->assertSessionHasNoErrors();
        $pertama = DoctorApplication::sole();
        $lamar($company)->assertSessionHasErrors('company_id');
        $lamar($lain)->assertSessionHasErrors('company_id')->assertRedirect(route('dokter.riwayat'));
        $this->actingAs($user)->get(route('dokter.lamar', ['jenis' => 'spesialis']))->assertRedirect(route('dokter.riwayat'));
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertDontSee('Lamar Lagi');

        $pertama->forceFill(['status' => 'ditolak'])->save(); // ditutup: boleh melamar lagi
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('Lamar Lagi');
        $lamar($lain)->assertSessionHasNoErrors();
        $this->assertSame(2, DoctorApplication::count());

        // Riwayat menampilkan semuanya; yang dibuka & diubah mengikuti ?lamaran=, tanpa itu yang terbaru.
        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('RS Lain')->assertSee('Tidak Dilanjutkan');
        $kedua = DoctorApplication::where('company_id', $lain->id)->sole();
        $this->actingAs($user)->post(route('dokter.dokumen', ['d_cv', 'lamaran' => $kedua->id]), ['berkas' => \Illuminate\Http\UploadedFile::fake()->create('cv-kedua.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $this->assertSame('cv-kedua.pdf', $kedua->fresh()->files['d_cv']['name']);
        $this->actingAs($user)->post(route('dokter.dokumen', ['d_cv', 'lamaran' => $pertama->id]), [])->assertForbidden(); // sudah ditutup
        $orangLain = User::factory()->create(['account_type' => 'dokter']);
        $this->actingAs($orangLain)->get(route('dokter.riwayat', ['lamaran' => $kedua->id]))->assertNotFound();
    }

    /** Rumus hash harus sama dengan HRIS (tests/Feature/Dokter/DoctorRkkTest.php memakai nilai yang sama). */
    public function test_rumus_hash_sama_dengan_hris(): void
    {
        Schema::disableForeignKeyConstraints();
        $rkk = DoctorApplicationRkk::forceCreate(['doctor_application_id' => 5, 'versi' => 1, 'status' => 'diajukan', 'rkk_template_id' => 1]);
        $rkk->items()->create(['rkk_template_item_id' => 1, 'urutan' => 1, 'kelompok' => 'Umum', 'nama' => 'Anamnesis', 'permintaan' => 1, 'telaah' => 2]);

        $this->assertSame(hash('sha256', '[5,1,[[1,"Umum","Anamnesis",1]]]'), $rkk->hashIsi());
    }
}
