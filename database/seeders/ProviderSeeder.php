<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Provider;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ProviderSeeder extends Seeder
{
    private const array WEEKDAYS = [1, 2, 3, 4, 5];

    private const array TUESDAY_TO_SATURDAY = [2, 3, 4, 5, 6];

    /**
     * @var list<array{
     *     name: string,
     *     email: string,
     *     phone: string,
     *     specialty: string,
     *     is_active: bool,
     *     services: list<string>,
     *     days: list<int>,
     *     hours: array{string, string},
     *     break: array{string, string}|null
     * }>
     */
    private const array PROVIDERS = [
        [
            'name' => 'Dr. Olivia Bennett', 'email' => 'olivia.bennett@schedulify.test', 'phone' => '+1 (555) 201-1001',
            'specialty' => 'General Practice', 'is_active' => true,
            'services' => ['Initial Consultation', 'Follow-up Consultation'],
            'days' => self::WEEKDAYS, 'hours' => ['09:00:00', '18:00:00'], 'break' => ['12:00:00', '13:00:00'],
        ],
        [
            'name' => 'Marcus Reed', 'email' => 'marcus.reed@schedulify.test', 'phone' => '+1 (555) 201-1002',
            'specialty' => 'Physiotherapy', 'is_active' => true,
            'services' => ['Initial Consultation', 'Physiotherapy Session', 'Sports Massage'],
            'days' => self::WEEKDAYS, 'hours' => ['08:00:00', '17:00:00'], 'break' => ['12:00:00', '13:00:00'],
        ],
        [
            'name' => 'Sofia Martinez', 'email' => 'sofia.martinez@schedulify.test', 'phone' => '+1 (555) 201-1003',
            'specialty' => 'Nutrition', 'is_active' => true,
            'services' => ['Nutrition Assessment', 'Follow-up Consultation'],
            'days' => self::TUESDAY_TO_SATURDAY, 'hours' => ['08:00:00', '14:00:00'], 'break' => null,
        ],
        [
            'name' => 'Kenji Tanaka', 'email' => 'kenji.tanaka@schedulify.test', 'phone' => '+1 (555) 201-1004',
            'specialty' => 'Acupuncture', 'is_active' => true,
            'services' => ['Acupuncture', 'Cupping Therapy', 'Follow-up Consultation'],
            'days' => [1, 3, 5], 'hours' => ['10:00:00', '19:00:00'], 'break' => ['14:00:00', '15:00:00'],
        ],
        [
            'name' => 'Hannah Clarke', 'email' => 'hannah.clarke@schedulify.test', 'phone' => '+1 (555) 201-1005',
            'specialty' => 'Sports Massage', 'is_active' => false,
            'services' => ['Sports Massage'],
            'days' => self::WEEKDAYS, 'hours' => ['09:00:00', '17:00:00'], 'break' => ['12:00:00', '13:00:00'],
        ],
    ];

    public function run(): void
    {
        foreach (self::PROVIDERS as $data) {
            $provider = Provider::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'specialty' => $data['specialty'],
                'is_active' => $data['is_active'],
            ]);

            $provider->services()->attach(
                Service::query()->whereIn('name', $data['services'])->get(),
            );

            foreach ($data['days'] as $day) {
                $provider->schedules()->create([
                    'day_of_week' => $day,
                    'start_time' => $data['hours'][0],
                    'end_time' => $data['hours'][1],
                    'break_start' => $data['break'][0] ?? null,
                    'break_end' => $data['break'][1] ?? null,
                ]);
            }
        }
    }
}
