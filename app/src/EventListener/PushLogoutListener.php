<?php

namespace App\EventListener;

use App\Controller\PushController;
use App\Repository\PushDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Déconnexion depuis l'app : le téléphone ne reçoit plus les notifications
 * du compte qui vient de se déconnecter.
 */
#[AsEventListener(priority: 64)]
final class PushLogoutListener
{
    public function __construct(
        private readonly PushDeviceRepository $devices,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(LogoutEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->hasSession()) {
            return;
        }

        $token = $request->getSession()->get(PushController::SESSION_TOKEN);
        if (!is_string($token) || $token === '') {
            return;
        }

        $device = $this->devices->findOneBy(['token' => $token]);
        if ($device !== null) {
            $this->em->remove($device);
            $this->em->flush();
        }
    }
}
