<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\BusinessRuleException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs a unit of work inside a DB transaction without closing the EntityManager on domain validation errors.
 */
final class TransactionRunner
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed
    {
        $conn = $this->em->getConnection();
        $conn->beginTransaction();

        try {
            $result = $work();
            $this->em->flush();
            $conn->commit();

            return $result;
        } catch (BusinessRuleException $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }

            throw $e;
        } catch (\Throwable $e) {
            $this->em->close();
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }

            throw $e;
        }
    }
}
