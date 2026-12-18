<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Abstracts\BaseEntitySoftDeletable;
use App\Enum\Reminder\SmsReminderFrequencyEnum;
use App\Repository\SmsReminderRuleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: SmsReminderRuleRepository::class)]
#[ORM\Index(name: 'idx_sms_rule_shop_enabled', columns: ['shop_id', 'enabled'])]
#[Assert\Callback(callback: 'validateConfiguration')]
class SmsReminderRule extends BaseEntitySoftDeletable
{
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $uuid;

    #[ORM\ManyToOne(targetEntity: Shop::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Shop $shop = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120)]
    private string $name = '';

    #[ORM\Column]
    private bool $enabled = true;

    #[Assert\PositiveOrZero]
    #[ORM\Column]
    private int $daysAfterReferenceDate = 7;

    #[Assert\PositiveOrZero]
    #[ORM\Column]
    private int $minAmountInCents = 0;

    #[Assert\PositiveOrZero]
    #[ORM\Column(nullable: true)]
    private ?int $maxAmountInCents = null;

    #[ORM\Column(length: 20, enumType: SmsReminderFrequencyEnum::class)]
    private SmsReminderFrequencyEnum $frequency = SmsReminderFrequencyEnum::ONE_TIME;

    #[Assert\Positive]
    #[ORM\Column(nullable: true)]
    private ?int $frequencyDays = null;

    #[Assert\Positive]
    #[ORM\Column(nullable: true)]
    private ?int $maxOccurrences = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'text')]
    private string $messageTemplate = '';

    public function __construct()
    {
        $this->uuid = Uuid::v7();
    }

    public function validateConfiguration(ExecutionContextInterface $context): void
    {
        if (null !== $this->maxAmountInCents && $this->maxAmountInCents < $this->minAmountInCents) {
            $context
                ->buildViolation('Le montant maximum doit être supérieur ou égal au montant minimum.')
                ->atPath('maxAmountInCents')
                ->addViolation();
        }

        if (SmsReminderFrequencyEnum::RECURRING === $this->frequency) {
            if (null === $this->frequencyDays || $this->frequencyDays <= 0) {
                $context
                    ->buildViolation('La périodicité est obligatoire pour un rappel récurrent.')
                    ->atPath('frequencyDays')
                    ->addViolation();
            }

            return;
        }

        if (null !== $this->frequencyDays) {
            $context
                ->buildViolation('La périodicité ne doit être renseignée que pour un rappel récurrent.')
                ->atPath('frequencyDays')
                ->addViolation();
        }

        if (null !== $this->maxOccurrences) {
            $context
                ->buildViolation('Le nombre maximum d’envois ne concerne que les rappels récurrents.')
                ->atPath('maxOccurrences')
                ->addViolation();
        }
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

    public function getShop(): ?Shop
    {
        return $this->shop;
    }

    public function setShop(Shop $shop): static
    {
        $this->shop = $shop;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getDaysAfterReferenceDate(): int
    {
        return $this->daysAfterReferenceDate;
    }

    public function setDaysAfterReferenceDate(int $days): static
    {
        $this->daysAfterReferenceDate = $days;

        return $this;
    }

    public function getMinAmountInCents(): int
    {
        return $this->minAmountInCents;
    }

    public function setMinAmountInCents(int $amount): static
    {
        $this->minAmountInCents = $amount;

        return $this;
    }

    public function getMaxAmountInCents(): ?int
    {
        return $this->maxAmountInCents;
    }

    public function setMaxAmountInCents(?int $amount): static
    {
        $this->maxAmountInCents = $amount;

        return $this;
    }

    public function getFrequency(): SmsReminderFrequencyEnum
    {
        return $this->frequency;
    }

    public function setFrequency(SmsReminderFrequencyEnum $frequency): static
    {
        $this->frequency = $frequency;

        return $this;
    }

    public function getFrequencyDays(): ?int
    {
        return $this->frequencyDays;
    }

    public function setFrequencyDays(?int $days): static
    {
        $this->frequencyDays = $days;

        return $this;
    }

    public function getMaxOccurrences(): ?int
    {
        return $this->maxOccurrences;
    }

    public function setMaxOccurrences(?int $maxOccurrences): static
    {
        $this->maxOccurrences = $maxOccurrences;

        return $this;
    }

    public function getMessageTemplate(): string
    {
        return $this->messageTemplate;
    }

    public function setMessageTemplate(string $messageTemplate): static
    {
        $this->messageTemplate = trim($messageTemplate);

        return $this;
    }
}
