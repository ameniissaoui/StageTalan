<?php

namespace App\Entity;

use App\Repository\CRAEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CRAEntryRepository::class)]
class CRAEntry
{
    public const STATUS_NOT_SUBMITTED = 'not_submitted';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_NON_VERIFIED = 'non_verified';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'craEntries')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Employee $employee = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    private ?\DateTimeInterface $entryDate = null;

    #[ORM\Column(length: 50)]
    private ?string $status = self::STATUS_NOT_SUBMITTED; // Default status

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null; // New field for submission timestamp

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

    public function getEntryDate(): ?\DateTimeInterface
    {
        return $this->entryDate;
    }

    public function setEntryDate(\DateTimeInterface $entryDate): static
    {
        $this->entryDate = $entryDate;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        if (!in_array($status, [self::STATUS_NOT_SUBMITTED, self::STATUS_SUBMITTED, self::STATUS_VERIFIED, self::STATUS_NON_VERIFIED])) {
            throw new \InvalidArgumentException(sprintf('Invalid status "%s"', $status));
        }
        
        $oldStatus = $this->status;
        $this->status = $status;

        // Set submittedAt when status first becomes SUBMITTED
        if ($oldStatus === self::STATUS_NOT_SUBMITTED && $status === self::STATUS_SUBMITTED) {
            $this->submittedAt = new \DateTimeImmutable();
        } 
        // If status goes back to NOT_SUBMITTED, clear submittedAt
        elseif ($oldStatus !== self::STATUS_NOT_SUBMITTED && $status === self::STATUS_NOT_SUBMITTED) {
            $this->submittedAt = null;
        }
        // If status changes from SUBMITTED to VERIFIED or NON_VERIFIED, keep the submittedAt timestamp
        // If status changes from VERIFIED/NON_VERIFIED to SUBMITTED, keep the submittedAt timestamp (it should already be set)

        return $this;
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function setSubmittedAt(?\DateTimeImmutable $submittedAt): static
    {
        $this->submittedAt = $submittedAt;
        return $this;
    }
}
