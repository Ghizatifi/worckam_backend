<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmService
{
    private ?string $cachedAccessToken = null;

    private ?int $cachedAccessTokenExpiresAt = null;

    /**
     * Envoie une notification FCM HTTP v1 à tous les device tokens du user (doublons ignorés).
     * Peut être appelé depuis un job : injecter FcmService via le conteneur.
     */
    public function sendToUser(
        User $user,
        string $title,
        string $body,
        array $data = [],
        ?string $appType = null,
        string $priority = 'high',
        string $channelId = 'urgent_jobs'
    ): void {
        $tokensQuery = DeviceToken::query()->where('user_id', $user->id);

        if (! blank($appType)) {
            $tokensQuery->where('app_type', $appType);
        }

        $tokens = $tokensQuery->pluck('token')->filter()->all();
        $tokens = array_values(array_unique($tokens));

        if (empty($tokens)) {
            Log::warning('[fcm] sendToUser: aucun device token', [
                'user_id' => $user->id,
                'app_type_filter' => $appType,
            ]);

            return;
        }

        Log::info('[fcm] sendToUser', [
            'user_id' => $user->id,
            'app_type_filter' => $appType,
            'token_count' => count($tokens),
        ]);

        $this->sendToTokens(
            $tokens,
            ['title' => $title, 'body' => $body],
            $data,
            $priority,
            $channelId
        );
    }

    /**
     * Normalise le payload `data` pour l’API FCM (toutes les valeurs en chaînes).
     * Réutilisable depuis un job avant d’appeler sendToTokens.
     *
     * @return array<string, string>
     */
    public static function normalizeDataPayload(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }

            $k = (string) $key;

            if (is_bool($value)) {
                $out[$k] = $value ? '1' : '0';

                continue;
            }

            if (is_scalar($value)) {
                $out[$k] = (string) $value;

                continue;
            }

            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
            $out[$k] = $encoded !== false ? $encoded : '';
        }

        return $out;
    }

    /**
     * Envoi vers https://fcm.googleapis.com/v1/projects/{project_id}/messages:send (une requête par token).
     *
     * @return array{invalid_tokens: array<int, string>}
     */
    public function sendToTokens(
        array $tokens,
        array $notification = [],
        array $data = [],
        string $priority = 'high',
        string $channelId = 'urgent_jobs'
    ): array {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if (empty($tokens)) {
            return ['invalid_tokens' => []];
        }

        $projectId = $this->resolveProjectId();
        if (blank($projectId)) {
            Log::error('[fcm] configuration: aucun project_id utilisable — aucun envoi FCM', [
                'FCM_PROJECT_ID_env' => config('services.fcm.project_id') ?: '(vide)',
                'hint' => 'Définissez FCM_PROJECT_ID dans .env (ID Firebase) ou assurez-vous que le JSON credentials contient la clé project_id, puis php artisan config:clear.',
            ]);

            return ['invalid_tokens' => []];
        }

        try {
            $resolvedCredentialsPath = $this->resolveCredentialsFilePath();
            Log::info('[fcm] configuration: prêt pour envoi', [
                'project_id' => $projectId,
                'credentials_path' => $resolvedCredentialsPath,
            ]);
        } catch (\Throwable $e) {
            Log::error('[fcm] configuration: credentials invalides — aucun envoi', [
                'message' => $e->getMessage(),
            ]);

            return ['invalid_tokens' => []];
        }

        $accessToken = $this->getAccessToken();
        $priorityValue = $this->normalizePriority($priority);
        $dataNormalized = ! empty($data) ? self::normalizeDataPayload($data) : [];

        $invalidTokens = [];

        foreach ($tokens as $token) {
            $tokenPreview = strlen($token) > 12 ? substr($token, 0, 6).'…'.substr($token, -4) : $token;

            try {
                $response = $this->sendSingle(
                    $accessToken,
                    $projectId,
                    $token,
                    $notification,
                    $dataNormalized,
                    $priorityValue,
                    $channelId
                );

                if ($response->successful()) {
                    Log::info('[fcm] message envoyé', ['token' => $tokenPreview]);

                    continue;
                }

                Log::warning('[fcm] réponse HTTP non OK', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'token' => $tokenPreview,
                ]);

                if ($this->isInvalidTokenResponse($response)) {
                    $invalidTokens[] = $token;
                }
            } catch (\Throwable $e) {
                Log::warning('[fcm] exception envoi', [
                    'message' => $e->getMessage(),
                    'token' => $tokenPreview,
                ]);
            }
        }

        $invalidTokens = array_values(array_unique($invalidTokens));
        if (! empty($invalidTokens)) {
            DeviceToken::query()->whereIn('token', $invalidTokens)->delete();
            Log::info('[fcm] tokens invalides supprimés', ['count' => count($invalidTokens)]);
        }

        return ['invalid_tokens' => $invalidTokens];
    }

    /**
     * FCM_PROJECT_ID ou clé `project_id` du JSON compte de service (même fichier que FCM_CREDENTIALS).
     */
    private function resolveProjectId(): string
    {
        $fromEnv = (string) (config('services.fcm.project_id') ?? '');
        if (! blank($fromEnv)) {
            Log::debug('[fcm] configuration: project_id source=.env (FCM_PROJECT_ID)', [
                'project_id' => $fromEnv,
            ]);

            return $fromEnv;
        }

        try {
            $decoded = $this->loadServiceAccountFromCredentialsFile();
            $pid = $decoded['project_id'] ?? null;
            if (blank($pid)) {
                Log::error('[fcm] configuration: le fichier credentials ne contient pas project_id', [
                    'hint' => 'Ajoutez FCM_PROJECT_ID dans .env ou utilisez un JSON compte de service Firebase contenant project_id.',
                ]);

                return '';
            }

            Log::debug('[fcm] configuration: project_id source=credentials JSON (clé project_id)', [
                'project_id' => (string) $pid,
            ]);

            return (string) $pid;
        } catch (\Throwable $e) {
            Log::error('[fcm] configuration: impossible de lire project_id (credentials manquants ou invalides)', [
                'message' => $e->getMessage(),
                'hint' => 'Définissez FCM_CREDENTIALS dans .env (chemin absolu ou relatif à la racine Laravel) et FCM_PROJECT_ID si besoin, puis php artisan config:clear.',
            ]);

            return '';
        }
    }

    /**
     * POST https://fcm.googleapis.com/v1/projects/{project_id}/messages:send
     *
     * @param  array<string, string>  $data  Déjà normalisé (clés et valeurs string).
     */
    private function sendSingle(
        string $accessToken,
        string $projectId,
        string $token,
        array $notification,
        array $data,
        string $priorityValue,
        string $channelId
    ): Response {
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        $payload = [
            'message' => [
                'token' => $token,
                'android' => [
                    'priority' => $priorityValue,
                    'notification' => [
                        'channel_id' => $channelId,
                    ],
                ],
            ],
        ];

        if (! empty($notification)) {
            $title = $notification['title'] ?? null;
            $body = $notification['body'] ?? null;

            $notificationPayload = [];
            if (! blank($title)) {
                $notificationPayload['title'] = (string) $title;
            }
            if (! blank($body)) {
                $notificationPayload['body'] = (string) $body;
            }

            if (! empty($notificationPayload)) {
                $payload['message']['notification'] = $notificationPayload;
            }
        }

        if (! empty($data)) {
            $payload['message']['data'] = $data;
        }

        return Http::withToken($accessToken)
            ->acceptJson()
            ->post($endpoint, $payload);
    }

    private function isInvalidTokenResponse(Response $response): bool
    {
        try {
            $json = $response->json();
            $status = data_get($json, 'error.status');
            $message = data_get($json, 'error.message');

            $detailCodes = [];
            $details = data_get($json, 'error.details', []);
            if (is_array($details)) {
                foreach ($details as $detail) {
                    if (is_array($detail) && isset($detail['errorCode'])) {
                        $detailCodes[] = (string) $detail['errorCode'];
                    }
                }
            }

            $statusLower = $status ? mb_strtolower((string) $status) : '';
            $messageLower = $message ? mb_strtolower((string) $message) : '';
            $detailLower = array_map(static fn ($v) => mb_strtolower((string) $v), $detailCodes);

            $invalidStatus = in_array($statusLower, ['unregistered', 'not_found'], true);
            $invalidDetail = in_array('unregistered', $detailLower, true)
                || in_array('registration-token-not-registered', $detailLower, true);

            $invalidMessage = str_contains($messageLower, 'unregistered')
                || str_contains($messageLower, 'not registered')
                || str_contains($messageLower, 'registration-token-not-registered');

            return $invalidStatus || $invalidDetail || $invalidMessage;
        } catch (\Throwable) {
            return false;
        }
    }

    private function normalizePriority(string $priority): string
    {
        $p = mb_strtolower(trim($priority));

        return match ($p) {
            'high' => 'HIGH',
            'low', 'normal', 'default' => 'NORMAL',
            default => 'HIGH',
        };
    }

    private function getAccessToken(): string
    {
        $now = time();
        if (! blank($this->cachedAccessToken) && $this->cachedAccessTokenExpiresAt && $this->cachedAccessTokenExpiresAt - 60 > $now) {
            return $this->cachedAccessToken;
        }

        $serviceAccount = $this->loadServiceAccountFromCredentialsFile();
        $privateKey = $serviceAccount['private_key'] ?? null;
        $clientEmail = $serviceAccount['client_email'] ?? null;

        if (blank($privateKey) || blank($clientEmail)) {
            throw new \RuntimeException('FCM: fichier JSON de compte de service invalide (client_email ou private_key manquant).');
        }

        $jwt = $this->buildJwtAssertion((string) $clientEmail, (string) $privateKey);

        $response = Http::asForm()
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('FCM: échec obtention du jeton OAuth2.');
        }

        $json = $response->json();
        $accessToken = $json['access_token'] ?? null;
        $expiresIn = (int) ($json['expires_in'] ?? 3600);

        if (blank($accessToken)) {
            throw new \RuntimeException('FCM: réponse OAuth2 invalide.');
        }

        $this->cachedAccessToken = (string) $accessToken;
        $this->cachedAccessTokenExpiresAt = $now + $expiresIn;

        return $this->cachedAccessToken;
    }

    private function loadServiceAccountFromCredentialsFile(): array
    {
        $path = $this->resolveCredentialsFilePath();

        $contents = @file_get_contents($path);
        if ($contents === false || $contents === '') {
            throw new \RuntimeException('FCM: impossible de lire le fichier de credentials: '.$path);
        }

        $decoded = json_decode($contents, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('FCM: le fichier de credentials n’est pas un JSON valide.');
        }

        return $decoded;
    }

    private function resolveCredentialsFilePath(): string
    {
        $configured = config('services.fcm.credentials');
        if (blank($configured)) {
            Log::error('[fcm] configuration: FCM_CREDENTIALS non défini', [
                'config_key' => 'services.fcm.credentials',
                'hint' => 'Dans .env : FCM_CREDENTIALS=/chemin/vers/firebase-adminsdk-xxx.json (ou storage/app/... relatif à la racine du projet), puis php artisan config:clear.',
            ]);
            throw new \RuntimeException(
                'FCM: FCM_CREDENTIALS non défini. Ajoutez la variable dans .env (voir services.fcm.credentials) et exécutez php artisan config:clear.'
            );
        }

        $configured = (string) $configured;

        if (is_file($configured) && is_readable($configured)) {
            $real = realpath($configured) ?: $configured;
            Log::debug('[fcm] configuration: fichier credentials résolu (chemin absolu tel que fourni)', [
                'path' => $real,
            ]);

            return $configured;
        }

        $relativeToBase = base_path(trim($configured, '/'));
        if (is_file($relativeToBase) && is_readable($relativeToBase)) {
            $real = realpath($relativeToBase) ?: $relativeToBase;
            Log::debug('[fcm] configuration: fichier credentials résolu (relatif à base_path)', [
                'env_value' => $configured,
                'path' => $real,
            ]);

            return $relativeToBase;
        }

        Log::error('[fcm] configuration: fichier credentials introuvable ou illisible', [
            'FCM_CREDENTIALS_env' => $configured,
            'tried_as_absolute_path' => $configured,
            'tried_via_base_path' => $relativeToBase,
            'laravel_base_path' => base_path(),
            'hint' => 'Vérifiez que le fichier existe, que PHP peut le lire (droits), et que le chemin est correct après config:clear.',
        ]);

        throw new \RuntimeException(
            'FCM: fichier credentials introuvable ou illisible. Valeur FCM_CREDENTIALS='.$configured
            .' — essayé aussi base_path: '.$relativeToBase
        );
    }

    private function buildJwtAssertion(string $clientEmail, string $privateKey): string
    {
        $privateKey = str_replace("\\n", "\n", $privateKey);

        $now = time();
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];

        $claim = [
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $segments = [
            $this->base64UrlEncode(json_encode($header, JSON_UNESCAPED_UNICODE)),
            $this->base64UrlEncode(json_encode($claim, JSON_UNESCAPED_UNICODE)),
        ];

        $signingInput = implode('.', $segments);

        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (! $ok) {
            throw new \RuntimeException('FCM: signature JWT impossible.');
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }
}
