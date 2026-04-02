# Script de Test Rapide: Données de Démo

## 🎯 Objectif
Créer des données de test pour tester le flux client/worker sans partir de zéro.

---

## Option 1: Via Laravel Tinker (Recommandé)

```bash
cd e:\ghizlane\worckam_backend
php artisan tinker
```

### 1. Créer un Client
```php
$client = App\Models\User::create([
    'name' => 'Marie Dupont',
    'phone' => '+212600111111',
    'role' => 'customer',
    'password' => bcrypt('password'),
]);

echo "✅ Client créé: ID {$client->id}, Phone: {$client->phone}\n";
```

### 2. Créer un Worker avec Profil
```php
// Créer user worker
$workerUser = App\Models\User::create([
    'name' => 'Ahmed Mansouri',
    'phone' => '+212600222222',
    'role' => 'worker',
    'password' => bcrypt('password'),
]);

// Récupérer une profession (ou créer)
$profession = App\Models\Profession::firstOrCreate(
    ['name' => 'Plombier'],
    ['description' => 'Réparation et installation plomberie']
);

// Créer profil worker
$worker = App\Models\Worker::create([
    'user_id' => $workerUser->id,
    'profession_id' => $profession->id,
    'latitude' => 33.5731,  // Casablanca
    'longitude' => -7.5898,
    'radius_km' => 10,
    'visible' => true,
    'busy' => false,
    'image' => 'uploads/workers/default.jpg',
    'description' => 'Plombier professionnel avec 10 ans d\'expérience',
]);

echo "✅ Worker créé: ID {$workerUser->id}, Profession: {$profession->name}\n";
```

### 3. Créer un 2ème Worker (pour broadcast test)
```php
$workerUser2 = App\Models\User::create([
    'name' => 'Hassan Alaoui',
    'phone' => '+212600333333',
    'role' => 'worker',
    'password' => bcrypt('password'),
]);

$worker2 = App\Models\Worker::create([
    'user_id' => $workerUser2->id,
    'profession_id' => $profession->id,
    'latitude' => 33.5850,
    'longitude' => -7.6000,
    'radius_km' => 15,
    'visible' => true,
    'busy' => false,
    'image' => 'uploads/workers/default2.jpg',
    'description' => 'Plombier qualifié',
]);

echo "✅ Worker 2 créé: ID {$workerUser2->id}\n";
```

### 4. Créer une Demande Test (Pending)
```php
$request = App\Models\ServiceRequest::create([
    'user_id' => $client->id,
    'profession_id' => $profession->id,
    'description' => 'Fuite d\'eau urgente dans la cuisine',
    'urgent' => true,
    'status' => 'pending',
    'latitude' => 33.5800,
    'longitude' => -7.5950,
    'address_short' => 'Maarif, Casablanca',
    'scheduled_at' => now(),
]);

echo "✅ Demande créée: ID {$request->id}, Status: {$request->status}\n";
```

### 5. Créer un Token pour Tests API
```php
// Token client
$clientToken = $client->createToken('test-client')->plainTextToken;
echo "🔑 Client Token: {$clientToken}\n\n";

// Token worker
$workerToken = $workerUser->createToken('test-worker')->plainTextToken;
echo "🔑 Worker Token: {$workerToken}\n\n";

echo "💾 Sauvegardez ces tokens pour Postman/Flutter!\n";
```

---

## Option 2: Via Seeder Laravel

### Créer un Seeder

```bash
php artisan make:seeder TestDataSeeder
```

**Contenu** (`database/seeders/TestDataSeeder.php`):
```php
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
        // Professions
        $plombier = Profession::firstOrCreate(
            ['name' => 'Plombier'],
            ['description' => 'Réparation et installation plomberie']
        );
        
        $electricien = Profession::firstOrCreate(
            ['name' => 'Électricien'],
            ['description' => 'Installation électrique']
        );

        // Client
        $client = User::firstOrCreate(
            ['phone' => '+212600111111'],
            [
                'name' => 'Marie Dupont',
                'role' => 'customer',
                'password' => bcrypt('password'),
            ]
        );

        // Worker 1 (Plombier)
        $worker1User = User::firstOrCreate(
            ['phone' => '+212600222222'],
            [
                'name' => 'Ahmed Mansouri',
                'role' => 'worker',
                'password' => bcrypt('password'),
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
                'description' => 'Plombier professionnel 10 ans exp',
            ]
        );

        // Worker 2 (Plombier)
        $worker2User = User::firstOrCreate(
            ['phone' => '+212600333333'],
            [
                'name' => 'Hassan Alaoui',
                'role' => 'worker',
                'password' => bcrypt('password'),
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

        // Worker 3 (Électricien)
        $worker3User = User::firstOrCreate(
            ['phone' => '+212600444444'],
            [
                'name' => 'Youssef Benali',
                'role' => 'worker',
                'password' => bcrypt('password'),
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

        // Demande test 1 (Pending)
        ServiceRequest::create([
            'user_id' => $client->id,
            'profession_id' => $plombier->id,
            'description' => 'Fuite d\'eau urgente dans la cuisine',
            'urgent' => true,
            'status' => 'pending',
            'latitude' => 33.5800,
            'longitude' => -7.5950,
            'address_short' => 'Maarif, Casablanca',
            'scheduled_at' => now(),
        ]);

        // Demande test 2 (Accepted)
        ServiceRequest::create([
            'user_id' => $client->id,
            'worker_id' => $worker1User->id,
            'profession_id' => $plombier->id,
            'description' => 'Chauffe-eau en panne',
            'urgent' => false,
            'status' => 'accepted',
            'latitude' => 33.5750,
            'longitude' => -7.5900,
            'address_short' => 'Gauthier, Casablanca',
            'scheduled_at' => now()->addHours(2),
        ]);

        $this->command->info('✅ Test data seeded successfully!');
        $this->command->info('📱 Client: +212600111111');
        $this->command->info('👷 Worker 1: +212600222222 (Plombier)');
        $this->command->info('👷 Worker 2: +212600333333 (Plombier)');
        $this->command->info('👷 Worker 3: +212600444444 (Électricien)');
        $this->command->info('🔑 Password: password');
    }
}
```

