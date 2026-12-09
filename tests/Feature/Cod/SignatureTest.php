<?php

namespace Tests\Feature\Cod;

use App\Exceptions\CodWorkflowException;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\User;
use App\Services\CodWorkflow;
use App\Services\SignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Simple closure signature and integrity hash (spec §8.6, architecture §4.3).
 */
class SignatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_closed_cod_has_a_verifiable_signature(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();
        $workflow = app(CodWorkflow::class);

        $workflow->close($cod, $inspector, [
            'closure_name' => 'A. Inspecteur',
            'preventive_curative_actions' => 'Consigne mise à jour.',
        ]);

        $cod->refresh();
        $signature = $cod->signature;

        $this->assertNotNull($signature);
        $this->assertSame('A. Inspecteur', $signature->signer_name);
        $this->assertTrue(app(SignatureService::class)->verify($signature, $cod));
    }

    public function test_editing_a_signed_cod_breaks_the_signature(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        app(CodWorkflow::class)->close($cod, $inspector, [
            'closure_name' => 'A. Inspecteur',
            'preventive_curative_actions' => 'Consigne mise à jour.',
        ]);

        $cod->refresh();
        $cod->forceFill(['observation' => 'Texte modifié après signature.'])->save();

        $this->assertFalse(app(SignatureService::class)->verify($cod->signature, $cod->fresh()));
    }

    public function test_a_cod_cannot_be_closed_twice(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        app(CodWorkflow::class)->close($cod, $inspector, [
            'closure_name' => 'A. Inspecteur',
            'preventive_curative_actions' => 'Consigne mise à jour.',
        ]);

        $this->expectException(CodWorkflowException::class);

        app(CodWorkflow::class)->close($cod->fresh(), $inspector, [
            'closure_name' => 'A. Inspecteur',
            'preventive_curative_actions' => 'Deuxième clôture.',
        ]);
    }

    public function test_a_cancelled_cod_cannot_be_closed(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_ANNULEE)->create();

        $this->expectException(CodWorkflowException::class);

        app(CodWorkflow::class)->close($cod, $inspector, [
            'closure_name' => 'A. Inspecteur',
            'preventive_curative_actions' => 'Trop tard.',
        ]);
    }
}
