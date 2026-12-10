<?php

namespace App\Exception\Domain\Customer;

use App\Exception\Domain\BusinessException;
use Symfony\Component\HttpFoundation\Response;

class CustomerArchivedException extends BusinessException
{
    public function __construct()
    {
        parent::__construct('Le client est archivé');
    }

    public function getHttpStatus(): ?int
    {
        return Response::HTTP_FORBIDDEN;
    }
}
