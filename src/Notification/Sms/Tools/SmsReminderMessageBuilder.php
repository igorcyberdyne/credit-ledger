<?php

declare(strict_types=1);

namespace App\Notification\Sms\Tools;

use App\Entity\SmsReminderCycle;
use App\ValueObject\Money;

final readonly class SmsReminderMessageBuilder
{
    public function build(
        SmsReminderCycle $cycle,
        int $balanceInCents,
    ): string {
        $customer = $cycle->getCustomer();
        $rule = $cycle->getRule();

        if (null === $customer || null === $rule) {
            throw new \LogicException('A reminder cycle must have a customer and a rule.');
        }

        $shop = $rule->getShop();

        if (null === $shop) {
            throw new \LogicException('The reminder rule must belong to a shop.');
        }

        $template = $rule->getMessageTemplate();

        if (empty($template) || empty(trim($template))) {
            throw new \LogicException('The reminder message template cannot be empty.');
        }

        $balance = (new Money(
            $balanceInCents,
            $shop->getCurrency(),
        ))->format();

        return strtr($template, [
            '{firstname}' => $customer->getFirstname() ?? '',
            '{balance}' => $balance,
            '{shopName}' => $shop->getName(),
        ]);
    }
}
