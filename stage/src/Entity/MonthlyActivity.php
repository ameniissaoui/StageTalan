<?php

namespace App\Entity;

use App\Repository\MonthlyActivityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MonthlyActivityRepository::class)]
// Removed #[ORM\HasLifecycleCallbacks]
class MonthlyActivity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'monthlyActivities')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Employee $employee = null;

    #[ORM\Column(length: 255)]
    private ?string $monthName = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $actualResourceUsage = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $actualInternalRevenue = null;

    // Add calculated fields to store in database
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $pm = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $ca = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $cost = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $gain = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $bonus = null;

    // Removed default constants from here, as they are now handled by Employee or passed explicitly

    // Days in each month for inactivity calculation
    private const DAYS_IN_MONTH = [
        'January' => 31, 'February' => 28, 'March' => 31, 'April' => 30,
        'May' => 31, 'June' => 30, 'July' => 31, 'August' => 31,
        'September' => 30, 'October' => 31, 'November' => 30, 'December' => 31,
        // French month names
        'Janvier' => 31, 'Février' => 28, 'Mars' => 31, 'Avril' => 30,
        'Mai' => 31, 'Juin' => 30, 'Juillet' => 31, 'Août' => 31,
        'Septembre' => 30, 'Octobre' => 31, 'Novembre' => 30, 'Décembre' => 31
    ];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): ?Employee
    {
        return $this->employee;
    }

    public function setEmployee(?Employee $employee): static
    {
        $this->employee = $employee;

        return $this;
    }

    public function getMonthName(): ?string
    {
        return $this->monthName;
    }

    public function setMonthName(string $monthName): static
    {
        $this->monthName = $monthName;

        return $this;
    }

    public function getActualResourceUsage(): ?string
    {
        return $this->actualResourceUsage;
    }

    public function setActualResourceUsage(string $actualResourceUsage): static
    {
        $this->actualResourceUsage = $actualResourceUsage;

        return $this;
    }

    public function getActualInternalRevenue(): ?string
    {
        return $this->actualInternalRevenue;
    }

    public function setActualInternalRevenue(string $actualInternalRevenue): static
    {
        $this->actualInternalRevenue = $actualInternalRevenue;

        return $this;
    }

    public function getPm(): ?string
    {
        return $this->pm;
    }

    public function setPm(?string $pm): static
    {
        $this->pm = $pm;

        return $this;
    }

    public function getCa(): ?string
    {
        return $this->ca;
    }

    public function setCa(?string $ca): static
    {
        $this->ca = $ca;

        return $this;
    }

    public function getCost(): ?string
    {
        return $this->cost;
    }

    public function setCost(?string $cost): static
    {
        $this->cost = $cost;

        return $this;
    }

    public function getGain(): ?string
    {
        return $this->gain;
    }

    public function setGain(?string $gain): static
    {
        $this->gain = $gain;

        return $this;
    }

    public function getBonus(): ?string
    {
        return $this->bonus;
    }

    public function setBonus(?string $bonus): static
    {
        $this->bonus = $bonus;

        return $this;
    }

    private function calculateInactivityDays(): int
    {
        if (!$this->monthName || !$this->actualResourceUsage) {
            return 0;
        }

        $monthName = ucfirst(strtolower(trim($this->monthName)));
        $daysInMonth = self::DAYS_IN_MONTH[$monthName] ?? 30; // Default to 30 if month not found

        $actualResourceUsage = intval(floatval($this->actualResourceUsage));

        return max(0, $daysInMonth - $actualResourceUsage);
    }

    /**
     * Calculate PM (Point Mort) with parameters
     * PM = salary * (paramX / exchangeRate)
     */
    public function calculatePMWithParams(float $paramX, float $exchangeRate): float
    {
        error_log("DEBUG: MonthlyActivity calculatePMWithParams called for Activity ID: " . ($this->id ?? 'NULL'));
        if (!$this->employee) {
            error_log("DEBUG: No employee associated with this MonthlyActivity. Returning 0.");
            return 0.0;
        }

        // Delegate to employee's calculation, passing the parameters
        $pm = $this->employee->calculatePMWithParams($paramX, $exchangeRate);
        error_log("DEBUG: PM calculated from employee with params ($paramX, $exchangeRate): " . $pm);
        return $pm;
    }

    /**
     * Calculate PM using default parameters (for backward compatibility)
     * This method should ideally not be used if parameters are dynamic.
     */
    public function calculatePM(): float
    {
        // This will use the Employee's default parameters
        return $this->employee ? $this->employee->calculatePM() : 0.0;
    }

    /**
     * Calculate CA (Chiffre Affaires) = actualInternalRevenue
     */
    public function calculateCA(): float
    {
        error_log("DEBUG: Entering calculateCA for Activity ID: " . $this->getId() . ", Employee: " . ($this->employee ? $this->employee->getEmployeeCode() : 'N/A'));
        error_log("DEBUG: Raw actualInternalRevenue: '" . ($this->actualInternalRevenue ?? 'NULL') . "'");
        if (!$this->actualInternalRevenue || trim($this->actualInternalRevenue) === '') {
            error_log("DEBUG: actualInternalRevenue is NULL or empty after trim. Returning 0.0.");
            return 0.0;
        }
        $value = trim($this->actualInternalRevenue);
        error_log("DEBUG: Trimmed actualInternalRevenue: '" . $value . "'");

        $value = str_replace([' ', ','], '', $value);
        error_log("DEBUG: After removing thousands separators: '" . $value . "'");

        $cleanValue = filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        error_log("DEBUG: Cleaned actualInternalRevenue: '" . ($cleanValue === false ? 'false' : $cleanValue) . "'");

        if ($cleanValue === false || $cleanValue === '') {
            error_log("DEBUG: filter_var returned false or empty string. Returning 0.0.");
            return 0.0;
        }
        $ca = floatval($cleanValue);
        error_log("DEBUG: Final calculated CA (float): " . $ca);
        return $ca;
    }

    /**
     * Calculate Cost with parameters
     * Cost = PM * actual_resource_usage
     */
    public function calculateCostWithParams(float $paramX, float $exchangeRate): float
    {
        error_log("DEBUG: Entering calculateCostWithParams for Activity ID: " . ($this->id ?? 'NULL'));
        if (!$this->actualResourceUsage || trim($this->actualResourceUsage) === '') {
            error_log("DEBUG: actualResourceUsage is NULL or empty. Returning 0.");
            return 0.0;
        }
        // Clean and convert actualResourceUsage
        $resourceUsageValue = trim($this->actualResourceUsage);
        $resourceUsageValue = str_replace([' ', ','], '', $resourceUsageValue);
        $cleanResourceUsage = filter_var($resourceUsageValue, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        if ($cleanResourceUsage === false || $cleanResourceUsage === '') {
            error_log("DEBUG: Failed to sanitize actualResourceUsage. Returning 0.");
            return 0.0;
        }
        $resourceUsage = floatval($cleanResourceUsage);
        error_log("DEBUG: Converted actualResourceUsage: " . $resourceUsage);

        $pm = $this->calculatePMWithParams($paramX, $exchangeRate);
        error_log("DEBUG: PM value: " . $pm);
        $cost = $pm * $resourceUsage;
        error_log("DEBUG: Cost calculation: " . $pm . " * " . $resourceUsage . " = " . $cost);
        return $cost;
    }

    /**
     * Calculate Cost using default parameters
     */
    public function calculateCost(): float
    {
        // This will use the Employee's default parameters
        return $this->employee ? $this->calculateCostWithParams($this->employee->calculatePMWithParams(), $this->employee->calculatePMWithParams()) : 0.0;
    }

    /**
     * Calculate Gain with parameters
     * Gain = CA - cost - PM * nbr jours inactivité
     */
    public function calculateGainWithParams(float $paramX, float $exchangeRate): float
    {
        $ca = $this->calculateCA();
        $cost = $this->calculateCostWithParams($paramX, $exchangeRate);
        $pm = $this->calculatePMWithParams($paramX, $exchangeRate);
        $inactivityDays = $this->calculateInactivityDays();
        $inactivityCost = $pm * $inactivityDays;
        error_log("DEBUG: Gain calculation - CA: $ca, Cost: $cost, PM: $pm, Inactivity Days: $inactivityDays, Inactivity Cost: $inactivityCost");
        return $ca - $cost - $inactivityCost;
    }

    /**
     * Calculate Gain using default parameters
     */
    public function calculateGain(): float
    {
        // This will use the Employee's default parameters
        return $this->employee ? $this->calculateGainWithParams($this->employee->calculatePMWithParams(), $this->employee->calculatePMWithParams()) : 0.0;
    }

    /**
     * Calculate Bonus with parameters
     * Bonus = gain * taux collab selon séniorité
     */
    public function calculateBonusWithParams(float $paramX, float $exchangeRate): float
    {
        if (!$this->employee) {
            return 0.0;
        }
        $gain = $this->calculateGainWithParams($paramX, $exchangeRate);
        $seniorityCoeff = $this->employee->getSeniorityCoeff();
        error_log("DEBUG: Bonus calculation - Gain: $gain, Seniority Coeff: $seniorityCoeff");
        return $gain * $seniorityCoeff;
    }

    /**
     * Calculate Bonus using default parameters
     */
    public function calculateBonus(): float
    {
        // This will use the Employee's default parameters
        return $this->employee ? $this->calculateBonusWithParams($this->employee->calculatePMWithParams(), $this->employee->calculatePMWithParams()) : 0.0;
    }

    /**
     * Calculate and persist all values to database with parameters
     */
    public function updateCalculatedValuesWithParams(float $paramX, float $exchangeRate): void
    {
        error_log("DEBUG: updateCalculatedValuesWithParams called for Activity ID: " . ($this->id ?? 'NULL'));
        $pm = $this->calculatePMWithParams($paramX, $exchangeRate);
        $ca = $this->calculateCA();
        $cost = $this->calculateCostWithParams($paramX, $exchangeRate);
        $gain = $this->calculateGainWithParams($paramX, $exchangeRate);
        $bonus = $this->calculateBonusWithParams($paramX, $exchangeRate);
        error_log("DEBUG: Calculated values with params - PM: $pm, CA: $ca, Cost: $cost, Gain: $gain, Bonus: $bonus");

        $this->pm = number_format($pm, 2, '.', '');
        $this->ca = number_format($ca, 2, '.', '');
        $this->cost = number_format($cost, 2, '.', '');
        $this->gain = number_format($gain, 2, '.', '');
        $this->bonus = number_format($bonus, 2, '.', '');
        error_log("DEBUG: Formatted values - PM: {$this->pm}, CA: {$this->ca}, Cost: {$this->cost}, Gain: {$this->gain}, Bonus: {$this->bonus}");
    }

    /**
     * Calculate and persist all values using default parameters
     * This method should ideally not be used if parameters are dynamic.
     */
    public function updateCalculatedValues(): void
    {
        // This will use the Employee's default parameters
        if ($this->employee) {
            $this->updateCalculatedValuesWithParams(
                $this->employee->calculatePMWithParams(),
                $this->employee->calculatePMWithParams()
            );
        }
    }

    /**
     * Get all calculated values as an array with parameters
     */
    public function getCalculatedValuesWithParams(float $paramX, float $exchangeRate): array
    {
        return [
            'pm' => $this->pm ? floatval($this->pm) : $this->calculatePMWithParams($paramX, $exchangeRate),
            'ca' => $this->ca ? floatval($this->ca) : $this->calculateCA(),
            'cost' => $this->cost ? floatval($this->cost) : $this->calculateCostWithParams($paramX, $exchangeRate),
            'gain' => $this->gain ? floatval($this->gain) : $this->calculateGainWithParams($paramX, $exchangeRate),
            'bonus' => $this->bonus ? floatval($this->bonus) : $this->calculateBonusWithParams($paramX, $exchangeRate),
            'inactivity_days' => $this->calculateInactivityDays()
        ];
    }

    /**
     * Get all calculated values as an array (using default parameters)
     */
    public function getCalculatedValues(): array
    {
        // This will use the Employee's default parameters
        return $this->employee ? $this->getCalculatedValuesWithParams(
            $this->employee->calculatePMWithParams(),
            $this->employee->calculatePMWithParams()
        ) : [];
    }

}
