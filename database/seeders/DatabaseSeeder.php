<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo user
        $user = User::factory()->create([
            'name'  => 'Naresh Landam',
            'email' => 'nareshl1941@gmail.com',
        ]);

        // Sample documents in various states
        Document::factory()->count(3)->ready()->create(['user_id' => $user->id]);
        Document::factory()->count(1)->processing()->create(['user_id' => $user->id]);
        Document::factory()->count(1)->failed()->create(['user_id' => $user->id]);

        $this->command->info('✓ DocuMind demo data seeded.');
        $this->command->info("  Login: nareshl1941@gmail.com / password");
    }
}
