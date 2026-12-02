<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catatan untuk kandidat saat jadwal onboarding ditetapkan (mis. pakaian, kepada siapa harus bertemu).
     * Diisi recruiter di HRIS; tampil di dashboard kandidat dan di bawah pesan email undangan onboarding.
     */
    public function up(): void
    {
        // Aman dijalankan ulang: dilewati bila kolom sudah ada (mis. dipasang manual di server).
        if (Schema::hasColumn('job_applications', 'onboarding_notes')) {
            return;
        }

        Schema::table('job_applications', function (Blueprint $table) {
            $table->text('onboarding_notes')->nullable()->after('onboarding_time');
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn('onboarding_notes');
        });
    }
};
