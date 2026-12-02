<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Wawancara lamaran dokter (fase 1: dokter umum). Tanpa tabel baru: memakai master aspek & hasil penilaian
 * wawancara karyawan, ditambah penanda dokter. Skala dokter 1-10, diisi lewat link khusus per rumah sakit.
 * Dibaca & ditulis oleh HRIS (panel Dokter dan /wawancara-dokter/{token}).
 */
return new class extends Migration
{
    /** [kelompok, aspek, uraian] — disalin dari kriteria penilaian wawancara dokter. */
    private const ASPEK = [
        ['Pribadi', 'Penampilan fisik', 'Badan sehat dan tegak – pakaian bersih dan rapih – wajah segar dan bersemangat'],
        ['Pribadi', 'Sopan Santun', 'Menyapa dengan baik – posisi duduk baik – mata ke arah pewawancara – penuh perhatian'],
        ['Pribadi', 'Prestasi akademik', 'IPK – kegiatan akademik – prestasi – pengalaman organisasi – sertifikat pelatihan'],
        ['Pribadi', 'Kepercayaan diri', 'Tidak gugup, tenang, tidak ragu, menunjukkan keyakinan diri'],
        ['Pribadi', 'Kemampuan komunikasi', 'Kemampuan memahami pertanyaan baik – menyampaikan jawaban dengan baik'],
        ['Pribadi', 'Stabilitas emosi', 'Tidak mudah cemas – tidak mudah panik – dapat menyesuaikan dengan situasi wawancara'],
        ['Pribadi', 'Kesehatan', 'Pernah/sedang menderita penyakit kronis / bawaan – kemampuan jaga max dalam 1 hari'],
        ['Kemampuan', 'Komitmen kerja', 'Rencana sekolah/CPNS/PPPK – masuk tim managerial RS – E-RM'],
        ['Kemampuan', 'Kerjasama tim di RS', 'Tugas perawat di RS – tugas dokter jaga IRNA di RS – contoh kasus yg perlu kerjasama tim (Code Blue)'],
        ['Kemampuan', 'Mobilitas', 'SIP terpakai – jadwal praktik lain – aplusan tempat lain – penugasan lain dari RS'],
        ['Kemampuan', 'Pemahaman dunia kesehatan', 'BPJS Kesehatan – BPJS Ketenagakerjaan – Jasa Raharja – Kode ICD X'],
        ['Kemampuan', 'Pemahaman tindakan dasar', 'Step melakukan tindakan dasar IGD (retensi urin kateter, luka terbuka hecting, tampon anterior epistaksis)'],
    ];

    /** Aman dijalankan ulang: kolom/indeks yang sudah ada (mis. dipasang manual di server) dilewati. */
    public function up(): void
    {
        Schema::table('interview_form_aspects', function (Blueprint $table) {
            if (! Schema::hasColumn('interview_form_aspects', 'is_dokter')) {
                $table->boolean('is_dokter')->default(false);
            }
            if (! Schema::hasColumn('interview_form_aspects', 'kelompok')) {
                $table->string('kelompok', 50)->nullable();
            }
        });

        Schema::table('interview_results', function (Blueprint $table) {
            // Penilaian dokter tidak punya undangan sesi: tepat satu dari dua kolom ini yang terisi.
            $table->char('interview_invitee_id', 26)->nullable()->change();
            if (! Schema::hasColumn('interview_results', 'doctor_application_id')) {
                $table->foreignId('doctor_application_id')->nullable()->constrained()->cascadeOnDelete();
            }
            // Batas lama 9,99 — rata-rata 10 tidak muat.
            $table->decimal('average_score', 4, 2)->default(0)->change();
        });

        // Kolom penilai link publik; sebagian database sudah punya (dibuat manual), jadi dicek dulu.
        if (! Schema::hasColumn('interview_results', 'interviewer_title')) {
            Schema::table('interview_results', fn (Blueprint $table) => $table->string('interviewer_title', 150)->nullable());
        }
        if (! Schema::hasColumn('interview_results', 'via_public_link')) {
            Schema::table('interview_results', fn (Blueprint $table) => $table->boolean('via_public_link')->default(false));
        }

        Schema::table('companies', function (Blueprint $table) {
            // Link /wawancara-dokter/{token}: satu per rumah sakit, kuota dihitung per penilaian tersimpan.
            if (! Schema::hasColumn('companies', 'doctor_interview_token')) {
                $table->string('doctor_interview_token', 80)->nullable()->unique();
            } elseif (! Schema::hasIndex('companies', 'companies_doctor_interview_token_unique')) {
                $table->unique('doctor_interview_token');
            }
            if (! Schema::hasColumn('companies', 'doctor_interview_uses')) {
                $table->unsignedSmallInteger('doctor_interview_uses')->default(0);
            }
        });

        Schema::table('doctor_applications', function (Blueprint $table) {
            $baru = fn (string $kolom) => ! Schema::hasColumn('doctor_applications', $kolom);

            $baru('wawancara_tanggal') && $table->date('wawancara_tanggal')->nullable();
            $baru('wawancara_jam') && $table->time('wawancara_jam')->nullable();
            $baru('wawancara_tempat') && $table->string('wawancara_tempat', 200)->nullable();
            $baru('wawancara_hasil') && $table->string('wawancara_hasil', 20)->nullable(); // lulus | tidak_lulus
            $baru('wawancara_catatan') && $table->text('wawancara_catatan')->nullable();
            $baru('wawancara_hasil_at') && $table->timestamp('wawancara_hasil_at')->nullable();
            $baru('wawancara_hasil_by') && $table->string('wawancara_hasil_by', 26)->nullable(); // users.id HRIS
        });

        $this->isiAspekDokter();
    }

    /** 12 aspek default untuk tiap perusahaan yang ditandai rumah sakit (dilewati bila perusahaan itu sudah punya aspek dokter). */
    private function isiAspekDokter(): void
    {
        foreach (DB::table('companies')->where('is_hospital', true)->pluck('id') as $companyId) {
            if (DB::table('interview_form_aspects')->where('company_id', $companyId)->where('is_dokter', true)->exists()) {
                continue;
            }

            $urut = (int) DB::table('interview_form_aspects')->where('company_id', $companyId)->max('sort_order');

            DB::table('interview_form_aspects')->insert(array_map(function (array $a) use ($companyId, &$urut) {
                return [
                    'id' => strtolower((string) Str::ulid()),
                    'company_id' => $companyId,
                    'is_dokter' => true,
                    'kelompok' => $a[0],
                    'name' => $a[1],
                    'description' => $a[2],
                    'sort_order' => ++$urut,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }, self::ASPEK));
        }
    }

    public function down(): void
    {
        DB::table('interview_results')->whereNotNull('doctor_application_id')->delete();
        DB::table('interview_form_aspects')->where('is_dokter', true)->delete();

        Schema::table('doctor_applications', function (Blueprint $table) {
            $table->dropColumn([
                'wawancara_tanggal', 'wawancara_jam', 'wawancara_tempat', 'wawancara_hasil',
                'wawancara_catatan', 'wawancara_hasil_at', 'wawancara_hasil_by',
            ]);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['doctor_interview_token']);
            $table->dropColumn(['doctor_interview_token', 'doctor_interview_uses']);
        });

        // interviewer_title & via_public_link dibiarkan: mungkin sudah ada sebelum migrasi ini.
        Schema::table('interview_results', function (Blueprint $table) {
            $table->dropConstrainedForeignId('doctor_application_id');
            $table->char('interview_invitee_id', 26)->nullable(false)->change();
            $table->decimal('average_score', 3, 2)->default(0)->change();
        });

        Schema::table('interview_form_aspects', fn (Blueprint $table) => $table->dropColumn(['is_dokter', 'kelompok']));
    }
};
