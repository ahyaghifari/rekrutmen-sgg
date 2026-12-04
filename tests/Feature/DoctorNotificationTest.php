<?php

namespace Tests\Feature;

use App\Mail\DoctorNotificationMail;
use App\Models\Company;
use App\Models\DoctorApplication;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Endpoint email pelamar dokter (dipanggil HRIS): butuh token, terkirim ke email akun, isi tampil. */
class DoctorNotificationTest extends TestCase
{
    /** Tabel minimal dibuat manual: sebagian migrasi project memakai sintaks MySQL. */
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
            $t->string('status');
            $t->json('data');
            $t->json('files')->nullable();
            $t->timestamps();
        });
    }

    public function test_hris_mengirim_email_ke_pelamar_dokter(): void
    {
        config(['services.hris.api_token' => 'rahasia']);
        $user = User::factory()->create(['account_type' => 'dokter']);
        $app = DoctorApplication::create(['user_id' => $user->id, 'jenis' => 'umum', 'company_id' => Company::forceCreate(['name' => 'RS Uji'])->id, 'status' => 'ditinjau', 'data' => []]);
        $kirim = ['doctor_application_id' => $app->id, 'subject' => 'Jadwal Wawancara - RS Uji', 'body' => "Yth. dr. Uji,\n\nTempat : Aula"];

        $this->postJson('/api/integrations/hris/doctor-notifications', $kirim)->assertUnauthorized();

        Mail::fake();
        $this->withToken('rahasia')->postJson('/api/integrations/hris/doctor-notifications', $kirim)->assertOk();
        Mail::assertQueued(DoctorNotificationMail::class, fn ($m) => $m->hasTo($user->email));

        (new DoctorNotificationMail($kirim['subject'], $kirim['body']))->assertSeeInHtml('Tempat : Aula')->assertSeeInHtml('Buka Riwayat Lamaran')->assertSeeInText('Tempat : Aula');
    }
}
