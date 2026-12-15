<?php

namespace Tests\Feature\Cod;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodAttachment;
use App\Models\CodComment;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\User;
use App\Services\CodNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Creator deletion of their own COD, only while it is still at `lance`
 * (mirrors the owner-edit window, spec §8.2). Once HSE has touched the COD
 * (any non-lance status) or for anyone who is not its creator, deletion is
 * forbidden — privileged roles get no override.
 *
 * Ported from the main app (`.team/work/app`) so both variants behave the same.
 */
class DeleteCodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    public function test_the_creator_deletes_their_own_cod_while_it_is_lance(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $number = $cod->number;

        $path = 'cods/'.$cod->getKey().'/photo-delete.jpg';
        CodAttachment::create([
            'cod_id' => $cod->getKey(),
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'photo-delete.jpg',
            'stored_name' => 'photo-delete.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'sort_order' => 0,
        ]);
        Storage::disk('private')->put($path, 'binary-photo');

        CodStatusHistory::create([
            'cod_id' => $cod->getKey(),
            'from_status_id' => null,
            'to_status_id' => CodStatus::query()->where('code', CodStatus::CODE_LANCE)->value('id'),
            'actor_user_id' => $owner->getKey(),
        ]);

        CodComment::create([
            'cod_id' => $cod->getKey(),
            'user_id' => User::factory()->inspector()->create()->getKey(),
            'body' => 'Commentaire HSE avant suppression.',
        ]);

        $this->actingAs($owner)
            ->delete(route('cods.destroy', $cod))
            ->assertRedirect(route('home'))
            ->assertSessionHas('success', __('cod.messages.deleted', ['number' => $number]));

        $this->assertNull($cod->fresh());
        $this->assertSame(0, CodAttachment::query()->where('cod_id', $cod->getKey())->count());
        $this->assertSame(0, CodStatusHistory::query()->where('cod_id', $cod->getKey())->count());
        $this->assertSame(0, CodComment::query()->where('cod_id', $cod->getKey())->count());
        $this->assertFalse(Storage::disk('private')->exists($path));
        $this->assertFalse(Storage::disk('private')->exists('cods/'.$cod->getKey()));

        // The audit row is written before deletion and survives it (no FK).
        $audit = AuditLog::query()->where('action', 'cod.deleted')
            ->where('auditable_id', $cod->getKey())->first();
        $this->assertNotNull($audit);
        $this->assertSame($number, $audit->old_values['number'] ?? null);
        $this->assertSame($owner->getKey(), $audit->actor_user_id);
    }

    public function test_the_creator_cannot_delete_once_hse_has_changed_the_status(): void
    {
        $owner = User::factory()->create();

        foreach ([CodStatus::CODE_EN_COURS, CodStatus::CODE_CLOTUREE] as $code) {
            $cod = Cod::factory()->status($code)->create(['initiator_id' => $owner->getKey()]);

            $this->actingAs($owner)
                ->delete(route('cods.destroy', $cod))
                ->assertForbidden();

            $this->assertNotNull($cod->fresh(), "COD at status {$code} must survive");
        }
    }

    public function test_a_non_creator_cannot_delete_the_cod_even_with_a_privileged_role(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);

        $other = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($other)->delete(route('cods.destroy', $cod))->assertForbidden();
        $this->actingAs($inspector)->delete(route('cods.destroy', $cod))->assertForbidden();
        $this->actingAs($admin)->delete(route('cods.destroy', $cod))->assertForbidden();

        $this->assertNotNull($cod->fresh());
    }

    public function test_an_anonymous_cod_cannot_be_deleted_by_anyone_through_this_route(): void
    {
        $user = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->anonymous()->create();

        $this->actingAs($user)->delete(route('cods.destroy', $cod))->assertForbidden();
        $this->actingAs($inspector)->delete(route('cods.destroy', $cod))->assertForbidden();

        $this->assertNotNull($cod->fresh());
    }

    public function test_deleting_the_newest_cod_raises_the_floor_so_its_sequence_is_not_reused(): void
    {
        // QA #7 (hardening §D.3a): destroy must raiseFloor(year, seq) so the
        // next create continues past the deleted sequence instead of
        // reissuing the same number.
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $year = (int) $cod->number_year;
        $seq = (int) $cod->number_seq;

        $this->actingAs($owner)
            ->delete(route('cods.destroy', $cod))
            ->assertRedirect(route('home'));

        $this->assertNull($cod->fresh());
        $this->assertSame($seq, CodNumberGenerator::floor($year));

        $next = app(CodNumberGenerator::class)->next($year);
        $this->assertSame($seq + 1, $next['seq']);
        $this->assertNotSame($cod->number, $next['number']);
    }

    public function test_a_guest_is_redirected_to_the_login_page(): void
    {
        $cod = Cod::factory()->create();

        $this->delete(route('cods.destroy', $cod))->assertRedirect(route('login'));

        $this->assertNotNull($cod->fresh());
    }
}
