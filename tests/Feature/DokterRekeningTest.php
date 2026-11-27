<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DoctorApplication;
use App\Models\User;
use App\Support\DokterForm;
use Illuminate\Database\Schema\Blueprint;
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
        Schema::create('doctor_applications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('jenis');
            $t->unsignedBigInteger('company_id');
            $t->string('unit_minat')->nullable();
            $t->string('status');
            $t->json('data');
            $t->json('files')->nullable();
            $t->timestamps();
        });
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

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertDontSee('Halaman depan buku rekening');
        $this->actingAs($user)->post(route('dokter.rekening'), $isi)->assertForbidden();
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_npwp'))->assertNotFound();

        $app->update(['status' => 'pemberkasan']);

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('Halaman depan buku rekening')->assertSee('Nama bank');
        $this->actingAs($user)->post(route('dokter.rekening'), $isi)->assertSessionHasNoErrors();
        $this->assertSame('Bank Uji', $app->fresh()->data['nama_bank']);
        $this->assertSame('Uji', $app->fresh()->data['nama']); // data lamaran lain tidak hilang

        // Selesai: hanya bisa dilihat.
        $app->update(['status' => 'selesai']);

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('data tidak bisa diubah');
        $this->actingAs($user)->post(route('dokter.rekening'), $isi)->assertForbidden();
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_npwp'))->assertForbidden();

        // Tidak dilanjutkan: status terbaca jelas dan unggahan ditolak.
        $app->update(['status' => 'ditolak']);

        $this->actingAs($user)->get(route('dokter.riwayat'))->assertOk()->assertSee('Tidak Dilanjutkan')->assertDontSee('setelah Anda dinyatakan lulus kredensial');
        $this->actingAs($user)->post(route('dokter.dokumen', 'd_cv'))->assertForbidden();
    }
}
