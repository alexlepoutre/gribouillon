<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Espace « Mon compte » : profil, mot de passe, export RGPD et suppression.
 * La suppression du compte depuis l'application est exigée par l'App Store
 * (guideline 5.1.1(v)) et par Google Play.
 */
class AccountController extends AbstractController
{
    private const MIN_PASSWORD_LENGTH = 6;

    #[Route('/compte', name: 'app_account', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        return $this->render('account/index.html.twig', [
            'noteCount' => $user->getNotes()->count(),
            'checklistCount' => $user->getChecklists()->count(),
            'minPasswordLength' => self::MIN_PASSWORD_LENGTH,
        ]);
    }

    #[Route('/compte/profil', name: 'app_account_profile', methods: ['POST'])]
    public function updateProfile(Request $request, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if (!$this->isCsrfTokenValid('account_profile', (string) $request->request->get('_token'))) {
            return $this->fail('Session expirée, merci de réessayer.');
        }

        $name = trim((string) $request->request->get('displayName'));
        if ('' === $name || mb_strlen($name) > 100) {
            return $this->fail('Le nom affiché doit contenir entre 1 et 100 caractères.');
        }

        $user->setDisplayName($name);
        $em->flush();
        $this->addFlash('success', 'Nom affiché mis à jour.');

        return $this->redirectToRoute('app_account');
    }

    #[Route('/compte/mot-de-passe', name: 'app_account_password', methods: ['POST'])]
    public function changePassword(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if (!$this->isCsrfTokenValid('account_password', (string) $request->request->get('_token'))) {
            return $this->fail('Session expirée, merci de réessayer.');
        }
        if (!$hasher->isPasswordValid($user, (string) $request->request->get('current'))) {
            return $this->fail('Mot de passe actuel incorrect.');
        }

        $new = (string) $request->request->get('new');
        if (mb_strlen($new) < self::MIN_PASSWORD_LENGTH) {
            return $this->fail(sprintf('Le nouveau mot de passe doit contenir au moins %d caractères.', self::MIN_PASSWORD_LENGTH));
        }
        if ($new !== (string) $request->request->get('confirm')) {
            return $this->fail('Les deux mots de passe ne correspondent pas.');
        }

        $user->setPassword($hasher->hashPassword($user, $new));
        $em->flush();
        $this->addFlash('success', 'Mot de passe modifié.');

        return $this->redirectToRoute('app_account');
    }

    #[Route('/compte/notifications', name: 'app_account_notifications', methods: ['POST'])]
    public function notifications(Request $request, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if (!$this->isCsrfTokenValid('account_notifications', (string) $request->request->get('_token'))) {
            return $this->fail('Session expirée, merci de réessayer.');
        }

        $user->setNotificationsEnabled($request->request->getBoolean('enabled'));
        $em->flush();
        $this->addFlash('success', $user->isNotificationsEnabled() ? 'Notifications activées.' : 'Notifications désactivées.');

        return $this->redirectToRoute('app_account');
    }

    /** Droit à la portabilité (RGPD art. 20) : toutes les données du compte en JSON. */
    #[Route('/compte/export', name: 'app_account_export', methods: ['GET'])]
    public function export(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $date = static fn (?\DateTimeInterface $d) => $d?->format(\DATE_ATOM);

        $data = [
            'exportedAt' => $date(new \DateTimeImmutable()),
            'account' => [
                'email' => $user->getEmail(),
                'displayName' => $user->getDisplayName(),
                'createdAt' => $date($user->getCreatedAt()),
                'lastLoginAt' => $date($user->getLastLoginAt()),
            ],
            'notes' => array_map(static fn ($note) => [
                'title' => $note->getTitle(),
                'type' => $note->getType(),
                'text' => $note->getTextContent(),
                'canvas' => $note->getCanvasData(),
                'createdAt' => $date($note->getCreatedAt()),
                'updatedAt' => $date($note->getUpdatedAt()),
                'sharedWith' => array_map(static fn ($s) => [
                    'email' => $s->getEmail(),
                    'accepted' => $s->isAccepted(),
                ], $note->getShares()->toArray()),
            ], $user->getNotes()->toArray()),
            'checklists' => array_map(fn ($checklist) => [
                'title' => $checklist->getTitle(),
                'link' => $this->generateUrl('app_checklist_show', ['token' => $checklist->getShareToken()], UrlGeneratorInterface::ABSOLUTE_URL),
                'createdAt' => $date($checklist->getCreatedAt()),
                'updatedAt' => $date($checklist->getUpdatedAt()),
                'items' => array_map(static fn ($item) => [
                    'label' => $item->getLabel(),
                    'checked' => $item->isChecked(),
                    'addedBy' => $item->getAddedBy(),
                    'checkedBy' => $item->getCheckedBy(),
                    'assignedTo' => $item->getAssignedTo(),
                    'deleted' => $item->isDeleted(),
                    'createdAt' => $date($item->getCreatedAt()),
                ], $checklist->getItems()->toArray()),
            ], $user->getChecklists()->toArray()),
        ];

        $response = new JsonResponse($data, 200, [], false);
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'gribouillon-export-'.date('Y-m-d').'.json',
        ));

        return $response;
    }

    #[Route('/compte/supprimer', name: 'app_account_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
        Security $security,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if (!$this->isCsrfTokenValid('account_delete', (string) $request->request->get('_token'))) {
            return $this->fail('Session expirée, merci de réessayer.');
        }
        if (!$passwordHasher->isPasswordValid($user, (string) $request->request->get('password'))) {
            return $this->fail('Mot de passe incorrect : le compte n’a pas été supprimé.');
        }

        // Notes, checklists, partages et accès sont supprimés en cascade
        // (orphanRemoval côté Doctrine, ON DELETE CASCADE côté base).
        $em->remove($user);
        $em->flush();

        $security->logout(false);
        $request->getSession()->getFlashBag()->add('success', 'Votre compte et toutes vos données ont été supprimés.');

        return $this->redirectToRoute('app_login');
    }

    private function fail(string $message): Response
    {
        $this->addFlash('error', $message);

        return $this->redirectToRoute('app_account');
    }
}
