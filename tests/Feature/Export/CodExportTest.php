<?php

namespace Tests\Feature\Export;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Single-card PDF and Word exports (spec §5.3, architecture §10).
 */
class CodExportTest extends TestCase
{
    use RefreshDatabase;

    private function cod(): Cod
    {
        return Cod::factory()->create();
    }

    public function test_an_inspector_downloads_the_card_as_pdf(): void
    {
        $cod = $this->cod();

        $response = $this->actingAs(User::factory()->inspector()->create())
            ->get(route('cods.export.pdf', $cod));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString($cod->number, (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertSame(1, AuditLog::query()->where('action', 'cod.exported.pdf')->count());
    }

    public function test_an_admin_downloads_the_card_as_word(): void
    {
        $cod = $this->cod();

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('cods.export.docx', $cod));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringContainsString($cod->number, (string) $response->headers->get('content-disposition'));
        // A .docx is a zip archive: PK header.
        $this->assertStringStartsWith('PK', (string) $response->getContent());
        $this->assertSame(1, AuditLog::query()->where('action', 'cod.exported.docx')->count());
    }

    public function test_an_arabic_card_still_renders_in_both_formats(): void
    {
        $cod = $this->cod();
        $arabicAdmin = User::factory()->admin()->create(['locale' => 'ar']);

        $pdf = $this->actingAs($arabicAdmin)->get(route('cods.export.pdf', $cod));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $docx = $this->actingAs($arabicAdmin)->get(route('cods.export.docx', $cod));
        $docx->assertOk();
        $this->assertStringStartsWith('PK', (string) $docx->getContent());
    }

    public function test_a_plain_user_cannot_export_the_card(): void
    {
        $cod = $this->cod();
        $owner = User::factory()->create();
        $cod->forceFill(['initiator_id' => $owner->getKey()])->save();

        $this->actingAs($owner)->get(route('cods.export.pdf', $cod))->assertForbidden();
        $this->actingAs($owner)->get(route('cods.export.docx', $cod))->assertForbidden();

        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'cod.exported.%')->count());
    }

    public function test_a_guest_is_redirected_to_the_login_page(): void
    {
        $cod = $this->cod();

        $this->get(route('cods.export.pdf', $cod))->assertRedirect(route('login'));
        $this->get(route('cods.export.docx', $cod))->assertRedirect(route('login'));
    }
}
