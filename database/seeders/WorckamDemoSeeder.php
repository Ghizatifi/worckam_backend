<?php

namespace Database\Seeders;

use App\Models\Profession;
use App\Models\User;
use App\Models\Worker;
use App\Models\ServiceRequest;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class WorckamDemoSeeder extends Seeder
{
    public function run(): void
    {
        $professions = [
            ['name_ar' => 'سباك', 'name_fr' => 'Plombier', 'name_en' => 'Plumber', 'slug' => 'plumber'],
            ['name_ar' => 'كهربائي', 'name_fr' => 'Électricien', 'name_en' => 'Electrician', 'slug' => 'electrician'],
            ['name_ar' => 'نجار', 'name_fr' => 'Menuisier', 'name_en' => 'Carpenter', 'slug' => 'carpenter'],
            ['name_ar' => 'حداد', 'name_fr' => 'Forgeron', 'name_en' => 'Blacksmith', 'slug' => 'blacksmith'],
            ['name_ar' => 'نقاش', 'name_fr' => 'Peintre', 'name_en' => 'Painter', 'slug' => 'painter'],
        ];

        foreach ($professions as $p) {
            Profession::firstOrCreate(['slug' => $p['slug']], $p);
        }

        $password = Hash::make('password');

        $customer = User::firstOrCreate(
            ['phone' => '966501234501'],
            [
                'name' => 'أحمد العميل',
                'email' => 'ahmed@demo.com',
                'password' => $password,
                'role' => 'customer',
            ]
        );

        // Ouvriers démo (un par profession) — tous près de Riyadh pour les tests
        $workersData = [
            ['phone' => '966501234510', 'name' => 'محمد السباك', 'email' => 'mohamed@demo.com', 'profession_id' => 1],
            ['phone' => '966501234511', 'name' => 'علي الكهربائي', 'email' => 'ali@demo.com', 'profession_id' => 2],
            ['phone' => '966501234512', 'name' => 'خالد النجار', 'email' => 'khalid@demo.com', 'profession_id' => 3],
            ['phone' => '966501234513', 'name' => 'سعيد الحداد', 'email' => 'saeed@demo.com', 'profession_id' => 4],
            ['phone' => '966501234514', 'name' => 'فهد النقاش', 'email' => 'fahad@demo.com', 'profession_id' => 5],
        ];

        foreach ($workersData as $w) {
            $user = User::firstOrCreate(
                ['phone' => $w['phone']],
                [
                    'name' => $w['name'],
                    'email' => $w['email'],
                    'password' => $password,
                    'role' => 'worker',
                ]
            );
            Worker::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'profession_id' => $w['profession_id'],
                    'latitude' => 24.7136 + (rand(-100, 100) / 10000), // légère variation autour de Riyadh
                    'longitude' => 46.6753 + (rand(-100, 100) / 10000),
                    'visible' => true,
                    'busy' => false,
                ]
            );
        }

        $worker = Worker::where('profession_id', 1)->first();

        ServiceRequest::firstOrCreate(
            ['id' => 1],
            [
                'user_id' => $customer->id,
                'worker_id' => $worker->id,
                'profession_id' => 1,
                'description' => 'Demande démo',
                'status' => 'pending',
            ]
        );
    }
}
