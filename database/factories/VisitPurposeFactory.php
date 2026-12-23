<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\VisitPurpose;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitPurpose>
 */
class VisitPurposeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'purpose_name' => fake()->unique()->text(40),
            'is_active' => true,
        ];
    }
}
