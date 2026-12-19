<?php

namespace App\Entity;

use App\Repository\NoteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NoteRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Note
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $textContent = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $canvasData = null;

    #[ORM\Column(length: 20)]
    private string $type = 'text';

    #[ORM\ManyToOne(inversedBy: 'notes')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $owner = null;

    /**
     * Incrémenté à chaque modification enregistrée. Sert de base à la
     * synchronisation temps réel : un client sait ainsi si le serveur a changé
     * depuis son dernier échange.
     */
    #[ORM\Column(options: ['default' => 0])]
    private int $version = 0;

    /**
     * @var Collection<int, NoteShare>
     */
    #[ORM\OneToMany(targetEntity: NoteShare::class, mappedBy: 'note', orphanRemoval: true, cascade: ['persist'])]
    private Collection $shares;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->shares = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getTextContent(): ?string
    {
        return $this->textContent;
    }

    public function setTextContent(?string $textContent): static
    {
        $this->textContent = $textContent;
        return $this;
    }

    public function getCanvasData(): ?array
    {
        return $this->canvasData;
    }

    public function setCanvasData(?array $canvasData): static
    {
        $this->canvasData = $canvasData;
        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function bumpVersion(): static
    {
        $this->version++;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    /**
     * @return Collection<int, NoteShare>
     */
    public function getShares(): Collection
    {
        return $this->shares;
    }

    public function addShare(NoteShare $share): static
    {
        if (!$this->shares->contains($share)) {
            $this->shares->add($share);
            $share->setNote($this);
        }
        return $this;
    }

    public function removeShare(NoteShare $share): static
    {
        $this->shares->removeElement($share);
        return $this;
    }

    /**
     * Invitations effectivement acceptées (la personne a un compte et a rejoint).
     *
     * @return Collection<int, NoteShare>
     */
    public function getAcceptedShares(): Collection
    {
        return $this->shares->filter(fn (NoteShare $s) => $s->isAccepted());
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->owner === $user;
    }

    /**
     * Le propriétaire et les invités ayant accepté peuvent lire et modifier la note.
     */
    public function isEditableBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($this->isOwnedBy($user)) {
            return true;
        }
        foreach ($this->shares as $share) {
            if ($share->isAccepted() && $share->getUser() === $user) {
                return true;
            }
        }
        return false;
    }

    public function isShared(): bool
    {
        return !$this->shares->isEmpty();
    }
}
