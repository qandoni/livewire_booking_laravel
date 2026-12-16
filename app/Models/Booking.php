<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Booking extends Model
{
    protected $fillable = [
        'room_id',
        'starts_at',
        'ends_at',
        'payment_status',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'total_price' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(Addon::class, 'booking_addon')
            ->withPivot(['quantity', 'price_at_booking'])
            ->using(BookingAddon::class)
            ->withTimestamps();
    }

    public static function expirePending(): void
    {
        static::where('status', 'active')->where('payment_status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(15))->update(['status' => 'expired']);
    }

    public function canPay(): bool
    {
        return $this->status === 'active' && $this->payment_status === 'pending'
            && $this->created_at->copy()->addMinutes(15)->isFuture();
    }
}
