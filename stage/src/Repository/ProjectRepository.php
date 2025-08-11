<?php

namespace App\Repository;

use App\Entity\Project;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Project>
 */
class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    public function save(Project $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Project $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Find project by code
     */
    public function findByCode(string $code): ?Project
    {
        return $this->findOneBy(['code' => $code]);
    }

    /**
     * Find project by name
     */
    public function findByName(string $name): ?Project
    {
        return $this->findOneBy(['name' => $name]);
    }

    /**
     * Find or create project by code
     */
    public function findOrCreateByCode(string $code, string $name, ?\DateTimeInterface $date = null): Project
    {
        $project = $this->findByCode($code);
        
        if (!$project) {
            $project = new Project();
            $project->setCode($code);
            $project->setName($name);
            if ($date) {
                $project->setProjectDate($date);
            }
            $this->save($project);
        }
        
        return $project;
    }

    /**
     * Get projects with employee count
     */
    public function findProjectsWithEmployeeCount(): array
    {
        return $this->createQueryBuilder('p')
            ->select('p', 'COUNT(e.id) as employeeCount')
            ->leftJoin('p.employees', 'e')
            ->groupBy('p.id')
            ->getQuery()
            ->getResult();
    }
}