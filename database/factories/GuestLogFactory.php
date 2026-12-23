<?php

namespace Database\Factories;

use App\Models\GuestLog;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestLog>
 */
class GuestLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $checkInAt = now()->subMinutes(fake()->numberBetween(1, 480));

        return [
            'log_code' => fake()->unique()->bothify('SUB-####-###'),
            'room_id' => Room::factory(),
            'purpose_id' => null,
            'purpose_text' => fake()->text(60),
            'visitor_name' => fake()->name(),
            'member_number' => fake()->boolean(50) ? fake()->numerify('SUB-########') : null,
            'phone_number' => fake()->boolean(80) ? fake()->numerify('08##########') : null,
            'category' => fake()->randomElement(['Pelajar', 'Mahasiswa', 'ASN/Pegawai', 'Umum']),
            'institution_or_district' => fake()->city(),
            'check_in_at' => $checkInAt,
            'check_out_at' => fake()->boolean(50) ? $checkInAt->copy()->addMinutes(fake()->numberBetween(5, 180)) : null,
            'entry_method' => fake()->randomElement(['qr_scan', 'manual_admin', 'google_form']),
        ];
    }
}
