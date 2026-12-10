<?php

namespace App\Exception\Domain\User;

class UserDoesNotHaveShopException extends UserException
{
    public function __construct()
    {
        parent::__construct("L'utilisateur n'appartient à aucun shop");
    }

    public function getHttpStatus(): ?int
    {
        return 403;
    }
}
