<?php

namespace App\Controller;

use App\Entity\PushDevice;
use App\Entity\User;
use App\Repository\PushDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Enregistrement des appareils par les apps mobiles (appelé par public/native.js).
 */
class PushController extends AbstractController
{
    /** Clé de session : jeton de l'appareil courant, oublié à la déconnexion. */
    public const SESSION_TOKEN = 'push_device_token';

    #[Route('/push/register', name: 'app_push_register', methods: ['POST'])]
    public function register(Request $request, PushDeviceRepository $devices, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['status' => 'error'], 401);
        }
        if (!$this->isSameOrigin($request)) {
            return $this->json(['status' => 'error'], 403);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $platform = (string) ($data['platform'] ?? '');
        $token = trim((string) ($data['token'] ?? ''));

        if (!in_array($platform, [PushDevice::IOS, PushDevice::ANDROID], true)
            || $token === '' || strlen($token) > 255 || !preg_match('/^[A-Za-z0-9_:\-]+$/', $token)) {
            return $this->json(['status' => 'error', 'message' => 'Appareil invalide.'], 400);
        }

        // Un même téléphone peut changer de compte : le jeton suit l'utilisateur connecté.
        $device = $devices->findOneBy(['token' => $token]);
        if ($device === null) {
            $device = new PushDevice($user, $platform, $token);
            $em->persist($device);
        } else {
            $device->attachTo($user, $platform);
        }
        $em->flush();

        $request->getSession()->set(self::SESSION_TOKEN, $token);

        return $this->json(['status' => 'ok', 'enabled' => $user->isNotificationsEnabled()]);
    }

    /** Les apps chargent gribouillon.fr : un appel légitime vient toujours de la même origine. */
    private function isSameOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        return $origin === null || $origin === $request->getSchemeAndHttpHost();
    }
}
