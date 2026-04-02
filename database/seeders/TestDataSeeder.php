<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Worker;
use App\Models\Profession;
use App\Models\ServiceRequest;

class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('🚀 Creating test data...');

        // Professions
        $plombier = Profession::firstOrCreate(
            ['slug' => 'plombier'],
            [
                'name_fr' => 'Plombier',
                'name_ar' => 'سباك',
                'name_en' => 'Plumber',
            ]
        );
        
        $electricien = Profession::firstOrCreate(
            ['slug' => 'electricien'],
            [
                'name_fr' => 'Électricien',
                'name_ar' => 'كهربائي',
                'name_en' => 'Electrician',
            ]
        );

        $this->command->info('✅ Professions created');

        // Client
        $client = User::firstOrCreate(
            ['phone' => '+212600111111'],
            [
                'name' => 'Marie Dupont',
                'email' => 'marie.dupont@example.com',
                'role' => 'customer',
                'password' => '1234',
            ]
        );

        $this->command->info('✅ Client created');

        // Worker 1 (Plombier)
        $worker1User = User::firstOrCreate(
            ['phone' => '+212600222222'],
            [
                'name' => 'Ahmed Mansouri',
                'email' => 'ahmed.mansouri@example.com',
                'role' => 'worker',
                'password' => '1234',
            ]
        );

        Worker::firstOrCreate(
            ['user_id' => $worker1User->id],
            [
                'profession_id' => $plombier->id,
                'latitude' => 33.5731,
                'longitude' => -7.5898,
                'radius_km' => 10,
                'visible' => true,
                'busy' => false,
                'image' => 'uploads/workers/ahmed.jpg',
                'description' => 'Plombier professionnel avec 10 ans d\'expérience',
            ]
        );

        $worker1 = Worker::where('user_id', $worker1User->id)->first();
        $this->command->info('✅ Worker 1 (Ahmed - Plombier) created: Worker ID ' . $worker1->id);

        // Worker 2 (Plombier)
        $worker2User = User::firstOrCreate(
            ['phone' => '+212600333333'],
            [
                'name' => 'Hassan Alaoui',
                'email' => 'hassan.alaoui@example.com',
                'role' => 'worker',
                'password' => '1234',
            ]
        );

        Worker::firstOrCreate(
            ['user_id' => $worker2User->id],
            [
                'profession_id' => $plombier->id,
                'latitude' => 33.5850,
                'longitude' => -7.6000,
                'radius_km' => 15,
                'visible' => true,
                'busy' => false,
                'image' => 'uploads/workers/hassan.jpg',
                'description' => 'Plombier qualifié',
            ]
        );

        $this->command->info('✅ Worker 2 (Hassan - Plombier) created');

        // Worker 3 (Électricien)
        $worker3User = User::firstOrCreate(
            ['phone' => '+212600444444'],
            [
                'name' => 'Youssef Benali',
                'email' => 'youssef.benali@example.com',
                'role' => 'worker',
                'password' => '1234',
            ]
        );

        Worker::firstOrCreate(
            ['user_id' => $worker3User->id],
            [
                'profession_id' => $electricien->id,
                'latitude' => 33.5700,
                'longitude' => -7.5800,
                'radius_km' => 20,
                'visible' => true,
                'busy' => false,
                'image' => 'uploads/workers/youssef.jpg',
                'description' => 'Électricien certifié',
            ]
        );

        $this->command->info('✅ Worker 3 (Youssef - Électricien) created');

        // Demande test 1 (Pending)
        $request1 = ServiceRequest::create([
            'user_id' => $client->id,
            'profession_id' => $plombier->id,
            'description' => 'Fuite d\'eau urgente dans la cuisine. Le robinet fuit depuis ce matin.',
            'urgent' => true,
            'status' => 'pending',
            'latitude' => 33.5800,
            'longitude' => -7.5950,
            'scheduled_at' => now(),
        ]);

        $this->command->info('✅ Service Request 1 (Pending) created: ID ' . $request1->id);

        // Demande test 2 (Accepted)
        $request2 = ServiceRequest::create([
            'user_id' => $client->id,
            'worker_id' => $worker1->id,  // ID de la table workers, pas users
            'profession_id' => $plombier->id,
            'description' => 'Chauffe-eau en panne, plus d\'eau chaude',
            'urgent' => false,
            'status' => 'accepted',
            'latitude' => 33.5750,
            'longitude' => -7.5900,
            'scheduled_at' => now()->addHours(2),
        ]);

        $this->command->info('✅ Service Request 2 (Accepted) created: ID ' . $request2->id);

        // Summary
        $this->command->newLine();
        $this->command->info('═══════════════════════════════════════════════');
        $this->command->info('✨ Test data seeded successfully!');
        $this->command->info('═══════════════════════════════════════════════');
        $this->command->newLine();
        $this->command->info('📱 ACCOUNTS (OTP: 1234, Password: 1234):');
        $this->command->info('   Client:    +212600111111 (Marie Dupont)');
        $this->command->info('   Worker 1:  +212600222222 (Ahmed - Plombier)');
        $this->command->info('   Worker 2:  +212600333333 (Hassan - Plombier)');
        $this->command->info('   Worker 3:  +212600444444 (Youssef - Électricien)');
        $this->command->newLine();
        $this->command->info('📋 SERVICE REQUESTS:');
        $this->command->info('   Request 1: ID ' . $request1->id . ' - Pending (Urgent)');
        $this->command->info('   Request 2: ID ' . $request2->id . ' - Accepted');
        $this->command->newLine();
        $this->command->info('🚀 Ready to test!');
        $this->command->info('═══════════════════════════════════════════════');
    }
}
