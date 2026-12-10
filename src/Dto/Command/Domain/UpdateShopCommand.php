<?php

namespace App\Dto\Command\Domain;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateShopCommand
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
        #[Assert\Length(max: 120, maxMessage: 'Le nom doit avoir au maximum {{ limit }} caractères.')]
        public string $shopName,

        #[Assert\Length(max: 255, maxMessage: "L'adresse doit avoir au maximum {{ limit }} caractères.")]
        public ?string $address = null,

        #[Assert\Length(max: 20, maxMessage: 'Le code postal doit avoir au maximum {{ limit }} chiffres.')]
        public ?string $postalCode = null,

        #[Assert\Length(max: 120, maxMessage: 'La ville doit avoir au maximum {{ limit }} caractères.')]
        public ?string $city = null,

        #[Assert\Length(max: 30, maxMessage: 'Le téléphone doit avoir au maximum {{ limit }} caractères.')]
        public ?string $shopPhone = null,
    ) {
    }
}
