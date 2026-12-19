<?php

namespace App\EventListener;

use App\Entity\User;
use App\Repository\NoteShareRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener(event: LoginSuccessEvent::class)]
class LoginSuccessListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private NoteShareRepository $noteShares,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }

        $user->setLastLoginAt(new \DateTimeImmutable());

        // Invitations reçues avant l'existence du compte : elles sont rattachées
        // dès la première connexion, les notes apparaissent alors dans
        // « Partagées avec moi ».
        foreach ($this->noteShares->findPendingForEmail((string) $user->getEmail()) as $share) {
            $share->accept($user);
        }

        $this->entityManager->flush();
    }
}
