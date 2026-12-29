<?php

namespace Database\Seeders;

use App\Models\Coach;
use App\Models\CoachingTopic;
use Illuminate\Database\Seeder;

class CoachingSeeder extends Seeder
{
    /**
     * Seed default coaches and coaching topics.
     */
    public function run(): void
    {
        $coaches = [
            [
                'name' => 'Fabien S.',
                'email' => 'fabien@negomaster.ch',
                'title' => 'Lead Negotiation Coach',
                'timezone' => 'Europe/Zurich',
                'working_hours_start' => '10:00',
                'working_hours_end' => '17:00',
                'slot_duration_minutes' => 45,
                'buffer_minutes' => 15,
                'is_active' => true,
            ],
        ];

        foreach ($coaches as $coach) {
            Coach::firstOrCreate(['name' => $coach['name']], $coach);
        }

        $topics = [
            ['title' => 'Handling fee objections', 'default_price_chf' => 150.00, 'sort_order' => 1],
            ['title' => 'Negotiating loan terms', 'default_price_chf' => 150.00, 'sort_order' => 2],
            ['title' => 'Defending margins', 'default_price_chf' => 150.00, 'sort_order' => 3],
        ];

        foreach ($topics as $topic) {
            CoachingTopic::firstOrCreate(['title' => $topic['title']], $topic);
        }
    }
}

