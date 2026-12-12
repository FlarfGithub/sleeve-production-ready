<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketTier extends Model
{
    protected $fillable = [
        'event_id', 'name', 'description', 'price', 'capacity', 'sold',
        'order', 'sale_start', 'sale_end', 'max_per_order', 'perks',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'sale_start' => 'datetime',
        'sale_end' => 'datetime',
        'perks' => 'array',
    ];

    public function event(): BelongsTo { return $this->belongsTo(Event::class); }
    public function reservations(): HasMany { return $this->hasMany(Reservation::class); }

    public function isSaleActive(): bool
    {
        $now = now();
        if ($this->sale_start && $now->isBefore($this->sale_start)) return false;
        if ($this->sale_end && $now->isAfter($this->sale_end)) return false;
        return $this->sold < $this->capacity;
    }

    public function getAvailableAttribute(): int
    {
        return max(0, $this->capacity - $this->sold);
    }
}
