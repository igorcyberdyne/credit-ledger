<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Abstracts\BaseEntitySoftDeletable;
use App\Entity\Contracts\BlameableInterface;
use App\Entity\Traits\BlameableTrait;
use App\Repository\ShopSmsConfigurationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ShopSmsConfigurationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_shop_sms_configuration_shop', columns: ['shop_id'])]
#[Assert\Callback(callback: 'validateSendingHours')]
class ShopSmsConfiguration extends BaseEntitySoftDeletable implements BlameableInterface
{
    use BlameableTrait;

    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $uuid;

    #[ORM\OneToOne(targetEntity: Shop::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Shop $shop = null;

    #[ORM\Column]
    private bool $enabled = false;

    #[Assert\Length(max: 11)]
    #[ORM\Column(length: 11, nullable: true)]
    private ?string $senderName = null;

    #[Assert\Regex(pattern: '/^(?:[01]\d|2[0-3]):[0-5]\d$/')]
    #[ORM\Column(length: 5)]
    private string $sendingStartTime = '08:00';

    #[Assert\Regex(pattern: '/^(?:[01]\d|2[0-3]):[0-5]\d$/')]
    #[ORM\Column(length: 5)]
    private string $sendingEndTime = '20:00';

    public function __construct()
    {
        $this->uuid = Uuid::v7();
    }

    public function validateSendingHours(ExecutionContextInterface $context): void
    {
        if (
            1 !== preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $this->sendingStartTime)
            || 1 !== preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $this->sendingEndTime)
        ) {
            return;
        }

        if ($this->sendingStartTime >= $this->sendingEndTime) {
            $context
                ->buildViolation('L’heure de fin doit être postérieure à l’heure de début.')
                ->atPath('sendingEndTime')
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

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getSenderName(): ?string
    {
        return $this->senderName;
    }

    public function setSenderName(?string $senderName): static
    {
        $this->senderName = null !== $senderName ? trim($senderName) : null;

        return $this;
    }

    public function getSendingStartTime(): string
    {
        return $this->sendingStartTime;
    }

    public function setSendingStartTime(string $sendingStartTime): static
    {
        $this->sendingStartTime = $sendingStartTime;

        return $this;
    }

    public function getSendingEndTime(): string
    {
        return $this->sendingEndTime;
    }

    public function setSendingEndTime(string $sendingEndTime): static
    {
        $this->sendingEndTime = $sendingEndTime;

        return $this;
    }
}
