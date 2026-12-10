<?php

namespace App\Exception\Domain\Customer;

use App\Exception\Domain\BusinessException;
use Symfony\Component\HttpFoundation\Response;

class CustomerNotFoundException extends BusinessException
{
    public function __construct()
    {
        parent::__construct('Client non trouvé');
    }

    public function getHttpStatus(): ?int
    {
        return Response::HTTP_NOT_FOUND;
    }
}
