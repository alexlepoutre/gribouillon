<?php

namespace App\Controller;

use App\Entity\Note;
use App\Entity\NoteShare;
use App\Entity\User;
use App\Repository\NoteShareRepository;
use App\Push\PushMessage;
use App\Push\PushNotifier;
use App\Repository\UserRepository;
use App\Service\NoteInvitationMailer;
use App\Service\NoteMerger;
use App\Service\NotePresence;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Invitation par email et édition simultanée d'une note.
 */
class NoteCollaborationController extends AbstractController
{
    /** Délai minimal entre deux écritures de « vu le » pour un collaborateur. */
    private const LAST_SEEN_THROTTLE = 60;

    // --- Invitation (propriétaire uniquement) ---

    /**
     * Indique si l'email saisi correspond déjà à un compte, pendant la frappe.
     */
    #[Route('/note/{id}/invite/lookup', name: 'app_note_invite_lookup', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function lookup(Note $note, Request $request, UserRepository $users, NoteShareRepository $shares): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $email = $this->normalizeEmail((string) $request->query->get('email'));
        if ($email === null) {
            return $this->json(['valid' => false]);
        }

        if ($email === mb_strtolower((string) $this->getUser()->getEmail())) {
            return $this->json(['valid' => false, 'self' => true]);
        }

        $existing = $shares->findOneByNoteAndEmail($note, $email);
        $user = $users->findOneBy(['email' => $email]);

