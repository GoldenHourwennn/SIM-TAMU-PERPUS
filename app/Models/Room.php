<?php

namespace App\Models;

use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $room_code
 * @property string $room_name
 * @property string $slug
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, VisitPurpose> $purposes
 * @property-read Collection<int, GuestLog> $guestLogs
 */
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    protected $fillable = [
        'room_code',
        'room_name',
        'slug',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<VisitPurpose, $this>
     */
    public function purposes(): HasMany
    {
        return $this->hasMany(VisitPurpose::class);
    }

    /**
     * @return HasMany<GuestLog, $this>
     */
    public function guestLogs(): HasMany
    {
        return $this->hasMany(GuestLog::class);
    }
}
