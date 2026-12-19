<?php

namespace App\Push;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Envoi direct vers Apple Push Notification service (HTTP/2, jeton JWT ES256
 * signé avec la clé .p8 du compte développeur).
 * https://developer.apple.com/documentation/usernotifications/sending-notification-requests-to-apns
 */
class ApnsSender
{
    private const HOSTS = [
        'production' => 'https://api.push.apple.com',
        'sandbox' => 'https://api.sandbox.push.apple.com',
    ];

    private ?string $jwt = null;
    private int $jwtIssuedAt = 0;

    public function __construct(
        #[Autowire('%env(APNS_KEY_ID)%')] private readonly string $keyId,
        #[Autowire('%env(APPLE_TEAM_ID)%')] private readonly string $teamId,
        #[Autowire('%env(resolve:APNS_AUTH_KEY_PATH)%')] private readonly string $keyPath,
        #[Autowire('%env(MOBILE_APP_ID)%')] private readonly string $topic,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->keyId !== '' && $this->teamId !== '' && $this->keyPath !== '' && is_readable($this->keyPath);
    }

    public function send(string $token, string $environment, PushMessage $message): SendResult
    {
        $payload = [
            'aps' => [
                'alert' => ['title' => $message->title, 'body' => $message->body],
                'sound' => 'default',
            ],
            'url' => $message->url,
        ];
        if ($message->thread) {
            $payload['aps']['thread-id'] = $message->thread;
        }

        $host = self::HOSTS[$environment] ?? self::HOSTS['production'];
        $ch = curl_init($host.'/3/device/'.rawurlencode($token));
        curl_setopt_array($ch, [
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, \JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'authorization: bearer '.$this->jwt(),
                'apns-topic: '.$this->topic,
                'apns-push-type: alert',
                'apns-priority: 10',
                'content-type: application/json',
            ],
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($status === 200) {
            return SendResult::Sent;
        }

        $reason = is_string($body) ? (json_decode($body, true)['reason'] ?? '') : '';
        // BadDeviceToken : jeton d'un autre environnement (sandbox/production) ou invalide.
        if ($status === 410 || in_array($reason, ['BadDeviceToken', 'Unregistered', 'DeviceTokenNotForTopic'], true)) {
            return SendResult::InvalidToken;
        }

        $this->logger->warning('APNs : échec d’envoi vers {device} ({status} {reason})', ['status' => $status, 'reason' => $reason, 'error' => $error, 'device' => substr($token, 0, 8)]);

        return SendResult::Failed;
    }

    /** Jeton d'authentification, valable 1 h côté Apple : renouvelé toutes les 50 min. */
    private function jwt(): string
    {
        if ($this->jwt !== null && time() - $this->jwtIssuedAt < 3000) {
            return $this->jwt;
        }

        $header = $this->base64Url(json_encode(['alg' => 'ES256', 'kid' => $this->keyId]));
        $claims = $this->base64Url(json_encode(['iss' => $this->teamId, 'iat' => time()]));
        $key = openssl_pkey_get_private((string) file_get_contents($this->keyPath));
        if ($key === false || !openssl_sign($header.'.'.$claims, $der, $key, \OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('APNs : clé .p8 illisible ('.$this->keyPath.')');
        }

        $this->jwtIssuedAt = time();

        return $this->jwt = $header.'.'.$claims.'.'.$this->base64Url($this->derToRaw($der));
    }

    /** OpenSSL produit une signature ECDSA en DER ; JWT attend r||s (2 × 32 octets). */
    private function derToRaw(string $der): string
    {
        $offset = 3 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $rLength = ord($der[$offset]);
        $r = substr($der, $offset + 1, $rLength);
        $offset += 1 + $rLength + 1;
        $sLength = ord($der[$offset]);
        $s = substr($der, $offset + 1, $sLength);

        return str_pad(ltrim($r, "\x00"), 32, "\x00", \STR_PAD_LEFT)
            .str_pad(ltrim($s, "\x00"), 32, "\x00", \STR_PAD_LEFT);
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
