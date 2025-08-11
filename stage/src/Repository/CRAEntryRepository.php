<?php

namespace App\Repository;

use App\Entity\CRAEntry;
use App\Entity\Employee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use DateTimeImmutable;

/**
 * @extends ServiceEntityRepository<CRAEntry>
 *
 * @method CRAEntry|null find($id, $lockMode = null, $lockVersion = null)
 * @method CRAEntry|null findOneBy(array $criteria, array $orderBy = null)
 * @method CRAEntry[]    findAll()
 * @method CRAEntry[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CRAEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CRAEntry::class);
    }

    /**
     * Finds CRA entries for a specific employee and month.
     *
     * @return CRAEntry[]
     */
    public function findEntriesForEmployeeAndMonth(Employee $employee, DateTimeImmutable $month): array
    {
        $startOfMonth = $month->modify('first day of this month')->setTime(0, 0, 0);
        $endOfMonth = $month->modify('last day of this month')->setTime(23, 59, 59);

        return $this->createQueryBuilder('c')
            ->andWhere('c.employee = :employee')
            ->andWhere('c.entryDate BETWEEN :startOfMonth AND :endOfMonth')
            ->setParameter('employee', $employee)
            ->setParameter('startOfMonth', $startOfMonth)
            ->setParameter('endOfMonth', $endOfMonth)
            ->getQuery()
            ->getResult();
    }

    /**
     * Finds CRA entries for a specific employee and month that were submitted on time.
     * "On time" means submittedAt is within the month of the entryDate.
     *
     * @return CRAEntry[]
     */
    public function findOnTimeSubmittedEntriesForEmployeeAndMonth(Employee $employee, DateTimeImmutable $month): array
    {
        $startOfMonth = $month->modify('first day of this month')->setTime(0, 0, 0);
        $endOfMonth = $month->modify('last day of this month')->setTime(23, 59, 59);

        return $this->createQueryBuilder('c')
            ->andWhere('c.employee = :employee')
            ->andWhere('c.entryDate BETWEEN :startOfMonth AND :endOfMonth')
            ->andWhere('c.status IN (:submittedStatuses)')
            ->andWhere('c.submittedAt IS NOT NULL')
            ->andWhere('c.submittedAt <= :endOfMonth') // Submitted on or before the last day of the month
            ->setParameter('employee', $employee)
            ->setParameter('startOfMonth', $startOfMonth)
            ->setParameter('endOfMonth', $endOfMonth)
            ->setParameter('submittedStatuses', [CRAEntry::STATUS_SUBMITTED, CRAEntry::STATUS_VERIFIED, CRAEntry::STATUS_NON_VERIFIED])
            ->getQuery()
            ->getResult();
    }
}
