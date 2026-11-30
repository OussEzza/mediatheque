<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Fine;
use App\Exception\BusinessRuleException;
use Doctrine\ORM\EntityManagerInterface;

final class FineService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TransactionRunner $tx,
    ) {
    }

    public function pay(Fine $fine, ?\DateTimeImmutable $now = null): Fine
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($fine, $now): Fine {
            $this->em->refresh($fine);
            if ($fine->isPaid()) {
                throw new BusinessRuleException('Fine is already paid.');
            }
            $fine->markPaid($now);

            return $fine;
        });
    }
}
