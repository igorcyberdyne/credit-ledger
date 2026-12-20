<?php

namespace App\Exception\Domain\Ledger;

use App\Exception\Domain\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Annulation de correction demandée sur une écriture qui n'est pas une correction.
 */
class LedgerEntryIsNotACorrectionException extends BusinessException
{
    public function getHttpStatus(): ?int
    {
        return Response::HTTP_CONFLICT;
    }
}
