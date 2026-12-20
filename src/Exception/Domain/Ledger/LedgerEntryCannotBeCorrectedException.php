<?php

namespace App\Exception\Domain\Ledger;

use App\Exception\Domain\BusinessException;
use Symfony\Component\HttpFoundation\Response;

class LedgerEntryCannotBeCorrectedException extends BusinessException
{
    public function getHttpStatus(): ?int
    {
        return Response::HTTP_CONFLICT;
    }
}
