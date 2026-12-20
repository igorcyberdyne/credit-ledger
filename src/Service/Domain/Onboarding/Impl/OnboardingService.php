<?php

declare(strict_types=1);

namespace App\Service\Domain\Onboarding\Impl;

use App\Dto\Command\Domain\OnboardingCommand;
use App\Dto\Command\Security\UserCreateCommand;
use App\Entity\Shop;
use App\Enum\ShopStatusEnum;
use App\Enum\ShopTypeEnum;
use App\Service\CountryService;
use App\Service\Domain\Onboarding\Contracts\OnboardingServiceInterface;
use App\Service\Security\UserManager;
use App\Validator\OnboardingValidator;
use App\ValueObject\Onboarding;
use Doctrine\ORM\EntityManagerInterface;

final readonly class OnboardingService implements OnboardingServiceInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserManager $userManager,
        private OnboardingValidator $validator,
        private CountryService $countryService,
    ) {
    }

    public function create(
        OnboardingCommand $command,
    ): Onboarding {
        $this->validator->validate($command);

        return $this->entityManager->wrapInTransaction(function () use ($command): Onboarding {
            $currency = $this->countryService->getCountryByCodeOrName($command->country)->currency;

            $shop = $this->createShop($command);
            $shop->setCurrency($currency);

            $this->entityManager->persist($shop);

            $manager = $this->userManager->createManager(
                new UserCreateCommand(
                    firstname: $command->firstname,
                    lastname: $command->lastname,
                    email: $command->email,
                    phone: $command->phone,
                    password: $command->password,
                ),
                $shop
            );

            $this->entityManager->flush();

            return new Onboarding(
                shop: $shop,
                user: $manager,
            );
        });
    }

    private function createShop(
        OnboardingCommand $command,
    ): Shop {
        $shop = new Shop();

        $shop
            ->setName(trim($command->shopName))
            ->setAddress(trim($command->address))
            ->setPostalCode(trim($command->postalCode))
            ->setCity(trim($command->city))
            ->setCountry(trim($command->country))
            ->setPhone(trim($command->shopPhone))
            ->setTimezone($command->timezone ?: 'Europe/Paris')
            ->setStatus(ShopStatusEnum::ACTIVE)
            ->setType(ShopTypeEnum::BUSINESS);

        return $shop;
    }
}
