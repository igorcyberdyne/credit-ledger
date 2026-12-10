<?php

namespace App\Service;

use App\Enum\CurrencyEnum;
use App\Tools\Helper;
use App\ValueObject\Country;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class CountryService
{
    private static ?array $countries = null;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<Country>|Country[]|null
     */
    public function loadCountries(): ?array
    {
        if (null !== self::$countries) {
            return self::$countries;
        }

        try {
            $path = $this->container->getParameter('countries_json_file');

            foreach (Helper::loadJsonFile($path) as $item) {
                if (!$this->canUseCurrency($item['currency'])) {
                    continue;
                }

                self::$countries[] = new Country(
                    name: $item['name'],
                    code: $item['code'],
                    currency: CurrencyEnum::tryFrom($item['currency']),
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('Failed to load country: %s', $e->getMessage()), $e->getTrace());
        }

        return self::$countries;
    }

    public function canUseCurrency(string $currency): bool
    {
        return null !== CurrencyEnum::tryFrom($currency);
    }

    public function getCountryByCodeOrName(?string $codeOrName): ?Country
    {
        if (null === $codeOrName) {
            return null;
        }

        foreach ($this->loadCountries() as $country) {
            if (strtolower($country->code) === strtolower($codeOrName) || strtolower($country->name) === strtolower($codeOrName)) {
                return $country;
            }
        }

        return null;
    }
}
