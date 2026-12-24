<?php

namespace Database\Seeders;

use App\Models\Plans;
use Illuminate\Database\Seeder;

class PlansSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            [
                'plan_slug' => 'launch',
                'name' => 'Offre de lancement',
                'description' => '3 weeks free launch offer: 10 client case analyses and 50 AI Assistant questions.',
                'price' => 0.00,
                'currency' => 'CHF',
                'validity' => 21,
                'validity_type' => 'day',
                'analyses_quota' => 10,
                'questions_quota' => 50,
                'is_recharge' => false,
                'type' => 0,
                'user_quota' => null,
                'ios_product_id' => null,
                'android_product_id' => null,
                'status' => 1,
            ],
            [
                'plan_slug' => 'free_trial',
                'name' => 'Essai gratuit',
                'description' => '1-month free trial: 3 client case analyses and 20 AI Assistant questions.',
                'price' => 0.00,
                'currency' => 'CHF',
                'validity' => 1,
                'validity_type' => 'month',
                'analyses_quota' => 3,
                'questions_quota' => 20,
                'is_recharge' => false,
                'type' => 0,
                'user_quota' => null,
                'ios_product_id' => null,
                'android_product_id' => null,
                'status' => 1,
            ],
            [
                'plan_slug' => 'pro_monthly',
                'name' => 'Negomaster Pro (Monthly)',
                'description' => '8 client case analyses and 42 AI Assistant questions per month. Auto-renews monthly.',
                'price' => 9.00,
                'currency' => 'CHF',
                'validity' => 1,
                'validity_type' => 'month',
                'analyses_quota' => 8,
                'questions_quota' => 42,
                'is_recharge' => false,
                'type' => 0,
                'user_quota' => null,
                'ios_product_id' => 'com.negomaster.monthly',
                'android_product_id' => 'com.negomaster.monthly',
                'status' => 1,
            ],
            [
                'plan_slug' => 'pro_annual',
                'name' => 'Negomaster Pro (12 Months)',
                'description' => '100 client case analyses and 500 AI Assistant questions per year. Auto-renews yearly.',
                'price' => 49.00,
                'currency' => 'CHF',
                'validity' => 1,
                'validity_type' => 'year',
                'analyses_quota' => 100,
                'questions_quota' => 500,
                'is_recharge' => false,
                'type' => 0,
                'user_quota' => null,
                'ios_product_id' => 'com.negomaster.yearly',
                'android_product_id' => 'com.negomaster.yearly',
                'status' => 1,
            ],
            [
                'plan_slug' => 'recharge',
                'name' => 'Recharge',
                'description' => '10 extra client case analyses and 50 extra AI Assistant questions. Valid until next annual renewal (12-month subscribers only).',
                'price' => 9.00,
                'currency' => 'CHF',
                'validity' => 1,
                'validity_type' => 'one-time',
                'analyses_quota' => 10,
                'questions_quota' => 50,
                'is_recharge' => true,
                'type' => 0,
                'user_quota' => null,
                'ios_product_id' => 'com.negomaster.singleanaysis',
                'android_product_id' => 'com.negomaster.singleanaysis',
                'status' => 1,
            ],
        ];

        foreach ($plans as $plan) {
            Plans::updateOrCreate(
                ['plan_slug' => $plan['plan_slug']],
                $plan
            );
        }
    }
}
