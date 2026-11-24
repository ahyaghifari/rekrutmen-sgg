<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobOpening;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** DB_CONNECTION=mysql DB_DATABASE=rekrutmen_test php artisan test --filter=LamaranUploadTest */
class LamaranUploadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_form_copies_picked_files_to_memory_and_keeps_draft_until_sent(): void
    {
        $co = Company::create(['name' => 'PT Uji ' . Str::random(4), 'hris_code' => strtoupper(Str::random(5))]);
        $opening = JobOpening::create(['id' => (string) Str::ulid(), 'company_id' => $co->id, 'company_name' => $co->name, 'title' => 'Perawat', 'quota' => 1, 'is_active' => true]);

        $html = $this->actingAs(User::factory()->create())->get(route('lamaran.create', $opening))->assertOk()->getContent();

        $this->assertStringContainsString('function pickFile(', $html);
        $this->assertStringContainsString('arrayBuffer()', $html);
        // Draf tidak dihapus sebelum form dikirim (kalau browser gagal mengirim, isian harus tetap ada).
        $this->assertDoesNotMatchRegularExpression("/clearDraft\(\);\s*document\.getElementById\('lamaran-form'\)\.submit/", $html);
    }

    public function test_draft_is_cleared_only_after_application_was_sent(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertDontSee('lamaran-draft-', false);

        $this->withSession(['lamaran_sent' => '01JOB'])->get(route('dashboard'))
            ->assertSee("localStorage.removeItem('lamaran-draft-' + \"01JOB\")", false);
    }
}
