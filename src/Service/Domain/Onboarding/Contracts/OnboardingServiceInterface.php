<?php

declare(strict_types=1);

namespace App\Service\Domain\Onboarding\Contracts;

use App\Dto\Command\Domain\OnboardingCommand;
use App\ValueObject\Onboarding;

interface OnboardingServiceInterface
{
    public function create(
        OnboardingCommand $command,
    ): Onboarding;
}
