<?php

namespace Tests\Feature\Cod;

use App\Http\Requests\StoreCodInternalAttachmentRequest;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodAttachment;
use App\Models\CodDepartmentLink;
use App\Models\CodInternalAttachment;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * Internal COD attachments (tickets #01-#04): only admins / HSE inspectors
 * may add, list (COD detail), download or delete; every add/delete is
 * audited and the audit trail survives file and COD deletion.
 */
class CodInternalAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Storage::fake('public');
    }

    public function test_inspector_and_admin_can_add_each_allowed_type_and_see_each_others_file(): void
    {
        $inspector = User::factory()->inspector()->create();
        $admin = User::factory()->admin()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create();

        $files = [
            $this->pdf('rapport.pdf'),
            $this->office('note.docx', 'docx'),
            $this->office('tableur.xlsx', 'xlsx'),
            UploadedFile::fake()->image('capture.png', 12, 12),
            UploadedFile::fake()->image('photo.jpg', 12, 12),
            UploadedFile::fake()->image('photo2.jpeg', 12, 12),
        ];

        foreach ($files as $index => $file) {
            $actor = $index % 2 === 0 ? $inspector : $admin;

            $this->actingAs($actor)
                ->from(route('cods.show', $cod))
                ->post(route('cods.internal-attachments.store', $cod), ['file' => $file])
                ->assertRedirect(route('cods.show', $cod))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }

        $attachments = $cod->internalAttachments()->get();
        $this->assertCount(6, $attachments);
        $this->assertSame(
            ['rapport.pdf', 'note.docx', 'tableur.xlsx', 'capture.png', 'photo.jpg', 'photo2.jpeg'],
            $attachments->pluck('original_name')->all()
        );

        // Canonical jpegs are stored as jpg; pdf/docx keep theirs.
        $this->assertSame('jpg', $attachments[4]->extension);
        $this->assertSame('jpg', $attachments[5]->extension);
        $this->assertStringEndsWith('.jpg', $attachments[5]->stored_name);

        foreach ($attachments as $attachment) {
            $this->assertSame('private', $attachment->disk);
            $this->assertStringStartsWith('cods/'.$cod->getKey().'/internal/', $attachment->path);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.(pdf|docx|xlsx|png|jpg)$/', $attachment->stored_name);
            $this->assertNotSame($attachment->original_name, $attachment->stored_name);
            Storage::disk('private')->assertExists($attachment->path);
            Storage::disk('public')->assertMissing($attachment->path);
        }

        // Exactly one audit row per add, auditable = Cod, actor = uploader.
        $audits = AuditLog::query()->where('action', 'cod.internal_attachment.added')
            ->where('auditable_id', $cod->getKey())->orderBy('id')->get();
        $this->assertCount(6, $audits);
        $this->assertSame('rapport.pdf', $audits[0]->new_values['original_name']);
        $this->assertSame($inspector->getKey(), $audits[0]->actor_user_id);
        $this->assertSame($cod->number, $audits[0]->new_values['number']);

        // The privileged detail view receives the list + per-file added dates.
        $this->actingAs($inspector)->get(route('cods.show', $cod))
            ->assertOk()
            ->assertViewHas('internalAttachments', fn ($value) => $value !== null && count($value) === 6)
            ->assertViewHas('internalAttachmentAddedAt', fn ($value) => is_array($value)
                && count($value) === 6
                && isset($value[$attachments[0]->getKey()])
                && $value[$attachments[0]->getKey()]->equalTo($audits[0]->created_at))
            ->assertViewHas('internalAttachmentUploadedBy', fn ($value) => is_array($value)
                && count($value) === 6
                && ($value[$attachments[0]->getKey()] ?? null) === $inspector->display_name
                && ($value[$attachments[1]->getKey()] ?? null) === $admin->display_name)
            ->assertViewHas('canAddInternalAttachment', true);
    }

    public function test_add_succeeds_at_every_status_and_second_files_and_large_fake_are_accepted(): void
    {
        $inspector = User::factory()->inspector()->create();

        foreach ([CodStatus::CODE_LANCE, CodStatus::CODE_EN_COURS, CodStatus::CODE_AFFECTEE, CodStatus::CODE_CLOTUREE, CodStatus::CODE_ANNULEE] as $code) {
            $cod = Cod::factory()->status($code)->create();

            $this->actingAs($inspector)
                ->post(route('cods.internal-attachments.store', $cod), ['file' => $this->pdf('a.pdf')])
                ->assertSessionHasNoErrors();
            $this->assertSame(1, $cod->internalAttachments()->count(), "status {$code}");
        }

        // No count cap and no application size rule (fake reports >20 MB).
        $cod = Cod::factory()->create();
        foreach (range(1, 3) as $n) {
            $big = $this->pdf("big{$n}.pdf")->size(21504);
            $this->actingAs($inspector)
                ->post(route('cods.internal-attachments.store', $cod), ['file' => $big])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(3, $cod->internalAttachments()->count());

        $rules = array_map(
            fn ($rule) => is_string($rule) ? $rule : 'closure',
            (new StoreCodInternalAttachmentRequest)->rules()['file'] ?? []
        );
        $this->assertFalse(
            collect($rules)->contains(fn (string $rule) => str_starts_with($rule, 'max:')),
            'the internal-file request must carry no max size rule'
        );
    }

    public function test_invalid_files_are_rejected_with_the_trilingual_key_and_attach_nothing(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $invalid = [
            UploadedFile::fake()->createWithContent('evil.exe', 'MZ-plain-text'),
            UploadedFile::fake()->createWithContent('archive.zip', 'PK-not-a-zip'),
            UploadedFile::fake()->createWithContent('notes.txt', 'hello'),
            UploadedFile::fake()->createWithContent('anim.gif', 'GIF89a'),
            UploadedFile::fake()->createWithContent('sans-extension', '%PDF-1.4 fake'),
            $this->pdf('evil.php.pdf'),
            $this->pdf('evil.pdf.php'),
            // PDF bytes named .png: extension/MIME mismatch.
            $this->pdf('deguise.png'),
            // Text bytes named .pdf.
            UploadedFile::fake()->createWithContent('faux.pdf', 'not a pdf at all'),
        ];

        foreach ($invalid as $file) {
            $this->actingAs($inspector)
                ->from(route('cods.show', $cod))
                ->post(route('cods.internal-attachments.store', $cod), ['file' => $file])
                ->assertRedirect(route('cods.show', $cod))
                ->assertSessionHasErrors(['file' => __('cod.messages.internal_attachment_invalid')]);
        }

        // Missing file field entirely.
        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.internal-attachments.store', $cod), [])
            ->assertSessionHasErrors(['file' => __('cod.messages.internal_attachment_invalid')]);

        $this->assertSame(0, CodInternalAttachment::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'cod.internal_attachment.added')->count());
    }

    public function test_the_invalid_key_exists_in_fr_en_and_ar(): void
    {
        foreach (['fr', 'en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $message = __('cod.messages.internal_attachment_invalid');
            $this->assertNotSame('cod.messages.internal_attachment_invalid', $message, $locale);
            $this->assertStringContainsString($locale === 'ar' ? 'PDF' : 'PDF', $message);
        }
    }

    public function test_plain_user_and_plain_creator_cannot_add_download_or_delete_and_see_no_data(): void
    {
        $creator = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['initiator_id' => $creator->getKey()]);
        $attachment = $this->makeInternal($cod, $inspector, 'secret-interne.pdf');
        $download = route('cods.internal-attachments.download', [$cod, $attachment]);
        $destroy = route('cods.internal-attachments.destroy', [$cod, $attachment]);

        foreach ([$creator, User::factory()->create()] as $plain) {
            $this->actingAs($plain)
                ->post(route('cods.internal-attachments.store', $cod), ['file' => $this->pdf('x.pdf')])
                ->assertForbidden();
            $this->actingAs($plain)->get($download)->assertForbidden()->assertDontSee('secret-interne');
            $this->actingAs($plain)->delete($destroy)->assertForbidden();

        }

        // No section data is even loaded for the plain-user creator, who is
        // the only plain user allowed to open the COD at all (view policy).
        $this->actingAs($creator)->get(route('cods.show', $cod))
            ->assertOk()
            ->assertViewHas('internalAttachments', null)
            ->assertViewHas('internalAttachmentAddedAt', null)
            ->assertViewHas('internalAttachmentUploadedBy', null)
            ->assertViewHas('canAddInternalAttachment', false)
            ->assertDontSee('secret-interne.pdf');

        $this->assertSame(1, CodInternalAttachment::query()->count());
        Storage::disk('private')->assertExists($attachment->path);
        $this->assertSame(0, AuditLog::query()->whereAction('cod.internal_attachment.deleted')->count());

        // The inspector-creator edge case: role wins over creator identity.
        $cod2 = Cod::factory()->create(['initiator_id' => $inspector->getKey()]);
        $att2 = $this->makeInternal($cod2, $inspector, 'aussi-createur.pdf');
        $this->actingAs($inspector)->get(route('cods.internal-attachments.download', [$cod2, $att2]))->assertOk();
    }

    public function test_added_at_map_falls_back_to_original_name_for_legacy_payload_without_attachment_id(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();
        $legacy = $this->makeInternal($cod, $inspector, 'legacy.pdf');
        $orphan = $this->makeInternal($cod, $inspector, 'sans-audit.pdf');

        // Legacy 'added' payload: no internal_attachment_id, name only.
        $audit = AuditLog::create([
            'actor_user_id' => $inspector->getKey(),
            'actor_name' => $inspector->display_name,
            'action' => 'cod.internal_attachment.added',
            'auditable_type' => Cod::class,
            'auditable_id' => $cod->getKey(),
            'old_values' => null,
            'new_values' => ['number' => $cod->number, 'original_name' => 'legacy.pdf'],
        ]);

        $this->actingAs($inspector)->get(route('cods.show', $cod))
            ->assertOk()
            ->assertViewHas('internalAttachmentAddedAt', fn ($value) => is_array($value)
                && isset($value[$legacy->getKey()])
                && $value[$legacy->getKey()]->equalTo($audit->created_at)
                && array_key_exists($orphan->getKey(), $value)
                && $value[$orphan->getKey()] === null);
    }

    public function test_guest_is_redirected_to_login_for_add_download_and_delete(): void
    {
        $cod = Cod::factory()->create();
        $attachment = $this->makeInternal($cod, User::factory()->inspector()->create());

        $this->post(route('cods.internal-attachments.store', $cod), ['file' => $this->pdf('x.pdf')])
            ->assertRedirect(route('login'));
        $this->get(route('cods.internal-attachments.download', [$cod, $attachment]))
            ->assertRedirect(route('login'));
        $this->delete(route('cods.internal-attachments.destroy', [$cod, $attachment]))
            ->assertRedirect(route('login'));

        $this->assertSame(1, CodInternalAttachment::query()->count());
    }

    public function test_download_is_streamed_attachment_with_safe_headers_and_exact_bytes(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();
        $attachment = $this->makeInternal($cod, $inspector, 'preuve-2026.pdf');

        $response = $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$cod, $attachment]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private'); // Symfony normalises directive order

        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('preuve-2026.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.4-bytes', $response->streamedContent());
    }

    public function test_cross_cod_guess_and_unknown_ids_are_404(): void
    {
        $inspector = User::factory()->inspector()->create();
        $codA = Cod::factory()->create();
        $codB = Cod::factory()->create();
        $attachment = $this->makeInternal($codA, $inspector);

        $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$codB, $attachment]))->assertNotFound();
        $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$codA, 999999]))->assertNotFound();
        $this->actingAs($inspector)
            ->delete(route('cods.internal-attachments.destroy', [$codB, $attachment]))->assertNotFound();
        $this->actingAs($inspector)
            ->post(route('cods.internal-attachments.store', 999999), ['file' => $this->pdf('x.pdf')])->assertNotFound();

        $this->assertSame(1, CodInternalAttachment::query()->count());
    }

    public function test_inspector_and_admin_can_delete_either_roles_file_with_audit_surviving(): void
    {
        $inspector = User::factory()->inspector()->create();
        $admin = User::factory()->admin()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_ANNULEE)->create();
        $photoPath = 'cods/'.$cod->getKey().'/photo.jpg';
        CodAttachment::create([
            'cod_id' => $cod->getKey(), 'disk' => 'private', 'path' => $photoPath,
            'original_name' => 'photo.jpg', 'stored_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg', 'size_bytes' => 4, 'sort_order' => 0,
        ]);
        Storage::disk('private')->put($photoPath, 'photo');

        $byInspector = $this->makeInternal($cod, $inspector, 'par-inspecteur.pdf');
        $byAdmin = $this->makeInternal($cod, $admin, 'par-admin.pdf');
        $sibling = $this->makeInternal($cod, $inspector, 'frere.pdf');

        $this->actingAs($admin)
            ->from(route('cods.show', $cod))
            ->delete(route('cods.internal-attachments.destroy', [$cod, $byInspector]))
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHas('success');

        $this->actingAs($inspector)
            ->delete(route('cods.internal-attachments.destroy', [$cod, $byAdmin]))
            ->assertRedirect(route('cods.show', $cod));

        $this->assertNull(CodInternalAttachment::query()->find($byInspector->getKey()));
        $this->assertNull(CodInternalAttachment::query()->find($byAdmin->getKey()));
        Storage::disk('private')->assertMissing($byInspector->path);
        Storage::disk('private')->assertExists($sibling->path);
        // Photo and COD untouched.
        Storage::disk('private')->assertExists($photoPath);
        $this->assertNotNull($cod->fresh());

        // Undownloadable afterwards, including by an inspector.
        $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$cod, $byInspector]))->assertNotFound();

        $deleted = AuditLog::query()->where('action', 'cod.internal_attachment.deleted')
            ->where('auditable_id', $cod->getKey())->orderBy('id')->get();
        $this->assertCount(2, $deleted);
        $this->assertSame('par-inspecteur.pdf', $deleted[0]->old_values['original_name']);
        $this->assertSame($admin->getKey(), $deleted[0]->actor_user_id);

        // Remaining file has no add audit entry: map holds it with a null date.
        $this->actingAs($inspector)->get(route('cods.show', $cod))
            ->assertViewHas('internalAttachmentAddedAt', fn ($value) => is_array($value)
                && array_key_exists($sibling->getKey(), $value)
                && $value[$sibling->getKey()] === null);
    }

    public function test_deleting_the_cod_removes_internal_files_and_audit_survives(): void
    {
        $owner = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $attachment = $this->makeInternal($cod, $inspector, 'a-supprimer-avec-cod.pdf');
        // makeInternal writes the row directly; record the add audit the way
        // the service would, so its survival through COD deletion is proven.
        AuditLog::create([
            'actor_user_id' => $inspector->getKey(),
            'actor_name' => $inspector->display_name,
            'action' => 'cod.internal_attachment.added',
            'auditable_type' => Cod::class,
            'auditable_id' => $cod->getKey(),
            'old_values' => null,
            'new_values' => ['number' => $cod->number, 'original_name' => 'a-supprimer-avec-cod.pdf'],
        ]);

        $other = Cod::factory()->create();
        $otherAtt = $this->makeInternal($other, $inspector, 'autre-cod.pdf');

        $this->actingAs($owner)->delete(route('cods.destroy', $cod))
            ->assertRedirect(route('home'));

        $this->assertNull($cod->fresh());
        $this->assertSame(0, CodInternalAttachment::query()->where('cod_id', $cod->getKey())->count());
        Storage::disk('private')->assertMissing($attachment->path);
        Storage::disk('private')->assertMissing('cods/'.$cod->getKey().'/internal');
        // Another COD's internal file is untouched.
        Storage::disk('private')->assertExists($otherAtt->path);

        $this->assertNotNull(AuditLog::query()->where('action', 'cod.internal_attachment.added')
            ->where('auditable_id', $cod->getKey())->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'cod.deleted')
            ->where('auditable_id', $cod->getKey())->first());

        $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$cod, $attachment]))->assertNotFound();
    }

    public function test_search_and_excel_and_word_exports_do_not_leak_internal_names(): void
    {
        $admin = User::factory()->admin()->create();
        $plain = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $plain->getKey(), 'observation' => 'Fuite zone bleue unique']);
        $this->makeInternal($cod, $admin, 'nom-interne-secret-XYZ.pdf');

        // Search payload as a plain user (the creator) carries no internal name.
        $search = $this->actingAs($plain)->getJson(route('cods.search', ['q' => 'Fuite zone bleue unique']));
        $search->assertOk();
        $this->assertStringNotContainsString('nom-interne-secret-XYZ', $search->getContent());
        $this->assertStringNotContainsString('internal', $search->getContent());

        // Excel export (zip): unzip sheet XML and assert no name anywhere.
        $xlsx = $this->actingAs($admin)->get(route('cods.export.xlsx'))->assertOk();
        $xlsxText = $this->unzipText($xlsx->streamedContent() ?: $xlsx->getContent());
        $this->assertStringNotContainsString('nom-interne-secret-XYZ', $xlsxText);

        // Word card export (zip): same check on document XML.
        $docx = $this->actingAs($admin)->get(route('cods.export.docx', $cod))->assertOk();
        $docxText = $this->unzipText($docx->getContent());
        $this->assertStringNotContainsString('nom-interne-secret-XYZ', $docxText);

        // PDF card: ExportService::viewData loads only `attachments` (photos);
        // verified by construction + no internal reference. Raw bytes are
        // mPDF-compressed, so assert on the service source surface instead:
        $service = file_get_contents(app_path('Services/ExportService.php'));
        $this->assertStringNotContainsString('internalAttachments', $service);
        $this->assertStringNotContainsString('CodInternalAttachment', $service);
    }

    // --- QA F6 probe promotions + SEC-24..27 hardening (Docker port) -----
    // Promoted from the throwaway QA probes (.team/08-qa-internal-attachments.md
    // §2/§5-F6) so the scenarios stay locked into the permanent suite.

    public function test_qa_probe_double_extension_and_mime_spoofs_are_rejected_and_uppercase_pdf_accepted(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $invalid = [
            // Final extension not allowed, whatever the earlier segments.
            $this->pdf('evil.pdf.exe'),
            // Double extensions with a benign-looking final extension.
            $this->pdf('evil.exe.pdf'),
            $this->pdf('x.php.pdf'),
            // PDF bytes named .png: extension/MIME mismatch.
            $this->pdf('deguise.png'),
            // Text bytes named .pdf with the client MIME spoofed to PDF:
            // the check trusts only the server-detected MIME, never this.
            UploadedFile::fake()->createWithContent('faux-spoof.pdf', 'not a pdf at all')->mimeType('application/pdf'),
        ];

        foreach ($invalid as $file) {
            $this->actingAs($inspector)
                ->from(route('cods.show', $cod))
                ->post(route('cods.internal-attachments.store', $cod), ['file' => $file])
                ->assertRedirect(route('cods.show', $cod))
                ->assertSessionHasErrors(['file' => __('cod.messages.internal_attachment_invalid')]);
        }
        $this->assertSame(0, CodInternalAttachment::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'cod.internal_attachment.added')->count());

        // Uppercase extension is accepted case-insensitively and stored
        // under the canonical lowercase extension.
        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.internal-attachments.store', $cod), ['file' => $this->pdf('RAPPORT.PDF')])
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, CodInternalAttachment::query()->count());
        $this->assertSame('pdf', CodInternalAttachment::query()->first()->extension);
        $this->assertSame('RAPPORT.PDF', CodInternalAttachment::query()->first()->original_name);
    }

    public function test_plain_creator_direct_download_and_cross_cod_guess_leak_no_bytes(): void
    {
        $creator = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['initiator_id' => $creator->getKey()]);
        $otherCod = Cod::factory()->create();
        $attachment = $this->makeInternal($cod, $inspector, 'secret-direct.pdf');

        // Plain-user creator: direct download is 403 and no bytes leak.
        $response = $this->actingAs($creator)
            ->get(route('cods.internal-attachments.download', [$cod, $attachment]));
        $response->assertForbidden();
        $this->assertStringNotContainsString('%PDF-1.4-bytes', $response->getContent());
        $this->assertStringNotContainsString('secret-direct', $response->getContent());

        // Authorized cross-COD guess: 404 and no bytes either.
        $cross = $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$otherCod, $attachment]));
        $cross->assertNotFound();
        $this->assertStringNotContainsString('%PDF-1.4-bytes', $cross->getContent());
    }

    public function test_real_add_then_delete_then_download_is_404_and_audits_survive(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create();

        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.internal-attachments.store', $cod), ['file' => $this->pdf('reel.pdf')])
            ->assertSessionHasNoErrors();
        $attachment = CodInternalAttachment::query()->sole();

        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->delete(route('cods.internal-attachments.destroy', [$cod, $attachment]))
            ->assertRedirect(route('cods.show', $cod));

        $this->actingAs($inspector)
            ->get(route('cods.internal-attachments.download', [$cod, $attachment]))
            ->assertNotFound();

        // Both audits survive the deletion in the DB.
        $this->assertSame(1, AuditLog::query()->whereAction('cod.internal_attachment.added')->count());
        $deleted = AuditLog::query()->whereAction('cod.internal_attachment.deleted')->sole();
        $this->assertSame('reel.pdf', $deleted->old_values['original_name']);
        $this->assertSame($inspector->getKey(), $deleted->actor_user_id);
    }

    public function test_department_link_guest_preview_leaks_no_internal_file(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create([
            'responsible_department_id' => Department::query()->where('code', 'MN')->value('id'),
        ]);
        $attachment = $this->makeInternal($cod, $inspector, 'secret-dept-link.pdf');
        [, $token] = $this->makeDepartmentLink($cod);

        // Account-less department preview: no filename, no section.
        $this->get(route('department-link.show', $token))
            ->assertOk()
            ->assertDontSee('secret-dept-link.pdf')
            ->assertDontSee(__('cod.internal_files.title'));

        // True guest (no actingAs anywhere in this method): direct
        // download is a login redirect, never bytes.
        $response = $this->get(route('cods.internal-attachments.download', [$cod, $attachment]));
        $response->assertRedirect(route('login'));
        $this->assertStringNotContainsString('%PDF-1.4-bytes', $response->getContent());
    }

    public function test_empty_internal_list_renders_for_privileged_viewer(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)->get(route('cods.show', $cod))
            ->assertOk()
            ->assertViewHas('internalAttachments', fn ($value) => $value !== null && count($value) === 0)
            ->assertSee(__('cod.internal_files.empty'));
    }

    // --- SEC-24..27 hardening (.team/09-security-internal-attachments.md) -

    public function test_sec24_plain_user_gets_403_for_existing_and_missing_ids(): void
    {
        $creator = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['initiator_id' => $creator->getKey()]);
        $attachment = $this->makeInternal($cod, $inspector, 'oracle.pdf');

        // Existing ids: 403 (as before).
        $this->actingAs($creator)
            ->get(route('cods.internal-attachments.download', [$cod, $attachment]))->assertForbidden();
        $this->actingAs($creator)
            ->delete(route('cods.internal-attachments.destroy', [$cod, $attachment]))->assertForbidden();
        $this->actingAs($creator)
            ->post(route('cods.internal-attachments.store', $cod), ['file' => $this->pdf('x.pdf')])->assertForbidden();

        // Missing ids: SAME 403 — no existence oracle (was 404 before SEC-24).
        $this->actingAs($creator)
            ->get(route('cods.internal-attachments.download', [$cod, 999999]))->assertForbidden();
        $this->actingAs($creator)
            ->delete(route('cods.internal-attachments.destroy', [$cod, 999999]))->assertForbidden();
        $this->actingAs($creator)
            ->post(route('cods.internal-attachments.store', 999999), ['file' => $this->pdf('x.pdf')])->assertForbidden();

        $this->assertSame(1, CodInternalAttachment::query()->count());
        Storage::disk('private')->assertExists($attachment->path);
        $this->assertSame(0, AuditLog::query()->whereAction('cod.internal_attachment.deleted')->count());
    }

    public function test_sec25_and_sec26_ooxml_spoof_and_oversized_content_types_are_rejected(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        // SEC-25 probe: [Content_Types].xml is only an XML comment holding
        // the needle, plus a payload.exe member. The old substring check
        // accepted this as .docx; the structural Override check must not.
        $commentOnly = $this->zipBytes([
            '[Content_Types].xml' => '<?xml version="1.0"?><!-- wordprocessingml.document.main spreadsheetml.sheet.main --><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            'payload.exe' => 'MZ-not-a-document',
        ]);
        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.internal-attachments.store', $cod), ['file' => UploadedFile::fake()->createWithContent('evil.docx', $commentOnly)])
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHasErrors(['file' => __('cod.messages.internal_attachment_invalid')]);

        // SEC-26: structurally valid Override, but an oversized
        // [Content_Types].xml (>1 MiB uncompressed) is rejected from the
        // zip stat before any unbounded inflation into memory.
        $oversized = $this->zipBytes([
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><!-- '.str_repeat('A', 1100000).' --></Types>',
            'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>',
        ]);
        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.internal-attachments.store', $cod), ['file' => UploadedFile::fake()->createWithContent('gros.docx', $oversized)])
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHasErrors(['file' => __('cod.messages.internal_attachment_invalid')]);

        $this->assertSame(0, CodInternalAttachment::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'cod.internal_attachment.added')->count());

        // Sanity: a genuine document (proper Override, small entry) still
        // passes the structural check and is stored.
        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.internal-attachments.store', $cod), ['file' => $this->office('vrai.docx', 'docx')])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, CodInternalAttachment::query()->count());
    }

    public function test_sec27_internal_attachment_routes_carry_throttle_middleware(): void
    {
        $store = Route::getRoutes()->getByName('cods.internal-attachments.store');
        $download = Route::getRoutes()->getByName('cods.internal-attachments.download');
        $destroy = Route::getRoutes()->getByName('cods.internal-attachments.destroy');

        $this->assertNotNull($store);
        $this->assertNotNull($download);
        $this->assertNotNull($destroy);
        $this->assertContains('throttle:internal-attachments-store', $store->middleware());
        $this->assertContains('throttle:internal-attachments-download', $download->middleware());
        $this->assertContains('throttle:internal-attachments-store', $destroy->middleware());
    }

    // --- helpers ------------------------------------------------------------

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function office(string $name, string $kind): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'hse-office-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        if ($kind === 'docx') {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
        } else {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets/></workbook>');
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path))->mimeType(
            $kind === 'docx'
                ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
    }

    private function makeInternal(Cod $cod, User $uploader, string $name = 'interne.pdf'): CodInternalAttachment
    {
        $stored = Str::random(40).'.pdf';
        $path = 'cods/'.$cod->getKey().'/internal/'.$stored;
        Storage::disk('private')->put($path, '%PDF-1.4-bytes');

        return CodInternalAttachment::create([
            'cod_id' => $cod->getKey(),
            'disk' => 'private',
            'path' => $path,
            'original_name' => $name,
            'stored_name' => $stored,
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 15,
            'uploaded_by_user_id' => $uploader->getKey(),
        ]);
    }

    /**
     * Minimal department-link fixture, mirroring DepartmentLinkTest::makeLink
     * (only the hash is needed by the preview route used here).
     *
     * @return array{0: CodDepartmentLink, 1: string}
     */
    private function makeDepartmentLink(Cod $cod): array
    {
        $token = bin2hex(random_bytes(16));

        $link = CodDepartmentLink::create([
            'cod_id' => $cod->getKey(),
            'department_id' => $cod->responsible_department_id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
            'created_by_user_id' => User::factory()->create()->getKey(),
        ]);

        return [$link, $token];
    }

    /**
     * @param  array<string, string>  $members  zip entry name => bytes
     */
    private function zipBytes(array $members): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hse-spoof-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($members as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return (string) file_get_contents($path);
    }

    private function unzipText(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hse-zip-');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $text = '';
        if ($zip->open($path) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $content = $zip->getFromIndex($i);
                $text .= is_string($content) ? $content."\n" : '';
            }
            $zip->close();
        }

        return $text;
    }
}
