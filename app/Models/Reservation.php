<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    protected $fillable = [
        'event_id', 'ticket_tier_id', 'reservation_code', 'customer_name',
        'customer_email', 'quantity', 'total_price', 'status',
        'expires_at', 'customer_data',
    ];

    protected $casts = [
        'total_price' => 'decimal:2',
        'expires_at' => 'datetime',
        'customer_data' => 'array',
    ];

    public function event(): BelongsTo { return $this->belongsTo(Event::class); }
    public function tier(): BelongsTo { return $this->belongsTo(TicketTier::class, 'ticket_tier_id'); }
    public function isExpired(): bool { return $this->expires_at && $this->expires_at->isPast(); }
}
