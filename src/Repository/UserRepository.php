<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<User> */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findOneByCardOrEmail(string $identifier): ?User
    {
        $clean = trim($identifier);
        if ('' === $clean) {
            return null;
        }

        return $this->createQueryBuilder('u')
            ->where('u.cardNumber = :card OR u.email = :email')
            ->setParameter('card', $clean)
            ->setParameter('email', mb_strtolower($clean))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
