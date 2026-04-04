<?php

namespace App\Console\Commands;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Commande temporaire : test FCM en production sans tinker.
 * Usage : php artisan fcm:test {userId} {appType}
 */
class FcmTestCommand extends Command
{
    protected $signature = 'fcm:test {userId : ID utilisateur} {appType : customer ou worker}';

    protected $description = '[Temporaire] Envoie une notification FCM de test à un utilisateur.';

    public function handle(FcmService $fcmService): int
    {
        $userId = (int) $this->argument('userId');
        $appType = (string) $this->argument('appType');

        Log::info('[fcm:test] démarrage', [
            'user_id' => $userId,
            'app_type' => $appType,
        ]);

        $this->line("[fcm:test] userId={$userId} appType={$appType}");

        if (! in_array($appType, ['customer', 'worker'], true)) {
            $this->error('appType doit être : customer ou worker.');
            Log::warning('[fcm:test] appType invalide', ['app_type' => $appType]);

            return self::FAILURE;
        }

        $user = User::query()->find($userId);
        if ($user === null) {
            $this->error("Utilisateur #{$userId} introuvable.");
            Log::warning('[fcm:test] user introuvable', ['user_id' => $userId]);

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Utilisateur trouvé : id=%d, name=%s, phone=%s',
            $user->id,
            $user->name ?? '',
            $user->phone ?? ''
        ));

        Log::info('[fcm:test] utilisateur chargé', [
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
        ]);

        $tokenCount = DeviceToken::query()
            ->where('user_id', $user->id)
            ->where('app_type', $appType)
            ->count();

        $this->info("Nombre de device tokens (app_type={$appType}) : {$tokenCount}");
        Log::info('[fcm:test] tokens', [
            'user_id' => $user->id,
            'app_type' => $appType,
            'token_count' => $tokenCount,
        ]);

        if ($tokenCount === 0) {
            $this->warn('Aucun token : FcmService::sendToUser ne fera aucun appel FCM (voir aussi [fcm] dans laravel.log).');
            Log::warning('[fcm:test] arrêt — aucun token', [
                'user_id' => $user->id,
                'app_type' => $appType,
            ]);

            return self::FAILURE;
        }

        $data = [
            'type' => 'test_notification',
            'deep_link' => '/notifications',
        ];

        try {
            $fcmService->sendToUser(
                $user,
                'Test notification',
                'Ceci est un test FCM',
                $data,
                $appType,
                'high',
                'urgent_jobs'
            );
        } catch (\Throwable $e) {
            $this->error('Erreur FCM : '.$e->getMessage());
            Log::error('[fcm:test] exception', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return self::FAILURE;
        }

        $this->info('Envoi demandé avec succès (aucune exception).');
        $this->line('Détail par token : laravel.log → [fcm] sendToUser, [fcm] message envoyé ou [fcm] réponse HTTP non OK.');
        Log::info('[fcm:test] terminé sans exception', [
            'user_id' => $user->id,
            'app_type' => $appType,
            'token_count' => $tokenCount,
        ]);

        return self::SUCCESS;
    }
}
