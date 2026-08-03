<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DataSalonDummySeeder extends Seeder
{
    public function run(): void
    {
        $cities = ['Jakarta', 'Bandung', 'Surabaya', 'Yogyakarta', 'Semarang'];
        $password = Hash::make('salon123');

        foreach (range(1, 30) as $number) {
            $sequence = str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            $city = $cities[($number - 1) % count($cities)];

            User::updateOrCreate(
                ['username' => "dummy_salon_{$sequence}"],
                [
                    'name' => "Owner Dummy {$sequence}",
                    'salon_name' => "Salon Cantik {$sequence}",
                    'email' => "dummy.salon.{$sequence}@example.test",
                    'phone' => '0812'.str_pad((string) $number, 8, '0', STR_PAD_LEFT),
                    'address' => "Jl. Salon Dummy No. {$number}, {$city}",
                    'password' => $password,
                    'pass' => $password,
                    'flaging' => true,
                    'subscription_started_at' => now(),
                    'subscription_ends_at' => now()->addDays(30),
                ],
            );
        }
    }
}
