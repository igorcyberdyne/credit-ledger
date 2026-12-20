# Grand livre

Le grand livre (`LedgerEntry`) contient toutes les opérations d'un client : ses **dettes** (`DEBT`) et ses **paiements** (`PAYMENT`). Il est **immuable** : un montant enregistré n'est jamais modifié, on ajoute une nouvelle écriture à la place (voir [ADR 0001](../adr/0001-immutable-ledger.md)).

## Écriture (`LedgerEntry`)

| Champ | Rôle |
|---|---|
| `type` | `DEBT` ou `PAYMENT` |
| `amountInCents` | Montant positif, en centimes (`Money` pour l'affichage, dans la devise de la boutique) |
| `occurredAt` | Date de l'opération, envoyée par le mobile (peut être antérieure à la saisie) |
| `createdAt` | Date de saisie, utilisée à défaut d'`occurredAt` |
| `paymentMethod` | Pour un paiement : `CASH`, `CARD`, `TRANSFER`, `CHECK`, `OTHER` |
| `originalEntry` / `reversal` | Lien entre une écriture et son annulation (un-à-un) |
| `correctedEntry` / `corrections` | Lien entre une correction et l'écriture qu'elle remplace |

Méthodes utiles : `isCancelled()`, `isReverseEntry()`, `isCorrection()`, `canBeReversed()`, `canCorrect()`, `reverse()`, `balanceImpact()`.

## Opérations

### Créer une dette ou un paiement
`CreateDebtService` et `CreatePaymentService` créent l'écriture, puis envoient `DebtCreatedEvent` ou `PaymentCreatedEvent` (SMS de confirmation).

Les contrôleurs passent `$isPureDebt` / `$isPurePayment` à `true`. Les services internes (correction, annulation de correction) passent `false` : ces écritures techniques ne déclenchent donc pas de SMS de confirmation.

### Annuler (contre-passation)
`ReverseLedgerEntryService` crée une **écriture inverse** de même montant et de type opposé, liée par `originalEntry`. L'écriture d'origine devient annulée (`isCancelled()`). Événement : `LedgerReversedEvent`.

### Corriger
`CorrectLedgerEntryService` :
- **Même montant** : la description et la date sont modifiées sur place. Aucun événement n'est envoyé.
- **Montant différent** : dans une transaction, l'écriture d'origine est annulée, puis une nouvelle écriture est créée avec le nouveau montant, liée par `correctedEntry`. La nouvelle écriture **reprend la date de l'écriture d'origine**. Événement : `LedgerCorrectedEvent`.

### Annuler une correction
`POST /ledgers/{uuid}/reverse` sur une **correction** passe par `UndoCorrectionService` (le contrôleur aiguille selon `getCorrectedEntry()`) :
1. la correction est annulée ;
2. une écriture rétablit l'opération d'origine, avec le montant et la date d'origine.

Événement : `LedgerCorrectionUndoneEvent`.

```mermaid
flowchart TB
    D1["D1 : dette 10 €"] -- correction à 15 € --> X1["Annulation de D1 (PAYMENT 10 €)"]
    X1 --> D2["D2 : dette 15 € (correctedEntry = D1)"]
    D2 -- annulation de la correction --> X2["Annulation de D2 (PAYMENT 15 €)"]
    X2 --> D3["D3 : dette 10 € rétablie (date de D1)"]
```

### Règles appliquées avant toute modification
Voir [Règles métier](../business/rules.md) :
- une écriture annulée, ou une écriture technique d'annulation, ne peut être ni annulée ni corrigée ;
- le montant d'une correction ne peut pas être corrigé.

Toute autre écriture peut être annulée ou corrigée, quelle que soit sa position dans l'historique ([ADR 0005](../adr/0005-any-active-entry-editable.md)).

Ces refus renvoient une erreur **409**.

## Solde et statistiques

- `LedgerEntryRepository::getBalance()` : somme des dettes moins somme des paiements, bornée à 0. Les annulations s'équilibrent avec les écritures qu'elles annulent.
- `getStatistics()` : solde, total des dettes, total payé, nombre d'opérations et dernière date.
- `getOldestUnpaidDebtDate()` : date de la plus ancienne dette encore impayée (FIFO), utilisée pour les relances. Voir [ADR 0002](../adr/0002-fifo-oldest-unpaid-debt.md).

## Timeline (`GET /ledgers/customers/{uuid}/ledger`)

`GetCustomerLedgerService` pagine `createCustomerHistoryQueryBuilder()`, puis `CustomerLedgerTimelineBuilder` construit chaque ligne.

- **Ordre** : ordre de saisie (`id DESC`), la plus récente en premier.
- **Écritures techniques d'annulation** : exclues dans la requête, donc ni affichées ni comptées dans la pagination.
- **Requêtes** : `reversal`, `correctedEntry` et `corrections` sont chargés dans la même requête que la page.
- **Actions** : elles dépendent de l'état de l'écriture, pas de sa position. Toute écriture active a `canReverse` à vrai.
  - `canCorrect` : la description et la date sont modifiables.
  - `canCorrectAmount` : le montant aussi (faux pour une correction).
- **Date** : `occurredAt`, sinon `createdAt`.

| Cas | Libellé | Badge | Icône | Couleur |
|---|---|---|---|---|
| Dette / paiement actif | description, ou « Dette » / « Paiement » | aucun | `arrow_up` / `arrow_down` | rouge / vert |
| Correction active | Dette corrigée (10,00 € → 15,00 €) : *description saisie* | Correction | `edit` | rouge / vert |
| Correction annulée | Correction annulée (10,00 € → 15,00 €) | Annulée | `undo` | gris |
| Écriture remplacée par une correction | Dette remplacée par une correction : *description* | Corrigée | `edit` | gris |
| Écriture annulée | Dette annulée : *description* | Annulée | `undo` | gris |

La description générée automatiquement pour une correction (« Correction : 10,00 € -> 15,00 € ») n'est pas reprise, car elle répète les montants déjà affichés.
