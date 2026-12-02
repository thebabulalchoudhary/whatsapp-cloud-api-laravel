<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsAppMessage extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_messages';

    public const DIRECTION_INCOMING = 'incoming';

    public const DIRECTION_OUTGOING = 'outgoing';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_READ = 'read';

    public const STATUS_FAILED = 'failed';

    public const STATUS_RECEIVED = 'received';

    protected $fillable = [
        'wa_message_id',
        'from_number',
        'to_number',
        'message',
        'message_type',
        'direction',
        'status',
        'timestamp',
        'response_payload',
    ];

    protected function casts(): array
    {
        return [
            'timestamp' => 'datetime',
            'response_payload' => 'array',
        ];
    }

    public function scopeIncoming(Builder $query): Builder
    {
        return $query->where('direction', self::DIRECTION_INCOMING);
    }

    public function scopeOutgoing(Builder $query): Builder
    {
        return $query->where('direction', self::DIRECTION_OUTGOING);
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Determine progression order for outgoing delivery statuses so out-of-order
     * webhooks do not overwrite a newer status with an older one.
     */
    public static function statusRank(string $status): int
    {
        return match ($status) {
            self::STATUS_PENDING => 0,
            self::STATUS_ACCEPTED => 1,
            self::STATUS_SENT => 2,
            self::STATUS_DELIVERED => 3,
            self::STATUS_READ => 4,
            self::STATUS_FAILED => 5,
            default => 0,
        };
    }
}
