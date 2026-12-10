<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuestLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'log_code',
        'room_id',
        'purpose_id',
        'purpose_text',
        'visitor_name',
        'member_number',
        'phone_number',
        'category',
        'institution_or_district',
        'check_in_at',
        'check_out_at',
        'entry_method',
    ];

    protected function casts(): array
    {
        return [
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function purpose(): BelongsTo
    {
        return $this->belongsTo(VisitPurpose::class);
    }

    /**
     * Normalize member number input from Google Form or portal forms.
     * Returns null when empty or explicitly marked as non-member.
     */
    public static function normalizeMemberNumber(mixed $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        $trimmed = trim(strip_tags((string) $value));
        $lower = strtolower($trimmed);

        $nonMemberIndicators = [
            '',
            '-',
            '--',
            'non anggota',
            'non-anggota',
            'non.anggota',
            'bukan anggota',
            'bukan',
            'tidak',
            'tidak ada',
            'belum',
            'belum ada',
            'no',
            'null',
        ];

        if (in_array($lower, $nonMemberIndicators, true)) {
            return null;
        }

        return mb_substr($trimmed, 0, 50);
    }
}
