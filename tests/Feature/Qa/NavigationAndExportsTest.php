<?php

namespace Tests\Feature\Qa;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Acceptance criteria that are visible in the rendered UI or in the response
 * headers: menu visibility (spec §7.1), anonymous entry point (§8.7), export
 * file names (§5.3, §8.8) and the assignment audit trail (§8.9).
 */
class NavigationAndExportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_administration_entry_is_visible_to_admins_only(): void
    {
        $user = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $admin = User::factory()->admin()->create();
        $href = 'href="'.route('admin.dashboard').'"';

        $this->actingAs($user)->get(route('home'))->assertOk()->assertDontSee($href, false);
        $this->actingAs($inspector)->get(route('home'))->assertOk()->assertDontSee($href, false);
        $this->actingAs($admin)->get(route('home'))->assertOk()->assertSee($href, false);
    }

    public function test_the_login_page_offers_the_anonymous_reporting_link(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('href="'.route('cods.create').'"', false)
            ->assertSee(__('auth.login.anonymous_cta'));
    }

    public function test_the_pdf_and_word_exports_carry_the_cod_number_in_their_filename(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)
            ->get(route('cods.export.pdf', $cod))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="'.$cod->number.'.pdf"');

        $this->actingAs($inspector)
            ->get(route('cods.export.docx', $cod))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="'.$cod->number.'.docx"');
    }

    public function test_the_excel_export_file_name_carries_the_export_date(): void
    {
        $inspector = User::factory()->inspector()->create();

        $response = $this->actingAs($inspector)->get(route('cods.export.xlsx'));

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/^attachment; filename="?cod-liste-\d{8}-\d{4}\.xlsx"?$/',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_assigning_a_department_is_audited(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();
        $department = Department::query()->where('code', 'MN')->firstOrFail();

        $this->actingAs($inspector)
            ->post(route('cods.assign-department', $cod), ['department_id' => $department->getKey()])
            ->assertSessionHasNoErrors();

        $audit = AuditLog::query()
            ->where('action', 'cod.assigned')
            ->where('auditable_id', $cod->getKey())
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($inspector->getKey(), $audit->actor_user_id);
        $this->assertSame($department->getKey(), $audit->new_values['responsible_department_id'] ?? null);
    }
}
