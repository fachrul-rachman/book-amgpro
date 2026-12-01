<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Append-only (the database rejects UPDATE and DELETE).
 *
 * @property array<string, mixed>|null $changes
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    /**
     * @param  array<string, mixed>|null  $changes  sanitized: never tokens, proofs, secrets or raw PII
     */
    public static function record(string $action, string $entityType, string|int $entityId, ?array $changes = null): void
    {
        static::query()->create([
            'actor_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'changes' => $changes,
        ]);
    }
}
