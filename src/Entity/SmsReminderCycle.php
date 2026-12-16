<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Abstracts\BaseEntitySoftDeletable;
use App\Enum\Reminder\SmsReminderCycleStatusEnum;
use App\Repository\SmsReminderCycleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SmsReminderCycleRepository::class)]
#[ORM\Index(
    name: 'idx_sms_cycle_customer_status',
    columns: ['customer_id', 'status']
)]
#[ORM\Index(
    name: 'idx_sms_cycle_next_send',
    columns: ['status', 'next_send_at']
)]
class SmsReminderCycle extends BaseEntitySoftDeletable
{
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $uuid;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Customer $customer = null;

    #[ORM\ManyToOne(targetEntity: SmsReminderRule::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?SmsReminderRule $rule = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $referenceDate = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $startedAt;

    #[ORM\Column(length: 20, enumType: SmsReminderCycleStatusEnum::class)]
    private SmsReminderCycleStatusEnum $status = SmsReminderCycleStatusEnum::ACTIVE;

    #[Assert\PositiveOrZero]
    #[ORM\Column]
    private int $sentCount = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSentAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $nextSendAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct()
    {
        $this->uuid = Uuid::v7();
        $this->startedAt = new \DateTimeImmutable();
    }

    public function getUuid(): ?Uuid
    {
        return $this->uuid;
    }

    public function setUuid(Uuid $uuid): static
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function getReferenceDate(): ?\DateTimeImmutable
    {
        return $this->referenceDate;
    }

    public function setReferenceDate(\DateTimeImmutable $referenceDate): static
    {
        $this->referenceDate = $referenceDate;

        return $this;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getStatus(): ?SmsReminderCycleStatusEnum
    {
        return $this->status;
    }

    public function setStatus(SmsReminderCycleStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSentCount(): ?int
    {
        return $this->sentCount;
    }

    public function setSentCount(int $sentCount): static
    {
        $this->sentCount = $sentCount;

        return $this;
    }

    public function getLastSentAt(): ?\DateTimeImmutable
    {
        return $this->lastSentAt;
    }

    public function setLastSentAt(?\DateTimeImmutable $lastSentAt): static
    {
        $this->lastSentAt = $lastSentAt;

        return $this;
    }

    public function getNextSendAt(): ?\DateTimeImmutable
    {
        return $this->nextSendAt;
    }

    public function setNextSendAt(?\DateTimeImmutable $nextSendAt): static
    {
        $this->nextSendAt = $nextSendAt;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;

        return $this;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): static
    {
        $this->customer = $customer;

        return $this;
    }

    public function getRule(): ?SmsReminderRule
    {
        return $this->rule;
    }

    public function setRule(?SmsReminderRule $rule): static
    {
        $this->rule = $rule;

        return $this;
    }
}