        return $this->json([
            'valid' => true,
            'exists' => $user !== null,
            'displayName' => $user?->getDisplayName(),
            'alreadyInvited' => $existing !== null,
        ]);
    }

    #[Route('/note/{id}/invite', name: 'app_note_invite', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function invite(
        Note $note,
        Request $request,
        UserRepository $users,
        NoteShareRepository $shares,
        EntityManagerInterface $em,
        NoteInvitationMailer $mailer,
        PushNotifier $push,
    ): JsonResponse {
        $this->denyUnlessOwner($note);

        $data = json_decode($request->getContent(), true) ?? [];
        $this->denyUnlessCsrfValid($note, (string) ($data['_token'] ?? ''));

        $email = $this->normalizeEmail((string) ($data['email'] ?? ''));

        if ($email === null) {
            return $this->json(['status' => 'error', 'message' => 'Adresse email invalide.'], 400);
        }
        if ($email === mb_strtolower((string) $this->getUser()->getEmail())) {
            return $this->json(['status' => 'error', 'message' => 'Cette note est déjà la vôtre.'], 400);
        }

        $share = $shares->findOneByNoteAndEmail($note, $email);
        $alreadyInvited = $share !== null;

        if ($share === null) {
            $share = new NoteShare();
            $share->setEmail($email);
            $note->addShare($share);
            $em->persist($share);
        }

        // Un compte existe déjà : la note rejoint tout de suite ses notes
        // partagées, le lien ne sert plus qu'à l'ouvrir directement.
        $invitedUser = $users->findOneBy(['email' => $email]);
        if ($invitedUser !== null && $share->getUser() === null) {
            $share->accept($invitedUser);
        }

        $em->flush();

        $link = $this->inviteUrl($share);
        $sent = $alreadyInvited ? false : $mailer->send($share, $link);

        if ($invitedUser !== null && !$alreadyInvited) {
            $push->notify([$invitedUser], new PushMessage(
                'Nouvelle note partagée',
                sprintf('%s vous a invité sur « %s »', $this->getUser()->getDisplayName(), $note->getTitle()),
                '/note/'.$note->getId(),
                'note-'.$note->getId(),
            ));
        }

        return $this->json([
            'status' => 'ok',
            'alreadyInvited' => $alreadyInvited,
            'exists' => $invitedUser !== null,
            'displayName' => $invitedUser?->getDisplayName(),
            'email' => $email,
            'link' => $link,
            'mailSent' => $sent,
            'mailerEnabled' => $mailer->isEnabled(),
            'collaborators' => $this->serializeShares($note),
        ]);
    }

    #[Route('/note/{id}/share/{shareId}/revoke', name: 'app_note_share_revoke', requirements: ['id' => '\d+', 'shareId' => '\d+'], methods: ['POST'])]
    public function revoke(Note $note, int $shareId, Request $request, NoteShareRepository $shares, EntityManagerInterface $em): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $data = json_decode($request->getContent(), true) ?? [];
        $this->denyUnlessCsrfValid($note, (string) ($data['_token'] ?? ''));

        $share = $shares->find($shareId);
        if ($share === null || $share->getNote() !== $note) {
            throw $this->createNotFoundException();
        }

        $note->removeShare($share);
        $em->remove($share);
        $em->flush();

        return $this->json(['status' => 'ok', 'collaborators' => $this->serializeShares($note)]);
    }

    #[Route('/note/{id}/collaborators', name: 'app_note_collaborators', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function collaborators(Note $note): JsonResponse
    {
        $this->denyUnlessOwner($note);

        return $this->json(['collaborators' => $this->serializeShares($note)]);
    }

    // --- Réception de l'invitation ---

    #[Route('/note/invite/{token}', name: 'app_note_invite_accept', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['GET'])]
    public function accept(string $token, NoteShareRepository $shares, EntityManagerInterface $em, Request $request): Response
    {
        $share = $shares->findOneBy(['token' => $token]);
        if ($share === null) {
            throw $this->createNotFoundException('Cette invitation n\'existe plus.');
        }

        $note = $share->getNote();
        $user = $this->getUser();

        if (!$user instanceof User) {
            // On repasse par ce lien après connexion ou inscription : c'est lui
            // qui donne l'accès. Renvoyer droit sur la note laisserait une page
            // « accès refusé » à qui s'inscrit avec une autre adresse.
            $request->getSession()->set(
                '_security.main.target_path',
                $this->inviteUrl($share)
            );
            $this->addFlash('success', sprintf(
                'Vous êtes invité·e à collaborer sur « %s ». Connectez-vous avec %s, ou créez votre compte avec cette adresse, pour y accéder.',
                $note->getTitle(),
                $share->getEmail()
            ));

            return $this->redirectToRoute('app_login', ['email' => $share->getEmail()]);
        }

        $sameEmail = mb_strtolower((string) $user->getEmail()) === $share->getEmail();
        if (!$sameEmail && $share->getUser() !== $user) {
            $this->addFlash('error', sprintf(
                'Cette invitation a été envoyée à %s, or vous êtes connecté·e en tant que %s. Demandez une invitation à cette adresse, ou déconnectez-vous puis rouvrez le lien.',
                $share->getEmail(),
                $user->getEmail()
            ));

            return $this->redirectToRoute('app_dashboard');
        }

        if (!$share->isAccepted()) {
            $share->accept($user);
            $em->flush();
        }

        $this->addFlash('success', sprintf('« %s » est maintenant dans vos notes partagées.', $note->getTitle()));

        return $this->redirectToRoute('app_note_edit', ['id' => $note->getId()]);
    }

    // --- Édition simultanée ---

    /**
     * Un cycle de synchronisation : le client envoie son état et la base sur
     * laquelle il l'a construit, le serveur fusionne et renvoie l'état commun.
     */
    #[Route('/note/{id}/sync', name: 'app_note_sync', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sync(
        Note $note,
        Request $request,
        NoteMerger $merger,
        NotePresence $presence,
        EntityManagerInterface $em,
        PushNotifier $push,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['status' => 'auth_required'], 401);
        }
        if (!$note->isEditableBy($user)) {
            throw $this->createAccessDeniedException();
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $clientVersion = (int) ($data['version'] ?? -1);
        $upToDate = $clientVersion === $note->getVersion();

        $serverTitle = (string) $note->getTitle();
        $clientTitle = $this->clampTitle((string) ($data['title'] ?? $serverTitle));
        $baseTitle = (string) ($data['baseTitle'] ?? $serverTitle);
        $mergedTitle = $upToDate ? $clientTitle : $merger->mergeText($baseTitle, $clientTitle, $serverTitle);

        $changed = $mergedTitle !== $serverTitle;
        if ($changed) {
            $note->setTitle($mergedTitle !== '' ? $mergedTitle : 'Sans titre');
        }

        if ($note->getType() === 'canvas') {
            $changed = $this->syncCanvas($note, $data, $merger) || $changed;
        } else {
            $changed = $this->syncText($note, $data, $merger, $upToDate) || $changed;
        }

        if ($changed) {
            $note->bumpVersion();
            $this->notifyCollaborators($note, $user, $presence, $push);
        }

        $this->touchLastSeen($note, $user);
        $em->flush();

        $payload = [
            'status' => 'ok',
            'version' => $note->getVersion(),
            'title' => $note->getTitle(),
            'updatedAt' => $note->getUpdatedAt()?->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y H:i'),
            'presence' => $presence->ping($note, $user, $this->sanitizeCursor($data['cursor'] ?? null)),
        ];

        if ($note->getType() === 'canvas') {
            // Le dessin complet ne repart que s'il a bougé — ou si ce client
            // vient d'envoyer quelque chose et attend le résultat de la fusion.
            $clientSent = ($data['canvas']['strokes'] ?? []) !== []
                || ($data['canvas']['deleted'] ?? []) !== []
                || ($data['canvas']['undeleted'] ?? []) !== [];

            if ($clientSent || $note->getVersion() !== $clientVersion) {
                $canvas = $note->getCanvasData() ?? [];
                $payload['canvas'] = [
                    'strokes' => $canvas['strokes'] ?? [],
                    'deleted' => $canvas['deleted'] ?? [],
                    'refZoom' => $canvas['refZoom'] ?? null,
                    'refWidth' => $canvas['refWidth'] ?? null,
                ];
            }
        } else {
            $payload['text'] = (string) $note->getTextContent();
        }

        return $this->json($payload);
    }

    /**
     * Prévient les autres participants qu'une note partagée a bougé — sauf ceux qui
     * l'ont ouverte en ce moment — au plus une fois toutes les 10 minutes par note.
     */
    private function notifyCollaborators(Note $note, User $author, NotePresence $presence, PushNotifier $push): void
    {
        if (!$note->isShared()) {
            return;
        }

        $viewing = array_flip($presence->viewerIds($note));
        $recipients = [$note->getOwner()];
        foreach ($note->getAcceptedShares() as $share) {
            $recipients[] = $share->getUser();
        }
        $recipients = array_filter($recipients, static fn (?User $u) => $u !== null && !isset($viewing[$u->getId()]));

        $push->notify($recipients, new PushMessage(
            $note->getTitle() ?: 'Note partagée',
            sprintf('%s a modifié %s', $author->getDisplayName(), $note->getType() === 'canvas' ? 'le tableau' : 'la note'),
            '/note/'.$note->getId(),
            'note-'.$note->getId(),
        ), $author, 600);
    }

    private function syncText(Note $note, array $data, NoteMerger $merger, bool $upToDate): bool
    {
        $serverText = (string) $note->getTextContent();
        $clientText = (string) ($data['text'] ?? $serverText);
        $baseText = (string) ($data['baseText'] ?? $serverText);

        $merged = $upToDate ? $clientText : $merger->mergeText($baseText, $clientText, $serverText);
        if ($merged === $serverText) {
            return false;
        }

        $note->setTextContent($merged);

        return true;
    }

    private function syncCanvas(Note $note, array $data, NoteMerger $merger): bool
    {
        $server = $note->getCanvasData() ?? [];
        $client = is_array($data['canvas'] ?? null) ? $data['canvas'] : [];

        $merged = $merger->mergeCanvas($server, $client);

        // La vue (zoom, position) reste propre à chaque client : elle n'est
        // enregistrée qu'avec un vrai changement de contenu, comme point de
        // départ à la prochaine ouverture.
        $sameStrokes = ($server['strokes'] ?? []) == $merged['strokes'];
        $sameDeleted = ($server['deleted'] ?? []) == $merged['deleted'];
        $sameReference = ($server['refZoom'] ?? null) == $merged['refZoom']
            && ($server['refWidth'] ?? null) == $merged['refWidth'];
        if ($sameStrokes && $sameDeleted && $sameReference) {
            return false;
        }

        $note->setCanvasData($merged);

        return true;
    }

    private function touchLastSeen(Note $note, User $user): void
    {
        foreach ($note->getShares() as $share) {
            if ($share->getUser() !== $user) {
                continue;
            }
            $lastSeen = $share->getLastSeenAt();
            if ($lastSeen === null || (time() - $lastSeen->getTimestamp()) > self::LAST_SEEN_THROTTLE) {
                $share->setLastSeenAt(new \DateTimeImmutable());
            }
            return;
        }
    }

    // --- Utilitaires ---

    private function denyUnlessOwner(Note $note): void
    {
        if (!$note->isOwnedBy($this->getUser())) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyUnlessCsrfValid(Note $note, string $token): void
    {
        if (!$this->isCsrfTokenValid('note_share' . $note->getId(), $token)) {
            throw $this->createAccessDeniedException();
        }
    }

    private function normalizeEmail(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || mb_strlen($email) > 180 || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $email;
    }

    /**
     * Position du curseur transmise par un client : bornée et typée avant d'être
     * rediffusée aux autres.
     */
    private function sanitizeCursor(mixed $cursor): array
    {
        if (!is_array($cursor)) {
            return [];
        }

        $clean = [];
        if (isset($cursor['caret']) && is_numeric($cursor['caret'])) {
            $clean['caret'] = max(0, min(1_000_000, (int) $cursor['caret']));
        }
        if (isset($cursor['selectionEnd']) && is_numeric($cursor['selectionEnd'])) {
            $clean['selectionEnd'] = max(0, min(1_000_000, (int) $cursor['selectionEnd']));
        }
        if (isset($cursor['x'], $cursor['y']) && is_numeric($cursor['x']) && is_numeric($cursor['y'])) {
            $clean['x'] = round((float) $cursor['x'], 2);
            $clean['y'] = round((float) $cursor['y'], 2);
        }

        return $clean;
    }

    private function clampTitle(string $title): string
    {
        $title = trim($title);

        return mb_strlen($title) > 255 ? mb_substr($title, 0, 255) : $title;
    }

    private function inviteUrl(NoteShare $share): string
    {
        return $this->generateUrl(
            'app_note_invite_accept',
            ['token' => $share->getToken()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
    }

    private function serializeShares(Note $note): array
    {
        $tz = new \DateTimeZone('Europe/Paris');

        $result = [];
        foreach ($note->getShares() as $share) {
            $result[] = [
                'id' => $share->getId(),
                'email' => $share->getEmail(),
                'name' => $share->getUser()?->getDisplayName(),
                'accepted' => $share->isAccepted(),
                'lastSeenAt' => $share->getLastSeenAt()?->setTimezone($tz)->format('d/m/Y à H:i'),
                'link' => $this->inviteUrl($share),
            ];
        }

        return $result;
    }
}
