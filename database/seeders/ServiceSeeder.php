<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * @var list<array{name: string, description: string, duration_minutes: int, price_cents: int, is_active: bool}>
     */
    private const array CATALOG = [
        ['name' => 'Initial Consultation', 'description' => 'First assessment, medical history review, and treatment plan.', 'duration_minutes' => 60, 'price_cents' => 12000, 'is_active' => true],
        ['name' => 'Follow-up Consultation', 'description' => 'Progress review and treatment plan adjustments.', 'duration_minutes' => 30, 'price_cents' => 7000, 'is_active' => true],
        ['name' => 'Physiotherapy Session', 'description' => 'Hands-on therapy and guided rehabilitation exercises.', 'duration_minutes' => 45, 'price_cents' => 9000, 'is_active' => true],
        ['name' => 'Sports Massage', 'description' => 'Deep tissue massage focused on recovery and mobility.', 'duration_minutes' => 60, 'price_cents' => 10000, 'is_active' => true],
        ['name' => 'Nutrition Assessment', 'description' => 'Dietary analysis with a personalized nutrition plan.', 'duration_minutes' => 45, 'price_cents' => 8500, 'is_active' => true],
        ['name' => 'Acupuncture', 'description' => 'Traditional acupuncture session for pain management.', 'duration_minutes' => 30, 'price_cents' => 7500, 'is_active' => true],
        ['name' => 'Cupping Therapy', 'description' => 'Discontinued service, kept for historical appointments.', 'duration_minutes' => 30, 'price_cents' => 6000, 'is_active' => false],
    ];

    public function run(): void
    {
        foreach (self::CATALOG as $service) {
            Service::query()->create($service);
        }
    }
}
