<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 500)]
    private ?string $name = null; // COEXYA-Audit Testing ODYCARE

    #[ORM\Column(length: 255, unique: true)]
    private ?string $code = null; // 202412-CDS--011545-0001

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $projectDate = null; // deprecated - kept for backward compatibility

    /**
     * @var Collection<int, Employee>
     * @deprecated Use ProjectTimePeriod instead for time-specific employee assignments
     */
    #[ORM\ManyToMany(targetEntity: Employee::class, inversedBy: 'projects')]
    #[ORM\JoinTable(name: 'project_employee')]
    private Collection $employees;

    /**
     * @var Collection<int, ProjectTimePeriod>
     */
    #[ORM\OneToMany(targetEntity: ProjectTimePeriod::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $timePeriods;

    public function __construct()
    {
        $this->employees = new ArrayCollection();
        $this->timePeriods = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;
        return $this;
    }

    public function getProjectDate(): ?\DateTimeInterface
    {
        return $this->projectDate;
    }

    public function setProjectDate(?\DateTimeInterface $projectDate): static
    {
        $this->projectDate = $projectDate;
        return $this;
    }

    /**
     * @return Collection<int, Employee>
     * @deprecated Use getEmployeesByTimePeriod() instead
     */
    public function getEmployees(): Collection
    {
        return $this->employees;
    }

    /**
     * @deprecated Use addEmployeeToTimePeriod() instead
     */
    public function addEmployee(Employee $employee): static
    {
        if (!$this->employees->contains($employee)) {
            $this->employees->add($employee);
        }
        return $this;
    }

    /**
     * @deprecated Use removeEmployeeFromTimePeriod() instead
     */
    public function removeEmployee(Employee $employee): static
    {
        $this->employees->removeElement($employee);
        return $this;
    }

    /**
     * @return Collection<int, ProjectTimePeriod>
     */
    public function getTimePeriods(): Collection
    {
        return $this->timePeriods;
    }

    public function addTimePeriod(ProjectTimePeriod $timePeriod): static
    {
        if (!$this->timePeriods->contains($timePeriod)) {
            $this->timePeriods->add($timePeriod);
            $timePeriod->setProject($this);
        }
        return $this;
    }

    public function removeTimePeriod(ProjectTimePeriod $timePeriod): static
    {
        if ($this->timePeriods->removeElement($timePeriod)) {
            if ($timePeriod->getProject() === $this) {
                $timePeriod->setProject(null);
            }
        }
        return $this;
    }

    /**
     * Find or create a time period for this project
     */
    public function findOrCreateTimePeriod(\DateTimeInterface $timePeriod): ProjectTimePeriod
    {
        // Look for existing time period
        foreach ($this->timePeriods as $existingTimePeriod) {
            if ($existingTimePeriod->getTimePeriod() && 
                $existingTimePeriod->getTimePeriod()->format('Y-m') === $timePeriod->format('Y-m')) {
                return $existingTimePeriod;
            }
        }

        // Create new time period
        $newTimePeriod = new ProjectTimePeriod();
        $newTimePeriod->setProject($this);
        $newTimePeriod->setTimePeriod($timePeriod);
        $this->addTimePeriod($newTimePeriod);

        return $newTimePeriod;
    }

    /**
     * Add employee to a specific time period
     */
    public function addEmployeeToTimePeriod(Employee $employee, \DateTimeInterface $timePeriod): static
    {
        $projectTimePeriod = $this->findOrCreateTimePeriod($timePeriod);
        $projectTimePeriod->addEmployee($employee);
        return $this;
    }

    /**
     * Remove employee from a specific time period
     */
    public function removeEmployeeFromTimePeriod(Employee $employee, \DateTimeInterface $timePeriod): static
    {
        foreach ($this->timePeriods as $projectTimePeriod) {
            if ($projectTimePeriod->getTimePeriod() && 
                $projectTimePeriod->getTimePeriod()->format('Y-m') === $timePeriod->format('Y-m')) {
                $projectTimePeriod->removeEmployee($employee);
                break;
            }
        }
        return $this;
    }

    /**
     * Get employees for a specific time period
     */
    public function getEmployeesByTimePeriod(\DateTimeInterface $timePeriod): Collection
    {
        foreach ($this->timePeriods as $projectTimePeriod) {
            if ($projectTimePeriod->getTimePeriod() && 
                $projectTimePeriod->getTimePeriod()->format('Y-m') === $timePeriod->format('Y-m')) {
                return $projectTimePeriod->getEmployees();
            }
        }
        return new ArrayCollection();
    }

    /**
     * Get all unique employees across all time periods
     */
    public function getAllEmployees(): Collection
    {
        $allEmployees = new ArrayCollection();
        
        foreach ($this->timePeriods as $timePeriod) {
            foreach ($timePeriod->getEmployees() as $employee) {
                if (!$allEmployees->contains($employee)) {
                    $allEmployees->add($employee);
                }
            }
        }
        
        return $allEmployees;
    }

    /**
     * Get time periods where a specific employee is assigned
     */
    public function getTimePeriodsByEmployee(Employee $employee): Collection
    {
        $employeeTimePeriods = new ArrayCollection();
        
        foreach ($this->timePeriods as $timePeriod) {
            if ($timePeriod->hasEmployee($employee)) {
                $employeeTimePeriods->add($timePeriod);
            }
        }
        
        return $employeeTimePeriods;
    }

    /**
     * Parse project string and extract name and code
     * Example: "COEXYA-Audit Testing ODYCARE (202412-CDS--011545-0001)"
     */
    public static function parseProjectString(string $projectString): array
    {
        // Find the last opening parenthesis
        $lastParenPos = strrpos($projectString, '(');
        
        if ($lastParenPos === false) {
            // No parenthesis found, treat entire string as name
            return [
                'name' => trim($projectString),
                'code' => null,
                'date' => null // No longer extract date from code
            ];
        }

        $name = trim(substr($projectString, 0, $lastParenPos));
        $codeWithParen = substr($projectString, $lastParenPos + 1);
        $code = trim(str_replace(')', '', $codeWithParen));

        return [
            'name' => $name,
            'code' => $code,
            'date' => null // Date will come from Excel time period column
        ];
    }

    public function getFullName(): string
    {
        if ($this->code) {
            return $this->name . ' (' . $this->code . ')';
        }
        return $this->name ?? '';
    }

    /**
     * Get formatted summary of time periods and employees
     */
    public function getTimePeriodSummary(): array
    {
        $summary = [];
        
        foreach ($this->timePeriods as $timePeriod) {
            $summary[] = [
                'time_period' => $timePeriod->getFormattedTimePeriod(),
                'employee_count' => $timePeriod->getEmployees()->count(),
                'employees' => $timePeriod->getEmployees()->map(fn($e) => $e->getEmployeeCode())->toArray()
            ];
        }
        
        return $summary;
    }
}