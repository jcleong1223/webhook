<?php

namespace App\Models;

use App\Domain\Webhooks\Models\InternalApiClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Audit trail for privileged admin actions (spec §36).
 *
 * Each row records who (actor) did what (action) to which record
 * (targetable morph), with an optional reason (remarks) and structured
 * context (metadata). Targets use prefixed ULID string keys, so the
 * morph id column is a string.
 */
class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $fillable = [
        'actor',
        'internal_api_client_id',
        'targetable_type',
        'targetable_id',
        'action',
        'metadata',
        'remarks',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    /****** Eloquent Relations ******/
    public function targetable(): MorphTo
    {
        return $this->morphTo();
    }

    public function internalApiClient()
    {
        return $this->belongsTo(InternalApiClient::class);
    }

    public function actorUser()
    {
        return $this->belongsTo(User::class, 'actor');
    }

    /**
     * Record an audited action against a target model.
     *
     * @param string      $action   Machine-readable action key, e.g. webhook_delivery.cancelled
     * @param Model       $target   The record being acted upon
     * @param string|null $remarks  Human-supplied reason (optional)
     * @param array       $metadata Extra structured context merged with actor/request info
     */
    public static function record(string $action, Model $target, ?string $remarks = null, array $metadata = []): self
    {
        $user = auth()->user();

        return static::create([
            'actor'           => $user ? (string) $user->getKey() : 'system',
            'internal_api_client_id' => static::resolveClientId($target),
            'targetable_type' => $target::class,
            'targetable_id'   => (string) $target->getKey(),
            'action'          => $action,
            'remarks'         => $remarks,
            'metadata'        => array_merge([
                'actor_name'  => $user?->name,
                'actor_email' => $user?->email,
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
            ], $metadata),
        ]);
    }

    /**
     * Owning API client for the audited record, when there is one.
     *
     * Not every auditable model carries the column: an InternalApiClient row *is*
     * the client, and global endpoints belong to none. Reading the attribute
     * directly would insert NULL into a NOT NULL column and fail the write, which
     * would roll back the admin action it was only meant to record.
     */
    protected static function resolveClientId(Model $target): ?int
    {
        if ($target instanceof InternalApiClient) {
            return (int) $target->getKey();
        }

        return $target->getAttribute('internal_api_client_id');
    }
}