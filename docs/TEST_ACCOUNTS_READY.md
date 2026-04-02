# ✅ Données de Test Créées !

## 🎯 Comptes Disponibles

### Client
```
Phone:    +212600111111
OTP:      1234
Password: 1234
Name:     Marie Dupont
Email:    marie.dupont@example.com
```

### Worker 1 - Plombier
```
Phone:    +212600222222
OTP:      1234
Password: 1234
Name:     Ahmed Mansouri
Email:    ahmed.mansouri@example.com
Visible:  Oui
Location: Casablanca (33.5731, -7.5898)
```

### Worker 2 - Plombier
```
Phone:    +212600333333
OTP:      1234
Password: 1234
Name:     Hassan Alaoui
Email:    hassan.alaoui@example.com
Visible:  Oui
Location: Casablanca (33.5850, -7.6000)
```

### Worker 3 - Électricien
```
Phone:    +212600444444
OTP:      1234
Password: 1234
Name:     Youssef Benali
Email:    youssef.benali@example.com
Visible:  Oui
Location: Casablanca (33.5700, -7.5800)
```

---

## 📋 Demandes Pré-créées

### Request 1 (ID: 6)
```
Status:      pending (En attente)
Profession:  Plombier
Description: Fuite d'eau urgente dans la cuisine. Le robinet fuit depuis ce matin.
Urgent:      Oui 🔴
Client:      Marie Dupont
Location:    33.5800, -7.5950
```

### Request 2 (ID: 7)
```
Status:      accepted (Accepté)
Profession:  Plombier
Description: Chauffe-eau en panne, plus d'eau chaude
Urgent:      Non
Client:      Marie Dupont
Worker:      Ahmed Mansouri
Location:    33.5750, -7.5900
Scheduled:   Dans 2 heures
```

---

## 🚀 Test Rapide

### Étape 1: Backend
```bash
cd e:\ghizlane\worckam_backend
php artisan serve
```
✅ Serveur sur http://127.0.0.1:8000

### Étape 2: Flutter
```bash
cd e:\ghizlane\worckam
flutter run -d chrome
```

### Étape 3: Test Client
```
1. Login: +212600111111 / OTP: 1234
2. Role: Client
3. Tab "Carte"
4. Sélectionner "Plombier"
5. Voir 2 markers (Ahmed + Hassan)
6. Cliquer sur un marker
7. "Demander cet ouvrier"
8. Remplir formulaire → Envoyer
9. Écran "Recherche d'un ouvrier..."
```

### Étape 4: Test Worker
```
1. Ouvrir autre navigateur (Edge/Incognito)
2. Login: +212600222222 / OTP: 1234
3. Role: Worker
4. Voir "Nouvelles demandes" (Request #6)
5. Badge "URGENT" orange visible
6. Cliquer sur la demande
7. "Accepter"
8. Confirmer
```

### Étape 5: Vérification
```
Retour sur Chrome (client):
→ Écran automatiquement mis à jour
→ "Demande acceptée"
→ Voir profil Ahmed
→ ✅ TEST RÉUSSI !
```

---

## 🔄 Reset & Re-seed

```bash
cd e:\ghizlane\worckam_backend
php artisan migrate:fresh
php artisan db:seed --class=TestDataSeeder
```

---

## 📊 Vérifier les Données

### Via Tinker
```bash
php artisan tinker
```

```php
// Compter
App\Models\User::count();           // 4 users
App\Models\Worker::count();         // 3 workers
App\Models\Profession::count();     // 2 professions
App\Models\ServiceRequest::count(); // 2 requests

// Voir workers
App\Models\Worker::with('user', 'profession')->get()->map(fn($w) => [
    'name' => $w->user->name,
    'profession' => $w->profession->name_fr,
    'visible' => $w->visible
]);

// Voir demandes
App\Models\ServiceRequest::with('user', 'profession')->get()->map(fn($r) => [
    'id' => $r->id,
    'status' => $r->status,
    'urgent' => $r->urgent,
    'profession' => $r->profession->name_fr,
    'client' => $r->user->name
]);
```

### Via SQL
```sql
-- Workers
SELECT 
    u.name as worker_name,
    p.name_fr as profession,
    w.visible,
    w.busy
FROM workers w
JOIN users u ON w.user_id = u.id
JOIN professions p ON w.profession_id = p.id;

-- Requests
SELECT 
    sr.id,
    sr.status,
    sr.urgent,
    p.name_fr as profession,
    u.name as client_name
FROM service_requests sr
JOIN users u ON sr.user_id = u.id
JOIN professions p ON sr.profession_id = p.id;
```

---

## 🎯 Scénarios de Test

### Scénario 1: Demande Direct (Worker pré-sélectionné)
```
✅ Login client
✅ Carte → Plombier → Marker Ahmed
✅ "Demander cet ouvrier"
✅ Formulaire avec worker pré-sélectionné
✅ Envoyer
✅ Worker Ahmed voit la demande
✅ Accepter
✅ Client notifié
```

### Scénario 2: Demande Broadcast (Tous les plombiers)
```
✅ Login client
✅ Home → "Demande rapide"
✅ Sélectionner Plombier
✅ Remplir formulaire (SANS worker spécifique)
✅ Envoyer
✅ Ahmed ET Hassan voient la demande
✅ Premier qui accepte gagne
✅ Client notifié
```

### Scénario 3: Consulter Demande Acceptée
```
✅ Login client
✅ Tab "Demandes"
✅ Voir Request #7 (déjà acceptée)
✅ Cliquer dessus
✅ Voir détails + profil Ahmed
✅ Carte avec position
```

---

## 💡 Tips

**Toggle disponibilité worker**:
```
Login worker → Home → Switch "Disponibilité"
→ Si OFF: ne reçoit plus de demandes
→ Si ON: reçoit les demandes
```

**Voir stats worker**:
```
Login worker → Home
→ "Nouvelles demandes": X demandes pending
→ "Aujourd'hui": Y jobs acceptés/in_progress
```

**Créer plus de demandes**:
```bash
php artisan tinker
```
```php
App\Models\ServiceRequest::create([
    'user_id' => 8,  // Marie
    'profession_id' => 6,  // Plombier
    'description' => 'Nouvelle fuite',
    'urgent' => true,
    'status' => 'pending',
    'latitude' => 33.58,
    'longitude' => -7.59,
    'scheduled_at' => now(),
]);
```

---

## ✅ Checklist

- [x] Backend Laravel running
- [x] Seeder executed successfully
- [x] 4 users créés (1 client + 3 workers)
- [x] 2 professions (Plombier, Électricien)
- [x] 3 workers visibles
- [x] 2 requests (1 pending, 1 accepted)
- [ ] Flutter app running
- [ ] Login client OK
- [ ] Workers visibles sur carte
- [ ] Formulaire demande fonctionne
- [ ] Worker reçoit demande
- [ ] Accept fonctionne
- [ ] Client notifié auto

---

**Prêt à tester ! 🚀**

**Durée test complet**: 3-5 minutes ⏱️
