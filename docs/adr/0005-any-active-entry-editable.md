# 0005. Toute écriture active est modifiable

- **Statut** : Accepté. Remplace l'[ADR 0003](0003-only-latest-entry-editable.md).
- **Date** : 2026-12-20

## Contexte
L'[ADR 0003](0003-only-latest-entry-editable.md) réservait l'annulation et la correction à la dernière écriture active du client. C'était une règle provisoire. En pratique, elle bloque le commerçant : pour corriger une erreur de saisie ancienne, il devait d'abord annuler toutes les opérations saisies après elle.

## Décision
Toute écriture **active** d'un client peut être annulée ou corrigée, quelle que soit sa position dans l'historique.
- **Active** : ni annulée (`isCancelled()`), ni écriture technique d'annulation (`isReverseEntry()`).
- Les autres règles ne changent pas :
  - une écriture annulée ne s'annule pas et ne se corrige pas ;
  - une écriture technique d'annulation ne s'annule pas et ne se corrige pas. Cette protection est maintenant portée par `canBeReversed()` et `canCorrect()` dans l'entité, et par `CorrectLedgerEntryService` ;
  - le montant d'une correction ne se corrige pas : on annule la correction, puis on corrige l'écriture rétablie ;
  - une correction ou une annulation de correction garde la date de l'écriture d'origine.
- **Dans la timeline** : `canReverse`, `canCorrect` et `canCorrectAmount` dépendent seulement de l'état de l'écriture, et plus de sa position.
- `LatestLedgerEntryGuard`, `LedgerEntryNotLatestException` et `LedgerEntryRepository::findLatestActiveEntry()` sont supprimés.

## Options écartées
- **Annuler partout, corriger seulement la dernière** : moins de risques sur le montant, mais l'erreur ancienne se corrige toujours en deux temps (annulation, puis nouvelle saisie).
- **Modifiable pendant un délai après la saisie** : protège les écritures anciennes, mais demande de fixer un délai arbitraire et bloque les corrections tardives légitimes.

## Conséquences
- Le commerçant corrige directement une erreur ancienne. Le solde et la date de relance (FIFO, [ADR 0002](0002-fifo-oldest-unpaid-debt.md)) se recalculent à partir des écritures : rien d'autre à mettre à jour.
- **Ordre de la timeline** : elle suit l'ordre de saisie (`id DESC`). Une correction d'une écriture ancienne est une nouvelle écriture : elle apparaît **en haut** de la timeline, avec la date de l'écriture d'origine.
- Le client reçoit un SMS pour chaque annulation ou correction, y compris sur une écriture ancienne. Le solde indiqué dans ce SMS est le solde actuel.
- Changement visible par l'application mobile : plus d'écritures ont `canReverse`, `canCorrect` ou `canCorrectAmount` à `true`, et l'API ne renvoie plus l'erreur 409 « Seule la dernière opération du client peut être annulée / corrigée ».
- La limite de l'ADR 0003 sur les opérations simultanées disparaît avec le contrôle : il n'y a plus de « dernière écriture » à protéger.
