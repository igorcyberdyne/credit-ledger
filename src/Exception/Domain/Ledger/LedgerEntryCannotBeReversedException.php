<?php

namespace App\Exception\Domain\Ledger;

use App\Exception\Domain\BusinessException;
use Symfony\Component\HttpFoundation\Response;

class LedgerEntryCannotBeReversedException extends BusinessException
{
    public function getHttpStatus(): ?int
    {
        return Response::HTTP_CONFLICT;
    }
}
