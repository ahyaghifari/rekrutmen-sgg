<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tes online dokter umum: memakai mesin kuis yang sudah ada, hasilnya milik lamaran dokter. */
    public function up(): void
    {
        // Kuis khusus dokter umum (satu `bidang`, satu `disc`).
        Schema::table('quizzes', fn (Blueprint $t) => $t->boolean('dokter_umum')->default(false));
        // Bobot domain dalam persen untuk nilai akhir.
        Schema::table('quiz_sections', fn (Blueprint $t) => $t->unsignedTinyInteger('bobot')->nullable());
        // Alasan kunci / panduan nilai esai: hanya untuk penilai, tidak pernah tampil ke peserta.
        Schema::table('quiz_questions', fn (Blueprint $t) => $t->text('pembahasan')->nullable());

        Schema::table('quiz_attempts', function (Blueprint $t) {
            $t->char('job_application_id', 26)->nullable()->change();
            $t->foreignId('doctor_application_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unique(['doctor_application_id', 'quiz_id']);
        });

        Schema::table('quiz_answers', function (Blueprint $t) {
            $t->text('selected_option')->nullable()->change(); // jawaban esai
            $t->decimal('nilai', 2, 1)->nullable(); // nilai esai: 0, 0.5, 1
        });

        Schema::table('doctor_applications', function (Blueprint $t) {
            $t->json('seleksi')->nullable(); // Bagian 1: [{id, g, l, v}]
            $t->timestamp('tes_mulai_at')->nullable();
            $t->timestamp('tes_deadline_at')->nullable(); // satu timer untuk kompetensi + DISC
            $t->timestamp('tes_selesai_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('doctor_applications', fn (Blueprint $t) => $t->dropColumn(['seleksi', 'tes_mulai_at', 'tes_deadline_at', 'tes_selesai_at']));
        Schema::table('quiz_answers', fn (Blueprint $t) => $t->dropColumn('nilai'));
        Schema::table('quiz_attempts', function (Blueprint $t) {
            $t->dropForeign(['doctor_application_id']);
            $t->dropUnique(['doctor_application_id', 'quiz_id']);
            $t->dropColumn('doctor_application_id');
        });
        Schema::table('quiz_questions', fn (Blueprint $t) => $t->dropColumn('pembahasan'));
        Schema::table('quiz_sections', fn (Blueprint $t) => $t->dropColumn('bobot'));
        Schema::table('quizzes', fn (Blueprint $t) => $t->dropColumn('dokter_umum'));
    }
};
