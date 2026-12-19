<?php

namespace App\Repository;

use App\Entity\Note;
use App\Entity\NoteShare;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NoteShare>
 */
class NoteShareRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NoteShare::class);
    }

    public function findOneByNoteAndEmail(Note $note, string $email): ?NoteShare
    {
        return $this->findOneBy(['note' => $note, 'email' => mb_strtolower(trim($email))]);
    }

    /**
     * Notes qu'un utilisateur a acceptées : celles de son dashboard « partagées avec moi ».
     *
     * @return NoteShare[]
     */
    public function findAcceptedForUser(User $user): array
    {
        return $this->createQueryBuilder('s')
            ->join('s.note', 'n')->addSelect('n')
            ->join('n.owner', 'o')->addSelect('o')
            ->andWhere('s.user = :user')
            ->andWhere('s.acceptedAt IS NOT NULL')
            ->setParameter('user', $user)
            ->orderBy('n.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Invitations en attente correspondant à un email : utilisées pour rattacher
     * automatiquement les partages à un compte fraîchement créé.
     *
     * @return NoteShare[]
     */
    public function findPendingForEmail(string $email): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.email = :email')
            ->andWhere('s.user IS NULL')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getResult();
    }
}
