<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Room extends Model
{
    protected $fillable = [
        'name',
        'photo_path',
        'description',
        'capacity',
        'price_per_hour',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'price_per_hour' => 'decimal:2',
    ];

    public const DURATION_MINUTES = [120, 240, 360];

    public function hasPhoto(): bool
    {
        return $this->photo_path && Storage::disk('local')->exists($this->photo_path);
    }

    public function updateAvailability(array $attributes): void
    {
        DB::transaction(function () use ($attributes) {
            $room = static::lockForUpdate()->findOrFail($this->id);
            if ($room->is_active && ! $attributes['is_active']) {
                Booking::expirePending();
                $next = $room->bookings()->where('status', 'active')->where('ends_at', '>', now())
                    ->orderBy('starts_at')->lockForUpdate()->first();
                if ($next) {
                    throw new \DomainException(
                        'Зал нельзя скрыть. Есть активная бронь с '.$next->starts_at->format('d.m.Y H:i').
                        ' до '.$next->ends_at->format('d.m.Y H:i').'. Дождитесь её окончания или отмените бронь.'
                    );
                }
            }
            $room->update($attributes);
        });
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
