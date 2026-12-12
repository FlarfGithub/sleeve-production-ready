<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $fillable = [
        'album_id', 'artist_id', 'title', 'description', 'venue', 'city',
        'country', 'event_date', 'doors_open', 'status', 'fixed_costs',
        'reservation_deadline', 'config',
    ];

    protected $casts = [
        'event_date' => 'datetime',
        'doors_open' => 'datetime',
        'reservation_deadline' => 'datetime',
        'fixed_costs' => 'decimal:2',
        'config' => 'array',
    ];

    public function album(): BelongsTo { return $this->belongsTo(Album::class); }
    public function artist(): BelongsTo { return $this->belongsTo(Artist::class); }
    public function tiers(): HasMany { return $this->hasMany(TicketTier::class)->orderBy('order'); }
    public function reservations(): HasMany { return $this->hasMany(Reservation::class); }
    public function isProposed(): bool { return $this->status === 'proposed'; }
    public function isConfirmed(): bool { return $this->status === 'confirmed'; }
}
