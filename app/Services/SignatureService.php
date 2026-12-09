<?php

namespace App\Services;

use App\Models\Cod;
use App\Models\CodSignature;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Simple closure signature (spec §8.6): the signer explicitly signs the current
 * content, and an integrity hash proves the snapshot was not edited afterwards.
 */
final class SignatureService
{
    public const ALGORITHM = 'sha256';

    /**
     * Fields covered by the hash. Order matters: it is part of the snapshot.
     */
    private const SIGNED_FIELDS = [
        'number',
        'cod_type_id',
        'site_id',
        'location_id',
        'observed_date',
        'observed_time',
        'observation',
        'preventive_curative_actions',
        'responsible_department_id',
        'closure_name',
        'closed_at',
    ];

    public function sign(Cod $cod, User $signer, string $signerName, Carbon $signedAt): CodSignature
    {
        $snapshot = $this->snapshot($cod);

        return CodSignature::create([
            'cod_id' => $cod->getKey(),
            'signed_by_user_id' => $signer->getKey(),
            'signer_name' => $signerName,
            'signed_at' => $signedAt,
            'integrity_hash' => $this->hash($snapshot),
            'payload_snapshot' => $snapshot,
        ]);
    }

    /**
     * Recomputes the hash of the signed fields and compares it with the stored one.
     */
    public function verify(CodSignature $signature, Cod $cod): bool
    {
        return hash_equals((string) $signature->integrity_hash, $this->hash($this->snapshot($cod)));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Cod $cod): array
    {
        $snapshot = [];

        foreach (self::SIGNED_FIELDS as $field) {
            $value = $cod->getAttribute($field);

            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }

            $snapshot[$field] = $value;
        }

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function hash(array $snapshot): string
    {
        return hash(self::ALGORITHM, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
