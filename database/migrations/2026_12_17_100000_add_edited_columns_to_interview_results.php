<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jejak pengubah penilaian wawancara: yang terakhir mengubah (HR), sama bentuknya dengan deleted_by.
        Schema::table('interview_results', function (Blueprint $table) {
            if (! Schema::hasColumn('interview_results', 'edited_by')) {
                $table->string('edited_by', 26)->nullable(); // ULID user HRIS yang terakhir mengubah
                $table->timestamp('edited_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('interview_results', function (Blueprint $table) {
            $table->dropColumn(['edited_by', 'edited_at']);
        });
    }
};
