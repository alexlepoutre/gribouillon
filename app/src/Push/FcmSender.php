<?php

namespace App\Push;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Envoi vers Firebase Cloud Messaging (API HTTP v1), authentifié par le compte
 * de service du projet Firebase (fichier JSON).
 * https://firebase.google.com/docs/cloud-messaging/send-message
 */
class FcmSender
{
    private ?array $account = null;
    private ?string $accessToken = null;
    private int $accessTokenExpiresAt = 0;

    public function __construct(
        #[Autowire('%env(resolve:FCM_SERVICE_ACCOUNT_PATH)%')] private readonly string $serviceAccountPath,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->serviceAccountPath !== '' && is_readable($this->serviceAccountPath);
    }

    public function send(string $token, PushMessage $message): SendResult
    {
        $account = $this->account();
        $android = [
            'priority' => 'HIGH',
            'notification' => [
                'icon' => 'ic_stat_notify',
                'color' => '#4F46E5',
                'channel_id' => 'gribouillon',
            ],
        ];
        if ($message->thread) {
            $android['notification']['tag'] = $message->thread;
        }

        [$status, $body] = $this->post(
            'https://fcm.googleapis.com/v1/projects/'.$account['project_id'].'/messages:send',
            json_encode(['message' => [
                'token' => $token,
                'notification' => ['title' => $message->title, 'body' => $message->body],
                'data' => ['url' => $message->url],
                'android' => $android,
            ]], \JSON_UNESCAPED_UNICODE),
            ['authorization: Bearer '.$this->accessToken(), 'content-type: application/json'],
        );

        if ($status === 200) {
            return SendResult::Sent;
        }

        $error = json_decode((string) $body, true)['error'] ?? [];
        $code = '';
        foreach ($error['details'] ?? [] as $detail) {
            $code = $detail['errorCode'] ?? $code;
        }
        if ($status === 404 || $code === 'UNREGISTERED' || ($status === 400 && $code === 'INVALID_ARGUMENT')) {
            return SendResult::InvalidToken;
        }

        $this->logger->warning('FCM : échec d’envoi ({status} {error})', ['status' => $status, 'error' => $error['message'] ?? $body]);

        return SendResult::Failed;
    }

    private function account(): array
    {
        return $this->account ??= json_decode((string) file_get_contents($this->serviceAccountPath), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** Jeton OAuth2 (1 h) obtenu en échange d'un JWT signé par le compte de service. */
    private function accessToken(): string
    {
        if ($this->accessToken !== null && time() < $this->accessTokenExpiresAt - 300) {
            return $this->accessToken;
        }

        $account = $this->account();
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64Url(json_encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        if (!openssl_sign($header.'.'.$claims, $signature, $account['private_key'], \OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('FCM : clé du compte de service illisible');
        }

        [$status, $body] = $this->post('https://oauth2.googleapis.com/token', http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $header.'.'.$claims.'.'.$this->base64Url($signature),
        ]), ['content-type: application/x-www-form-urlencoded']);

        $data = json_decode((string) $body, true);
        if ($status !== 200 || empty($data['access_token'])) {
            throw new \RuntimeException('FCM : authentification refusée ('.$status.')');
        }

        $this->accessTokenExpiresAt = $now + (int) ($data['expires_in'] ?? 3600);

        return $this->accessToken = $data['access_token'];
    }

    /** @return array{0: int, 1: string|false} */
    private function post(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, $response];
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
