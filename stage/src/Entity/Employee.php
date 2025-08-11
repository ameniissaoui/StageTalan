<?php

namespace App\Entity;

use App\Repository\EmployeeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EmployeeRepository::class)]
class Employee
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $employeeCode = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $seniority = null; // 'junior' or 'senior'

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $salary = null;

    /**
     * @var Collection<int, MonthlyActivity>
     */
    #[ORM\OneToMany(targetEntity: MonthlyActivity::class, mappedBy: 'employee', orphanRemoval: true)]
    private Collection $monthlyActivities;

    /**
     * @var Collection<int, CRAEntry>
     */
    #[ORM\OneToMany(targetEntity: CRAEntry::class, mappedBy: 'employee', orphanRemoval: true)]
    private Collection $craEntries;

    /**
     * @var Collection<int, Project>
     */
    #[ORM\ManyToMany(targetEntity: Project::class, mappedBy: 'employees')]
    private Collection $projects;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    // Default constants (fallback values)
    private const DEFAULT_PARAM_X = 0.218;
    private const DEFAULT_EXCHANGE_RATE = 0.18;
    private const JUNIOR_SENIORITY_COEFF = 0.60; // 60% for junior
    private const SENIOR_SENIORITY_COEFF = 0.80; // 80% for senior

    public function __construct()
    {
        $this->monthlyActivities = new ArrayCollection();
        $this->craEntries = new ArrayCollection();
        $this->projects = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployeeCode(): ?string
    {
        return $this->employeeCode;
    }

    public function setEmployeeCode(string $employeeCode): static
    {
        $this->employeeCode = $employeeCode;

        return $this;
    }

    public function getSeniority(): ?string
    {
        return $this->seniority;
    }

    public function setSeniority(?string $seniority): static
    {
        $this->seniority = $seniority;

        return $this;
    }

    public function getSalary(): ?string
    {
        return $this->salary;
    }

    public function setSalary(?string $salary): static
    {
        $this->salary = $salary;

        return $this;
    }

    /**
     * @return Collection<int, MonthlyActivity>
     */
    public function getMonthlyActivities(): Collection
    {
        return $this->monthlyActivities;
    }

    public function addMonthlyActivity(MonthlyActivity $monthlyActivity): static
    {
        if (!$this->monthlyActivities->contains($monthlyActivity)) {
            $this->monthlyActivities->add($monthlyActivity);
            $monthlyActivity->setEmployee($this);
        }

        return $this;
    }

    public function removeMonthlyActivity(MonthlyActivity $monthlyActivity): static
    {
        if ($this->monthlyActivities->removeElement($monthlyActivity)) {
            // set the owning side to null (unless already changed)
            if ($monthlyActivity->getEmployee() === $this) {
                $monthlyActivity->setEmployee(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, CRAEntry>
     */
    public function getCraEntries(): Collection
    {
        return $this->craEntries;
    }

    public function addCraEntry(CRAEntry $craEntry): static
    {
        if (!$this->craEntries->contains($craEntry)) {
            $this->craEntries->add($craEntry);
            $craEntry->setEmployee($this);
        }

        return $this;
    }

    public function removeCraEntry(CRAEntry $craEntry): static
    {
        if ($this->craEntries->removeElement($craEntry)) {
            // set the owning side to null (unless already changed)
            if ($craEntry->getEmployee() === $this) {
                $craEntry->setEmployee(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Project>
     */
    public function getProjects(): Collection
    {
        return $this->projects;
    }

    public function addProject(Project $project): static
    {
        if (!$this->projects->contains($project)) {
            $this->projects->add($project);
            $project->addEmployee($this);
        }

        return $this;
    }

    public function removeProject(Project $project): static
    {
        if ($this->projects->removeElement($project)) {
            $project->removeEmployee($this);
        }

        return $this;
    }

    public function getSeniorityCoeff(): float
    {
        if (!$this->seniority) {
            return self::JUNIOR_SENIORITY_COEFF;
        }

        $seniorityLower = strtolower(trim($this->seniority));

        if (strpos($seniorityLower, 'senior') !== false || strpos($seniorityLower, 'sénior') !== false) {
            return self::SENIOR_SENIORITY_COEFF;
        }

        return self::JUNIOR_SENIORITY_COEFF;
    }

    /**
     * Calculate PM (Point Mort) with custom parameters
     * PM = salary * (paramX / exchangeRate)
     */
    public function calculatePMWithParams(float $paramX = null, float $exchangeRate = null): float
    {
        error_log("DEBUG: calculatePMWithParams called for Employee ID: " . ($this->id ?? 'NULL') . ", Code: " . ($this->employeeCode ?? 'NULL'));
        error_log("DEBUG: Raw salary value: '" . ($this->salary ?? 'NULL') . "'");

        if (!$this->salary || trim($this->salary) === '') {
            error_log("DEBUG: Salary is NULL or empty. Returning 0.");
            return 0.0;
        }

        // Use provided parameters or defaults
        $paramX = $paramX ?? self::DEFAULT_PARAM_X;
        $exchangeRate = $exchangeRate ?? self::DEFAULT_EXCHANGE_RATE;

        // Clean and convert salary
        $salaryValue = trim($this->salary);
        // Remove any thousands separators (spaces, commas)
        $salaryValue = str_replace([' ', ','], '', $salaryValue);

        // Sanitize to ensure it's a valid number
        $cleanSalary = filter_var($salaryValue, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        if ($cleanSalary === false || $cleanSalary === '') {
            error_log("DEBUG: Failed to sanitize salary. Original: '" . $this->salary . "'. Returning 0.");
            return 0.0;
        }

        $salary = floatval($cleanSalary);
        error_log("DEBUG: Converted salary: " . $salary);

        // Calculate multiplier factor with custom parameters
        $multiplierFactor = $paramX / $exchangeRate;
        error_log("DEBUG: Multiplier factor (PARAM_X / EXCHANGE_RATE): " . $paramX . " / " . $exchangeRate . " = " . $multiplierFactor);

        // Calculate PM using multiplication
        $pm = $salary * $multiplierFactor;
        error_log("DEBUG: Final PM calculation: " . $salary . " * " . $multiplierFactor . " = " . $pm);

        return $pm;
    }

    /**
     * Calculate PM using default parameters (for backward compatibility)
     */
    public function calculatePM(): float
    {
        return $this->calculatePMWithParams();
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }
}
