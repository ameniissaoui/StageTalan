<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'project_time_period')]
#[ORM\UniqueConstraint(name: 'unique_project_time_period', columns: ['project_id', 'time_period'])]
class ProjectTimePeriod
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Project::class, inversedBy: 'timePeriods')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Project $project = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    private ?\DateTimeInterface $timePeriod = null;

    /**
     * @var Collection<int, Employee>
     */
    #[ORM\ManyToMany(targetEntity: Employee::class)]
    #[ORM\JoinTable(name: 'project_time_period_employee')]
    private Collection $employees;

    public function __construct()
    {
        $this->employees = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function setProject(?Project $project): static
    {
        $this->project = $project;
        return $this;
    }

    public function getTimePeriod(): ?\DateTimeInterface
    {
        return $this->timePeriod;
    }

    public function setTimePeriod(?\DateTimeInterface $timePeriod): static
    {
        $this->timePeriod = $timePeriod;
        return $this;
    }

    /**
     * @return Collection<int, Employee>
     */
    public function getEmployees(): Collection
    {
        return $this->employees;
    }

    public function addEmployee(Employee $employee): static
    {
        if (!$this->employees->contains($employee)) {
            $this->employees->add($employee);
        }
        return $this;
    }

    public function removeEmployee(Employee $employee): static
    {
        $this->employees->removeElement($employee);
        return $this;
    }

    public function hasEmployee(Employee $employee): bool
    {
        return $this->employees->contains($employee);
    }

    /**
     * Get formatted time period (YYYY-MM)
     */
    public function getFormattedTimePeriod(): string
    {
        return $this->timePeriod ? $this->timePeriod->format('Y-m') : '';
    }

    /**
     * Parse time period string and return DateTime object
     * Accepts formats: "2024-01", "202401", "Jan 2024", "January 2024"
     */
    public static function parseTimePeriod(string $timePeriodString): ?\DateTimeInterface
    {
        $timePeriodString = trim($timePeriodString);
        
        if (empty($timePeriodString)) {
            return null;
        }

        try {
            // Try YYYY-MM format
            if (preg_match('/^(\d{4})-(\d{1,2})$/', $timePeriodString, $matches)) {
                $year = (int) $matches[1];
                $month = (int) $matches[2];
                return new \DateTime(sprintf('%04d-%02d-01', $year, $month));
            }

            // Try YYYYMM format
            if (preg_match('/^(\d{4})(\d{2})$/', $timePeriodString, $matches)) {
                $year = (int) $matches[1];
                $month = (int) $matches[2];
                return new \DateTime(sprintf('%04d-%02d-01', $year, $month));
            }

            // Try "Jan 2024" or "January 2024" format
            if (preg_match('/^([a-zA-Z]+)\s+(\d{4})$/', $timePeriodString, $matches)) {
                $monthStr = $matches[1];
                $year = (int) $matches[2];
                $dateStr = $monthStr . ' 1, ' . $year;
                return new \DateTime($dateStr);
            }

            // Try other formats that DateTime can parse
            $date = new \DateTime($timePeriodString);
            // Set to first day of the month
            $date->setDate((int) $date->format('Y'), (int) $date->format('m'), 1);
            return $date;
            
        } catch (\Exception $e) {
            return null;
        }
    }
}