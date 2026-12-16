<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Abstracts\BaseEntitySoftDeletable;
use App\Enum\Reminder\SmsReminderFrequencyEnum;
use App\Repository\SmsReminderRuleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SmsReminderRuleRepository::class)]
#[ORM\Index(name: 'idx_sms_rule_shop_enabled', columns: ['shop_id', 'enabled'])]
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
    private string $name;

    #[ORM\Column]
    private bool $enabled = true;

    #[Assert\PositiveOrZero]
    #[ORM\Column]
    private int $daysAfterCreation = 7;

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
    private string $messageTemplate;

    public function __construct()
    {
        $this->uuid = Uuid::v7();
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function isEnabled(): ?bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getDaysAfterCreation(): ?int
    {
        return $this->daysAfterCreation;
    }

    public function setDaysAfterCreation(int $daysAfterCreation): static
    {
        $this->daysAfterCreation = $daysAfterCreation;

        return $this;
    }

    public function getMinAmountInCents(): ?int
    {
        return $this->minAmountInCents;
    }

    public function setMinAmountInCents(int $minAmountInCents): static
    {
        $this->minAmountInCents = $minAmountInCents;

        return $this;
    }

    public function getMaxAmountInCents(): ?int
    {
        return $this->maxAmountInCents;
    }

    public function setMaxAmountInCents(?int $maxAmountInCents): static
    {
        $this->maxAmountInCents = $maxAmountInCents;

        return $this;
    }

    public function getFrequency(): ?SmsReminderFrequencyEnum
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

    public function setFrequencyDays(?int $frequencyDays): static
    {
        $this->frequencyDays = $frequencyDays;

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

    public function getMessageTemplate(): ?string
    {
        return $this->messageTemplate;
    }

    public function setMessageTemplate(string $messageTemplate): static
    {
        $this->messageTemplate = $messageTemplate;

        return $this;
    }

    public function getShop(): ?Shop
    {
        return $this->shop;
    }

    public function setShop(?Shop $shop): static
    {
        $this->shop = $shop;

        return $this;
    }
}
