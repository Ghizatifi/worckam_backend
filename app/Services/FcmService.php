<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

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
        string $channelId = 'default'
    ): void {
        $tokensQuery = DeviceToken::query()->where('user_id', $user->id);

        if (! blank($appType)) {
            $tokensQuery->where('app_type', $appType);
        }

        $tokens = $tokensQuery->pluck('token')->filter()->all();
        $tokens = array_values(array_unique($tokens));

        if (empty($tokens)) {
            return;
        }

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
        string $channelId = 'default'
    ): array {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if (empty($tokens)) {
            return ['invalid_tokens' => []];
        }

        $projectId = (string) config('services.fcm.project_id');
        if (blank($projectId)) {
            return ['invalid_tokens' => []];
        }

        $accessToken = $this->getAccessToken();
        $priorityValue = $this->normalizePriority($priority);
        $dataNormalized = ! empty($data) ? self::normalizeDataPayload($data) : [];

        $invalidTokens = [];

        foreach ($tokens as $token) {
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
                    continue;
                }

                if ($this->isInvalidTokenResponse($response)) {
                    $invalidTokens[] = $token;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        $invalidTokens = array_values(array_unique($invalidTokens));
        if (! empty($invalidTokens)) {
            DeviceToken::query()->whereIn('token', $invalidTokens)->delete();
        }

        return ['invalid_tokens' => $invalidTokens];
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
            throw new \RuntimeException('FCM: définissez FCM_CREDENTIALS (chemin vers le fichier JSON du compte de service).');
        }

        $configured = (string) $configured;

        if (is_file($configured) && is_readable($configured)) {
            return $configured;
        }

        $relativeToBase = base_path(trim($configured, '/'));
        if (is_file($relativeToBase) && is_readable($relativeToBase)) {
            return $relativeToBase;
        }

        throw new \RuntimeException(
            'FCM: fichier introuvable ou illisible. Vérifiez FCM_CREDENTIALS: '.$configured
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