### Exécuter le Seeder
```bash
php artisan db:seed --class=TestDataSeeder
```

---

## Option 3: Via SQL Direct

**Fichier**: `database/test_data.sql`

```sql
-- Insérer professions
INSERT INTO professions (name, description, created_at, updated_at) VALUES
('Plombier', 'Réparation et installation plomberie', NOW(), NOW()),
('Électricien', 'Installation électrique', NOW(), NOW())
ON DUPLICATE KEY UPDATE name=name;

-- Insérer client
INSERT INTO users (name, phone, role, password, created_at, updated_at) VALUES
('Marie Dupont', '+212600111111', 'customer', '$2y$12$abcd...', NOW(), NOW());

-- Insérer workers
INSERT INTO users (name, phone, role, password, created_at, updated_at) VALUES
('Ahmed Mansouri', '+212600222222', 'worker', '$2y$12$abcd...', NOW(), NOW()),
('Hassan Alaoui', '+212600333333', 'worker', '$2y$12$abcd...', NOW(), NOW());

-- Insérer profils workers
INSERT INTO workers (user_id, profession_id, latitude, longitude, radius_km, visible, busy, image, description, created_at, updated_at)
SELECT u.id, p.id, 33.5731, -7.5898, 10, 1, 0, 'uploads/workers/default.jpg', 'Plombier pro', NOW(), NOW()
FROM users u, professions p
WHERE u.phone = '+212600222222' AND p.name = 'Plombier';

INSERT INTO workers (user_id, profession_id, latitude, longitude, radius_km, visible, busy, image, description, created_at, updated_at)
SELECT u.id, p.id, 33.5850, -7.6000, 15, 1, 0, 'uploads/workers/default2.jpg', 'Plombier qualifié', NOW(), NOW()
FROM users u, professions p
WHERE u.phone = '+212600333333' AND p.name = 'Plombier';

-- Insérer demande test
INSERT INTO service_requests (user_id, profession_id, description, urgent, status, latitude, longitude, address_short, scheduled_at, created_at, updated_at)
SELECT u.id, p.id, 'Fuite d\'eau urgente dans la cuisine', 1, 'pending', 33.5800, -7.5950, 'Maarif, Casablanca', NOW(), NOW(), NOW()
FROM users u, professions p
WHERE u.phone = '+212600111111' AND p.name = 'Plombier';
```

**Exécution**:
```bash
mysql -u root -p worckam_db < database/test_data.sql
# ou
php artisan db:seed --class=TestDataSeeder
```

---

## 🧪 Vérification Rapide

### Via Laravel Tinker
```bash
php artisan tinker
```

```php
// Compter users
User::where('role', 'customer')->count();  // >= 1
User::where('role', 'worker')->count();    // >= 2

// Compter workers
App\Models\Worker::count();  // >= 2

// Compter demandes
App\Models\ServiceRequest::where('status', 'pending')->count();  // >= 1

// Afficher workers avec profession
App\Models\Worker::with('user', 'profession')->get()->each(function($w) {
    echo "{$w->user->name} - {$w->profession->name} - Visible: " . ($w->visible ? 'Oui' : 'Non') . "\n";
});
```

### Via SQL
```sql
-- Vérifier tout
SELECT 
    u.name as worker_name,
    p.name as profession,
    w.visible,
    w.latitude,
    w.longitude
FROM workers w
JOIN users u ON w.user_id = u.id
JOIN professions p ON w.profession_id = p.id;

-- Vérifier demandes
SELECT id, status, description, urgent FROM service_requests;
```

---

## 📱 Connexion dans l'App Flutter

### Client
```
Phone: +212600111111
OTP: 1234 (ou le vrai OTP si envoi SMS activé)
Role: Client
```

### Worker 1
```
Phone: +212600222222
OTP: 1234
Role: Worker
```

### Worker 2
```
Phone: +212600333333
OTP: 1234
Role: Worker
```

---

## 🚀 Quick Test Flow

```bash
# 1. Seeder
cd e:\ghizlane\worckam_backend
php artisan db:seed --class=TestDataSeeder

# 2. Lancer backend
php artisan serve

# 3. Lancer Flutter
cd e:\ghizlane\worckam
flutter run -d chrome

# 4. Login client → Créer demande
# 5. Login worker (autre browser) → Accepter
# 6. Client voit "Accepté" automatiquement ✅
```

**Durée**: 2 minutes pour setup + 3 minutes pour test = **5 minutes total** ⏱️

---

## 💡 Astuce: Reset Rapide

```bash
# Reset complet DB + re-seed
php artisan migrate:fresh
php artisan db:seed --class=TestDataSeeder
```

**Prêt à tester ! 🎯**
