<?php

namespace Database\Factories;

use App\Models\QueryLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class QueryLogFactory extends Factory
{
    protected $model = QueryLog::class;

    public function definition(): array
    {
        return [
            'user_id'        => User::factory(),
            'query'          => $this->faker->sentence() . '?',
            'response'       => $this->faker->paragraphs(2, true),
            'chunks_used'    => $this->faker->numberBetween(1, 5),
            'avg_similarity' => $this->faker->randomFloat(4, 0.72, 0.98),
            'responded_at'   => now()->subSeconds($this->faker->numberBetween(1, 60)),
        ];
    }

    public function unanswered(): static
    {
        return $this->state([
            'response'     => null,
            'responded_at' => null,
        ]);
    }
}
