<?php

namespace App\Entity;

use App\Repository\ChecklistItemRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ChecklistItemRepository::class)]
#[ORM\HasLifecycleCallbacks]
class ChecklistItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Checklist $checklist = null;

    // Tâche parente (un seul niveau : une sous-tâche n'a jamais d'enfants à l'affichage)
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ChecklistItem $parent = null;

    #[ORM\Column(length: 255)]
    private ?string $label = null;

    #[ORM\Column(length: 100)]
    private ?string $addedBy = null;

    #[ORM\Column]
    private bool $checked = false;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $checkedBy = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $assignedTo = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $deletedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        $this->createdAt = new \DateTimeImmutable();
    }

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

    public function getParent(): ?ChecklistItem
    {
        return $this->parent;
    }

    public function setParent(?ChecklistItem $parent): static
    {
        $this->parent = $parent;
        return $this;
    }

    /**
     * Parent réellement affiché : ignore un parent supprimé et remonte à la
     * tâche de premier niveau (jamais plus d'un niveau d'imbrication).
     */
    public function getEffectiveParent(): ?ChecklistItem
    {
        $parent = $this->parent;
        $guard = 0;
        while ($parent !== null && $guard++ < 50) {
            if ($parent->isDeleted()) {
                return null;
            }
            if ($parent->parent === null || $parent->parent->isDeleted()) {
                return $parent;
            }
            $parent = $parent->parent;
        }
        return null;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;
        return $this;
    }

    public function getAddedBy(): ?string
    {
        return $this->addedBy;
    }

    public function setAddedBy(string $addedBy): static
    {
        $this->addedBy = $addedBy;
        return $this;
    }

    public function isChecked(): bool
    {
        return $this->checked;
    }

    public function check(string $name): static
    {
        $this->checked = true;
        $this->checkedBy = $name;
        $this->checkedAt = new \DateTimeImmutable();
        return $this;
    }

    public function uncheck(): static
    {
        $this->checked = false;
        $this->checkedBy = null;
        $this->checkedAt = null;
        return $this;
    }

    public function getCheckedBy(): ?string
    {
        return $this->checkedBy;
    }

    public function getAssignedTo(): ?string
    {
        return $this->assignedTo;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static
    {
        $this->deletedAt = $deletedAt;
        return $this;
    }

    public function getDeletedBy(): ?string
    {
        return $this->deletedBy;
    }

    public function setDeletedBy(?string $deletedBy): static
    {
        $this->deletedBy = $deletedBy;
        return $this;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;
        return $this;
    }

    public function setAssignedTo(?string $assignedTo): static
    {
        $this->assignedTo = $assignedTo;
        return $this;
    }

    public function getCheckedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
}
