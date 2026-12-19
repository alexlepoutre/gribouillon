<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Tous les utilisateurs avec leurs statistiques d'activité, pour la page admin.
     *
     * @return array<int, array{user: User, canvasCount: int, textCount: int,
     *   checklistCount: int, lastNoteAt: ?\DateTimeImmutable,
     *   lastChecklistAt: ?\DateTimeImmutable, lastSeenAt: ?\DateTimeImmutable,
     *   lastActivityAt: ?\DateTimeImmutable}>
     */
    public function findAllWithActivity(): array
    {
        $em = $this->getEntityManager();

        $noteStats = [];
        foreach ($em->createQuery(
            'SELECT IDENTITY(n.owner) AS ownerId,
                    SUM(CASE WHEN n.type = \'canvas\' THEN 1 ELSE 0 END) AS canvasCount,
                    SUM(CASE WHEN n.type = \'text\' THEN 1 ELSE 0 END) AS textCount,
                    MAX(n.updatedAt) AS lastNoteAt
             FROM App\Entity\Note n GROUP BY n.owner'
        )->getArrayResult() as $row) {
            $noteStats[(int) $row['ownerId']] = $row;
        }

        $checklistStats = [];
        foreach ($em->createQuery(
            'SELECT IDENTITY(c.owner) AS ownerId, COUNT(c.id) AS checklistCount, MAX(c.updatedAt) AS lastChecklistAt
             FROM App\Entity\Checklist c GROUP BY c.owner'
        )->getArrayResult() as $row) {
            $checklistStats[(int) $row['ownerId']] = $row;
        }

        $accessStats = [];
        foreach ($em->createQuery(
            'SELECT IDENTITY(a.user) AS userId, MAX(a.lastSeenAt) AS lastSeenAt
             FROM App\Entity\ChecklistAccess a GROUP BY a.user'
        )->getArrayResult() as $row) {
            $accessStats[(int) $row['userId']] = $row;
        }

        $toDate = static fn (?string $value): ?\DateTimeImmutable => $value ? new \DateTimeImmutable($value) : null;

        $rows = [];
        foreach ($this->findBy([], ['id' => 'ASC']) as $user) {
            $id = $user->getId();
            $lastNoteAt = $toDate($noteStats[$id]['lastNoteAt'] ?? null);
            $lastChecklistAt = $toDate($checklistStats[$id]['lastChecklistAt'] ?? null);
            $lastSeenAt = $toDate($accessStats[$id]['lastSeenAt'] ?? null);

            $candidates = array_filter([$lastNoteAt, $lastChecklistAt, $lastSeenAt, $user->getLastLoginAt()]);
            $lastActivityAt = $candidates ? max($candidates) : null;

            $rows[] = [
                'user' => $user,
                'canvasCount' => (int) ($noteStats[$id]['canvasCount'] ?? 0),
                'textCount' => (int) ($noteStats[$id]['textCount'] ?? 0),
                'checklistCount' => (int) ($checklistStats[$id]['checklistCount'] ?? 0),
                'lastNoteAt' => $lastNoteAt,
                'lastChecklistAt' => $lastChecklistAt,
                'lastSeenAt' => $lastSeenAt,
                'lastActivityAt' => $lastActivityAt,
            ];
        }

        return $rows;
    }
}
