<?php

namespace App\Repository;

use App\Entity\PushDevice;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PushDevice>
 */
class PushDeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PushDevice::class);
    }

    /**
     * Appareils des utilisateurs donnés qui acceptent les notifications.
     *
     * @param User[] $users
     * @return PushDevice[]
     */
    public function findForUsers(array $users): array
    {
        if (!$users) {
            return [];
        }

        return $this->createQueryBuilder('d')
            ->join('d.user', 'u')
            ->where('d.user IN (:users)')
            ->andWhere('u.notificationsEnabled = true')
            ->setParameter('users', $users)
            ->getQuery()
            ->getResult();
    }
}
