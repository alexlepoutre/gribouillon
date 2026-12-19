<?php

namespace App\Service;

use App\Entity\NoteShare;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * Envoi du mail d'invitation à collaborer sur une note.
 *
 * Tant qu'aucun SMTP authentifié n'est configuré (MAILER_DSN reste sur
 * `null://null`), le service se déclare désactivé : l'interface propose alors
 * au propriétaire de transmettre le lien lui-même, plutôt que d'annoncer un
 * envoi qui n'aura pas lieu.
 */
class NoteInvitationMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
        private readonly string $mailerDsn,
        private readonly string $mailerFrom,
        private readonly string $mailerFromName,
    ) {
    }

    public function isEnabled(): bool
    {
        $dsn = trim($this->mailerDsn);

        return $dsn !== '' && !str_starts_with($dsn, 'null://');
    }

    /**
     * @return bool true si le mail est parti, false s'il n'a pas pu être envoyé
     */
    public function send(NoteShare $share, string $inviteUrl): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $note = $share->getNote();
        $owner = $note?->getOwner();

        $context = [
            'noteTitle' => $note?->getTitle() ?: 'Sans titre',
            'ownerName' => $owner?->getDisplayName() ?: 'Quelqu\'un',
            'inviteUrl' => $inviteUrl,
            'hasAccount' => $share->getUser() !== null,
        ];

        $email = (new Email())
            ->from(new Address($this->mailerFrom, $this->mailerFromName))
            ->to($share->getEmail())
            ->subject(sprintf('%s vous invite à collaborer sur « %s »', $context['ownerName'], $context['noteTitle']))
            ->text($this->twig->render('emails/note_invitation.txt.twig', $context))
            ->html($this->twig->render('emails/note_invitation.html.twig', $context));

        try {
            $this->mailer->send($email);
            return true;
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Invitation de note non envoyée à {email} : {error}', [
                'email' => $share->getEmail(),
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
