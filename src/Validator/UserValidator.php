<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\Command\Security\UserUpdateCommand;
use App\Exception\Domain\User\UserException;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\Response;

readonly class UserValidator
{
    public function __construct(
        protected UserRepository $userRepository,
    ) {
    }

    public function validateEmail(string $email): void
    {
        if ($this->userRepository->existsByEmail($email)) {
            throw (new UserException('Cette adresse email est déjà utilisée.'))->setHttpStatus(Response::HTTP_CONFLICT);
        }
    }

    public function validateUpdatingProfile(UserUpdateCommand $command): void
    {
        $valid = !empty(trim($command->firstname ?? '')) && !empty(trim($command->lastname ?? '')) && !empty(trim($command->phone ?? ''));

        if ($valid) {
            return;
        }

        throw (new UserException('Les données du profil ne sont pas valide.'))->setHttpStatus(Response::HTTP_BAD_REQUEST);
    }
}
