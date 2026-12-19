<?php

namespace App\Push;

use App\Entity\PushDevice;
use App\Entity\User;
use App\Repository\PushDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Notifications push vers les apps mobiles.
 *
 * Les messages sont mis en file pendant la requête puis envoyés à `kernel.terminate`,
 * c'est-à-dire après que la réponse est partie : un appel à APNs/FCM lent ou en
 * échec ne ralentit jamais l'utilisateur.
 */
class PushNotifier implements EventSubscriberInterface
{
    /** @var array<int, array{users: User[], message: PushMessage}> */
    private array $queue = [];

    public function __construct(
        private readonly PushDeviceRepository $devices,
        private readonly ApnsSender $apns,
        private readonly FcmSender $fcm,
        private readonly EntityManagerInterface $em,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'flush'];
    }

    /**
     * @param iterable<User|null> $recipients
     * @param User|null           $actor      auteur de l'action, jamais notifié
     * @param int                 $throttle   secondes minimum entre deux notifications
     *                                        du même sujet (`$message->thread`) pour un destinataire
     */
    public function notify(iterable $recipients, PushMessage $message, ?User $actor = null, int $throttle = 0): void
    {
        $users = [];
        foreach ($recipients as $user) {
            if (!$user instanceof User || $user->getId() === null || isset($users[$user->getId()])) {
                continue;
            }
            if ($actor !== null && $user->getId() === $actor->getId()) {
                continue;
            }
            if ($throttle > 0 && $message->thread !== null && !$this->acquire($message->thread, $user, $throttle)) {
                continue;
            }
            $users[$user->getId()] = $user;
        }

        if ($users) {
            $this->queue[] = ['users' => array_values($users), 'message' => $message];
        }
    }

    public function flush(): void
    {
        if (!$this->queue || (!$this->apns->isConfigured() && !$this->fcm->isConfigured())) {
            $this->queue = [];

            return;
        }

        $queue = $this->queue;
        $this->queue = [];
        $stale = [];

        foreach ($queue as ['users' => $users, 'message' => $message]) {
            foreach ($this->devices->findForUsers($users) as $device) {
                try {
                    if ($this->sendTo($device, $message) === SendResult::InvalidToken) {
                        $stale[] = $device;
                    }
                } catch (\Throwable $e) {
                    $this->logger->error('Push : '.$e->getMessage());
                }
            }
        }

        if ($stale) {
            foreach ($stale as $device) {
                $this->em->remove($device);
            }
            $this->em->flush();
        }
    }

    private function sendTo(PushDevice $device, PushMessage $message): SendResult
    {
        if ($device->getPlatform() === PushDevice::ANDROID) {
            return $this->fcm->isConfigured() ? $this->fcm->send($device->getToken(), $message) : SendResult::Failed;
        }

        if (!$this->apns->isConfigured()) {
            return SendResult::Failed;
        }

        $result = $this->apns->send($device->getToken(), $device->getEnvironment(), $message);
        if ($result === SendResult::InvalidToken) {
            // Build Xcode de développement : son jeton n'est valable qu'en sandbox (et inversement).
            $other = $device->getEnvironment() === 'production' ? 'sandbox' : 'production';
            $result = $this->apns->send($device->getToken(), $other, $message);
            if ($result === SendResult::Sent) {
                $device->setEnvironment($other);
                $this->em->flush();
            }
        }

        return $result;
    }

    /** Vrai si aucune notification de ce sujet n'est partie vers ce destinataire récemment. */
    private function acquire(string $thread, User $user, int $seconds): bool
    {
        $item = $this->cache->getItem('push_'.md5($thread.'|'.$user->getId()));
        if ($item->isHit()) {
            return false;
        }
        $item->set(true)->expiresAfter($seconds);
        $this->cache->save($item);

        return true;
    }
}
