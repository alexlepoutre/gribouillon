<?php

namespace App\Entity;

use App\Repository\PushDeviceRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Appareil (app iOS / Android) qui reçoit les notifications push d'un utilisateur.
 */
#[ORM\Entity(repositoryClass: PushDeviceRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_push_token', columns: ['token'])]
class PushDevice
{
    public const IOS = 'ios';
    public const ANDROID = 'android';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 10)]
    private string $platform;

    #[ORM\Column(length: 255)]
    private string $token;

    /** iOS : « sandbox » pour les builds Xcode de développement, sinon « production ». */
    #[ORM\Column(length: 12, options: ['default' => 'production'])]
    private string $environment = 'production';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $lastSeenAt;

    public function __construct(User $user, string $platform, string $token)
    {
        $this->user = $user;
        $this->platform = $platform;
        $this->token = $token;
        $this->createdAt = new \DateTimeImmutable();
        $this->lastSeenAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getPlatform(): string { return $this->platform; }
    public function getToken(): string { return $this->token; }
    public function getEnvironment(): string { return $this->environment; }
    public function getLastSeenAt(): \DateTimeImmutable { return $this->lastSeenAt; }

    public function attachTo(User $user, string $platform): static
    {
        $this->user = $user;
        $this->platform = $platform;
        $this->lastSeenAt = new \DateTimeImmutable();

        return $this;
    }

    public function setEnvironment(string $environment): static
    {
        $this->environment = $environment;

        return $this;
    }
}
