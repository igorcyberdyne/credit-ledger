<?php

namespace App\Exception\Domain\Ledger;

use App\Exception\Domain\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seule la dernière écriture active d'un client peut être annulée ou corrigée.
 */
class LedgerEntryNotLatestException extends BusinessException
{
    public function getHttpStatus(): ?int
    {
        return Response::HTTP_CONFLICT;
    }
}
