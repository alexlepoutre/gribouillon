<?php

namespace App\Entity;

use App\Repository\NoteShareRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Invitation d'une personne (par email) à collaborer sur une note.
 *
 * L'invitation est créée avec l'email saisi par le propriétaire. Si un compte
 * existe déjà pour cet email, elle est immédiatement rattachée à cet utilisateur
 * (la note apparaît aussitôt dans ses notes partagées) ; sinon elle reste en
 * attente jusqu'à ce que la personne s'inscrive et ouvre le lien d'invitation.
 */
#[ORM\Entity(repositoryClass: NoteShareRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_note_email', columns: ['note_id', 'email'])]
class NoteShare
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'shares')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Note $note = null;

    #[ORM\Column(length: 180)]
    private ?string $email = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 64, unique: true)]
    private string $token;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    public function __construct()
    {
        $this->token = bin2hex(random_bytes(24));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNote(): ?Note
    {
        return $this->note;
    }

    public function setNote(?Note $note): static
    {
        $this->note = $note;
        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));
        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;
        return $this;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function accept(User $user): static
    {
        $this->user = $user;
        $this->acceptedAt ??= new \DateTimeImmutable();
        return $this;
    }

    public function isAccepted(): bool
    {
        return $this->acceptedAt !== null;
    }

    /** Nom à afficher : celui du compte s'il existe, l'email sinon. */
    public function getLabel(): string
    {
        return $this->user?->getDisplayName() ?? (string) $this->email;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function setLastSeenAt(?\DateTimeImmutable $lastSeenAt): static
    {
        $this->lastSeenAt = $lastSeenAt;
        return $this;
    }
}
