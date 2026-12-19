<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        // Arrivée depuis un lien d'invitation : l'email invité est pré-rempli et
        // transmis au formulaire d'inscription.
        $invitedEmail = $this->invitedEmail($request);

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername() ?: $invitedEmail,
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'invitedEmail' => $invitedEmail,
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $user = new User();
        if ($invitedEmail = $this->invitedEmail($request)) {
            $user->setEmail($invitedEmail);
        }
        $form = $this->createForm(RegistrationType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword(
                $passwordHasher->hashPassword($user, $form->get('plainPassword')->getData())
            );
            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', 'Compte créé avec succès ! Connectez-vous.');

            return $this->redirectToRoute('app_login', ['email' => $user->getEmail()]);
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
            'invitedEmail' => $invitedEmail ?? null,
        ]);
    }

    /** Email valide passé en query string par un lien d'invitation, le cas échéant. */
    private function invitedEmail(Request $request): ?string
    {
        $email = mb_strtolower(trim((string) $request->query->get('email')));

        return $email !== '' && filter_var($email, \FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
