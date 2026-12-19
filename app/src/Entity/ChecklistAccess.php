<?php

namespace App\Entity;

use App\Repository\ChecklistAccessRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trace l'ouverture d'une checklist partagée par un utilisateur connecté
 * (autre que le propriétaire), pour lister ses collaborations au dashboard.
 */
#[ORM\Entity(repositoryClass: ChecklistAccessRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_checklist_user', columns: ['checklist_id', 'user_id'])]
class ChecklistAccess
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Checklist $checklist = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $lastSeenAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getChecklist(): ?Checklist
    {
        return $this->checklist;
    }

    public function setChecklist(?Checklist $checklist): static
    {
        $this->checklist = $checklist;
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

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function setLastSeenAt(\DateTimeImmutable $lastSeenAt): static
    {
        $this->lastSeenAt = $lastSeenAt;
        return $this;
    }
}
