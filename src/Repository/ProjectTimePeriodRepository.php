<?php

namespace App\Repository;

use App\Entity\Project;
use App\Entity\ProjectTimePeriod;
use App\Entity\Employee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProjectTimePeriod>
 */
class ProjectTimePeriodRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectTimePeriod::class);
    }

    public function save(ProjectTimePeriod $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ProjectTimePeriod $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Find time period by project and date
     */
    public function findByProjectAndTimePeriod(Project $project, \DateTimeInterface $timePeriod): ?ProjectTimePeriod
    {
        return $this->createQueryBuilder('ptp')
            ->andWhere('ptp.project = :project')
            ->andWhere('DATE_FORMAT(ptp.timePeriod, \'%Y-%m\') = :yearMonth')
            ->setParameter('project', $project)
            ->setParameter('yearMonth', $timePeriod->format('Y-m'))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find or create time period for project
     */
    public function findOrCreateByProjectAndTimePeriod(Project $project, \DateTimeInterface $timePeriod): ProjectTimePeriod
    {
        $existingTimePeriod = $this->findByProjectAndTimePeriod($project, $timePeriod);
        
        if (!$existingTimePeriod) {
            $existingTimePeriod = new ProjectTimePeriod();
            $existingTimePeriod->setProject($project);
            $existingTimePeriod->setTimePeriod($timePeriod);
            $this->save($existingTimePeriod);
        }
        
        return $existingTimePeriod;
    }

    /**
     * Get all time periods for a specific year and month
     */
    public function findByYearAndMonth(int $year, int $month): array
    {
        return $this->createQueryBuilder('ptp')
            ->leftJoin('ptp.project', 'p')
            ->leftJoin('ptp.employees', 'e')
            ->addSelect('p', 'e')
            ->andWhere('YEAR(ptp.timePeriod) = :year')
            ->andWhere('MONTH(ptp.timePeriod) = :month')
            ->setParameter('year', $year)
            ->setParameter('month', $month)
            ->orderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get time periods by date range
     */
    public function findByDateRange(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        return $this->createQueryBuilder('ptp')
            ->leftJoin('ptp.project', 'p')
            ->leftJoin('ptp.employees', 'e')
            ->addSelect('p', 'e')
            ->andWhere('ptp.timePeriod >= :startDate')
            ->andWhere('ptp.timePeriod <= :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->orderBy('ptp.timePeriod', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find time periods where employee is assigned
     */
    public function findByEmployee(Employee $employee): array
    {
        return $this->createQueryBuilder('ptp')
            ->leftJoin('ptp.project', 'p')
            ->leftJoin('ptp.employees', 'e')
            ->addSelect('p')
            ->andWhere('e = :employee')
            ->setParameter('employee', $employee)
            ->orderBy('ptp.timePeriod', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get employees working in a specific time period across all projects
     */
    public function getEmployeesByTimePeriod(int $year, int $month): array
    {
        return $this->createQueryBuilder('ptp')
            ->select('e.id', 'e.employeeCode', 'e.email', 'e.seniority', 'e.salary', 'COUNT(ptp.id) as project_count')
            ->leftJoin('ptp.employees', 'e')
            ->andWhere('YEAR(ptp.timePeriod) = :year')
            ->andWhere('MONTH(ptp.timePeriod) = :month')
            ->setParameter('year', $year)
            ->setParameter('month', $month)
            ->groupBy('e.id')
            ->orderBy('e.employeeCode', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get project statistics by time period
     */
    public function getStatisticsByTimePeriod(int $year, int $month): array
    {
        $qb = $this->createQueryBuilder('ptp');
        
        return [
            'total_projects' => $qb
                ->select('COUNT(DISTINCT ptp.project)')
                ->andWhere('YEAR(ptp.timePeriod) = :year')
                ->andWhere('MONTH(ptp.timePeriod) = :month')
                ->setParameter('year', $year)
                ->setParameter('month', $month)
                ->getQuery()
                ->getSingleScalarResult(),
            
            'total_employees' => $qb
                ->select('COUNT(DISTINCT e.id)')
                ->leftJoin('ptp.employees', 'e')
                ->andWhere('YEAR(ptp.timePeriod) = :year')
                ->andWhere('MONTH(ptp.timePeriod) = :month')
                ->setParameter('year', $year)
                ->setParameter('month', $month)
                ->getQuery()
                ->getSingleScalarResult(),
            
            'total_assignments' => $qb
                ->select('COUNT(e.id)')
                ->leftJoin('ptp.employees', 'e')
                ->andWhere('YEAR(ptp.timePeriod) = :year')
                ->andWhere('MONTH(ptp.timePeriod) = :month')
                ->setParameter('year', $year)
                ->setParameter('month', $month)
                ->getQuery()
                ->getSingleScalarResult()
        ];
    }

    /**
     * Get monthly summary for a year
     */
    public function getMonthlySummaryForYear(int $year): array
    {
        $results = $this->createQueryBuilder('ptp')
            ->select('MONTH(ptp.timePeriod) as month', 
                    'COUNT(DISTINCT ptp.project) as project_count',
                    'COUNT(DISTINCT e.id) as employee_count',
                    'COUNT(e.id) as assignment_count')
            ->leftJoin('ptp.employees', 'e')
            ->andWhere('YEAR(ptp.timePeriod) = :year')
            ->setParameter('year', $year)
            ->groupBy('MONTH(ptp.timePeriod)')
            ->orderBy('MONTH(ptp.timePeriod)', 'ASC')
            ->getQuery()
            ->getResult();

        // Initialize all 12 months with zero values
        $monthlySummary = [];
        for ($i = 1; $i <= 12; $i++) {
            $monthlySummary[$i] = [
                'month' => $i,
                'project_count' => 0,
                'employee_count' => 0,
                'assignment_count' => 0
            ];
        }

        // Fill in actual data
        foreach ($results as $result) {
            $month = (int) $result['month'];
            $monthlySummary[$month] = [
                'month' => $month,
                'project_count' => (int) $result['project_count'],
                'employee_count' => (int) $result['employee_count'],
                'assignment_count' => (int) $result['assignment_count']
            ];
        }

        return array_values($monthlySummary);
    }

    /**
     * Find time periods with no employees assigned
     */
    public function findEmptyTimePeriods(): array
    {
        return $this->createQueryBuilder('ptp')
            ->leftJoin('ptp.project', 'p')
            ->addSelect('p')
            ->leftJoin('ptp.employees', 'e')
            ->andWhere('e.id IS NULL')
            ->orderBy('ptp.timePeriod', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get time periods that overlap with a specific date range for capacity planning
     */
    public function findOverlappingTimePeriods(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        return $this->createQueryBuilder('ptp')
            ->leftJoin('ptp.project', 'p')
            ->leftJoin('ptp.employees', 'e')
            ->addSelect('p', 'e')
            ->andWhere('ptp.timePeriod >= :startDate')
            ->andWhere('ptp.timePeriod <= :endDate')
            ->setParameter('startDate', $startDate->format('Y-m-01'))
            ->setParameter('endDate', $endDate->format('Y-m-01'))
            ->orderBy('ptp.timePeriod', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get employee workload for a specific time period (how many projects they're assigned to)
     */
    public function getEmployeeWorkloadByTimePeriod(int $year, int $month): array
    {
        return $this->createQueryBuilder('ptp')
            ->select('e.id', 'e.employeeCode', 'e.email', 'COUNT(ptp.id) as project_count')
            ->leftJoin('ptp.employees', 'e')
            ->andWhere('YEAR(ptp.timePeriod) = :year')
            ->andWhere('MONTH(ptp.timePeriod) = :month')
            ->andWhere('e.id IS NOT NULL')
            ->setParameter('year', $year)
            ->setParameter('month', $month)
            ->groupBy('e.id')
            ->orderBy('project_count', 'DESC')
            ->addOrderBy('e.employeeCode', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find projects that have multiple time periods (recurring projects)
     */
    public function findRecurringProjects(): array
    {
        return $this->createQueryBuilder('ptp')
            ->select('p.id', 'p.code', 'p.name', 'COUNT(ptp.id) as time_period_count')
            ->leftJoin('ptp.project', 'p')
            ->groupBy('p.id')
            ->having('COUNT(ptp.id) > 1')
            ->orderBy('time_period_count', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get unique years that have time periods
     */
    public function getAvailableYears(): array
    {
        $results = $this->createQueryBuilder('ptp')
            ->select('DISTINCT YEAR(ptp.timePeriod) as year')
            ->orderBy('year', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn($result) => (int) $result['year'], $results);
    }

    /**
     * Delete time periods with no employees assigned
     */
    public function deleteEmptyTimePeriods(): int
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        
        // First, find IDs of empty time periods
        $emptyTimePeriodIds = $qb
            ->select('ptp.id')
            ->from(ProjectTimePeriod::class, 'ptp')
            ->leftJoin('ptp.employees', 'e')
            ->where('e.id IS NULL')
            ->getQuery()
            ->getResult();

        if (empty($emptyTimePeriodIds)) {
            return 0;
        }

        $ids = array_map(fn($result) => $result['id'], $emptyTimePeriodIds);

        // Delete the empty time periods
        return $this->createQueryBuilder('ptp')
            ->delete()
            ->where('ptp.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->execute();
    }
}