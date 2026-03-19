<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'user_id'      => User::factory(),
            'name'         => $this->faker->words(4, true) . '.pdf',
            'file_path'    => 'documents/1/' . $this->faker->uuid() . '.pdf',
            'mime_type'    => 'application/pdf',
            'file_size'    => $this->faker->numberBetween(50000, 5000000),
            'status'       => Document::STATUS_PENDING,
            'chunk_count'  => null,
            'processed_at' => null,
        ];
    }

    public function ready(): static
    {
        return $this->state([
            'status'       => Document::STATUS_READY,
            'chunk_count'  => $this->faker->numberBetween(10, 80),
            'processed_at' => now()->subMinutes($this->faker->numberBetween(5, 600)),
        ]);
    }

    public function processing(): static
    {
        return $this->state(['status' => Document::STATUS_PROCESSING]);
    }

    public function failed(): static
    {
        return $this->state(['status' => Document::STATUS_FAILED]);
    }
}
