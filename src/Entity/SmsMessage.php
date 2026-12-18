<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Abstracts\BaseEntitySoftDeletable;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Repository\SmsMessageRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SmsMessageRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_sms_message_idempotency', columns: ['idempotency_key'])]
#[ORM\Index(name: 'idx_sms_message_status_scheduled', columns: ['status', 'scheduled_at'])]
#[ORM\Index(name: 'idx_sms_message_cycle', columns: ['cycle_id'])]
class SmsMessage extends BaseEntitySoftDeletable
{
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $uuid;

    // When is null, it's event SMS, otherwise it's reminder SMS
    #[ORM\ManyToOne(targetEntity: SmsReminderCycle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?SmsReminderCycle $cycle = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $phoneNumber;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'text')]
    private string $content;

    #[ORM\Column]
    private ?\DateTimeImmutable $scheduledAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(length: 20, enumType: SmsMessageStatusEnum::class)]
    private SmsMessageStatusEnum $status = SmsMessageStatusEnum::PENDING;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $providerMessageId = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $errorMessage = null;

    #[Assert\PositiveOrZero]
    #[ORM\Column]
    private int $attemptCount = 0;

    #[ORM\Column(length: 100)]
    private string $idempotencyKey;

    public function __construct()
    {
        $this->uuid = Uuid::v7();
        $this->scheduledAt = new \DateTimeImmutable();
    }

    public function getUuid(): Uuid
    {
        return $this->uuid;
    }

    public function setUuid(Uuid $uuid): static
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function getPhoneNumber(): string
    {
        return $this->phoneNumber;
    }

    public function setPhoneNumber(string $phoneNumber): static
    {
        $this->phoneNumber = $phoneNumber;

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getScheduledAt(): ?\DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function setScheduledAt(\DateTimeImmutable $scheduledAt): static
    {
        $this->scheduledAt = $scheduledAt;

        return $this;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function setSentAt(?\DateTimeImmutable $sentAt): static
    {
        $this->sentAt = $sentAt;

        return $this;
    }

    public function getStatus(): ?SmsMessageStatusEnum
    {
        return $this->status;
    }

    public function setStatus(SmsMessageStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getProviderMessageId(): ?string
    {
        return $this->providerMessageId;
    }

    public function setProviderMessageId(?string $providerMessageId): static
    {
        $this->providerMessageId = $providerMessageId;

        return $this;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function setErrorMessage(?string $errorMessage): static
    {
        $this->errorMessage = $errorMessage;

        return $this;
    }

    public function getAttemptCount(): int
    {
        return $this->attemptCount;
    }

    public function setAttemptCount(int $attemptCount): static
    {
        $this->attemptCount = $attemptCount;

        return $this;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function setIdempotencyKey(string $idempotencyKey): static
    {
        $this->idempotencyKey = $idempotencyKey;

        return $this;
    }

    public function getCycle(): ?SmsReminderCycle
    {
        return $this->cycle;
    }

    public function setCycle(?SmsReminderCycle $cycle): static
    {
        $this->cycle = $cycle;

        return $this;
    }
}
