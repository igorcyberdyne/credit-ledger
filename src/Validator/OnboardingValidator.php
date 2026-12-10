<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\Command\Domain\OnboardingCommand;
use App\Exception\Domain\BusinessException;
use App\Exception\Domain\CountryException;
use App\Exception\Domain\OnboardingException;
use App\Service\CountryService;
use Symfony\Component\HttpFoundation\Response;

final readonly class OnboardingValidator
{
    public function __construct(
        private UserValidator $userValidator,
        private ShopValidator $shopValidator,
        private CountryService $countryService,
    ) {
    }

    public function validate(OnboardingCommand $command): void
    {
        $this->validateShopName($command);

        $this->validateEmail($command);

        $this->validateCountry($command);
    }

    private function validateEmail(OnboardingCommand $dto): void
    {
        try {
            $this->userValidator->validateEmail($dto->email);
        } catch (\Throwable $exception) {
            $exception = new OnboardingException($exception instanceof BusinessException ? $exception->getMessage() : 'Cette adresse email est déjà utilisée.');
            throw $exception->setHttpStatus($exception->getHttpStatus() ?? Response::HTTP_BAD_REQUEST);
        }
    }

    private function validateShopName(OnboardingCommand $dto): void
    {
        try {
            $this->shopValidator->validateShopName($dto->shopName);
        } catch (\Throwable $exception) {
            $exception = new OnboardingException($exception instanceof BusinessException ? $exception->getMessage() : 'Une boutique avec ce nom existe déjà.');

            throw $exception->setHttpStatus($exception->getHttpStatus() ?? Response::HTTP_BAD_REQUEST);
        }
    }

    private function validateCountry(OnboardingCommand $command): void
    {
        $country = $this->countryService->getCountryByCodeOrName($command->country);
        if (null !== $country) {
            return;
        }

        throw (new CountryException('Pays inconnu.'))->setHttpStatus(Response::HTTP_BAD_REQUEST);
    }
}
