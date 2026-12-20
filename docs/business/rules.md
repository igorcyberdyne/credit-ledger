# Règles métier

Règles appliquées par l'API. Chaque règle indique où elle est mise en œuvre et la réponse en cas de refus.

## Boutiques et accès

| Règle | Mise en œuvre |
|---|---|
| Un utilisateur ne voit et ne modifie que les données de sa boutique. Une donnée d'une autre boutique renvoie 404. | `ApiController::getShop()`, `get…ByUuidAndShop()` |
| Les opérations sur les clients, le grand livre, le tableau de bord et la boutique exigent au moins le rôle employé. | `#[IsGranted('ROLE_EMPLOYEE')]` |
| Un gérant a aussi les droits d'un employé. | `role_hierarchy` (`security.yaml`) |

## Grand livre

| # | Règle | Mise en œuvre | Refus |
|---|---|---|---|
| L1 | Un montant est toujours strictement positif. | `LedgerValidator`, `#[Assert\Positive]` | 422 |
| L2 | Un montant enregistré n'est jamais modifié : on annule et on crée une nouvelle écriture ([ADR 0001](../adr/0001-immutable-ledger.md)). | `CorrectLedgerEntryService` | — |
| L3 | Une écriture annulée, ou une écriture technique d'annulation, ne peut être ni annulée ni corrigée. Une correction déjà annulée ne peut pas être annulée une seconde fois. | `canBeReversed()`, `canCorrect()`, `ReverseLedgerEntryService`, `CorrectLedgerEntryService`, `UndoCorrectionService` | 409 |
| L4 | Toute **écriture active** peut être annulée ou corrigée, quelle que soit sa position dans l'historique ([ADR 0005](../adr/0005-any-active-entry-editable.md)). | `canBeReversed()`, `canCorrect()` | — |
| L5 | Le **montant** d'une correction ne peut pas être corrigé. Pour le changer, on annule la correction, puis on corrige l'écriture rétablie. | `canCorrect()`, `CorrectLedgerEntryService` | 409 |
| L6 | La description et la date d'une correction restent modifiables. | `CorrectLedgerEntryService` | — |
| L7 | Annuler une correction rétablit l'opération d'origine, avec son montant et sa date. | `UndoCorrectionService` | — |
| L8 | Une correction conserve la date de l'écriture corrigée (ou celle envoyée avec la correction). | `CorrectLedgerEntryService` | — |
| L9 | Le solde d'un client n'est jamais affiché négatif. | `getBalance()` (`max(0, …)`) | — |

Exemple pour L4 : un client a deux dettes, A (la plus ancienne) puis B. A peut être corrigée sans toucher à B. La correction de A est une nouvelle écriture : elle apparaît en haut de la timeline, avec la date de A.

## Timeline

| # | Règle |
|---|---|
| T1 | Les opérations sont affichées par ordre de saisie, la plus récente en premier. |
| T2 | Les écritures techniques d'annulation ne sont jamais affichées ni comptées dans la pagination. |
| T3 | Toute écriture active est proposée à la modification (`canReverse`, `canCorrect`), quelle que soit sa page. `canCorrectAmount` est faux pour une correction. |
| T4 | Une écriture annulée, remplacée par une correction ou une correction annulée est affichée en gris avec un badge (« Annulée » ou « Corrigée »). |

Détail des libellés : [Grand livre : timeline](../architecture/ledger.md#timeline-get-ledgerscustomersuuidledger).

## SMS

| # | Règle | Mise en œuvre |
|---|---|---|
| S1 | Aucun SMS n'est envoyé à un client sans numéro de téléphone. | `LedgerSmsListener`, `SmsReminderProcessor`, `SmsReminderDispatcher` |
| S2 | Chaque opération envoie **un seul** SMS : les écritures créées en interne par une correction ou une annulation de correction n'envoient pas de SMS « dette ajoutée » ou « paiement reçu ». | `$isPureDebt` / `$isPurePayment` |
| S3 | Modifier seulement la description ou la date d'une écriture n'envoie aucun SMS. | `CorrectLedgerEntryService` |
| S4 | Un SMS déjà envoyé, en cours d'envoi ou annulé n'est jamais renvoyé. | `SendSmsHandler` |

## Relances

| # | Règle | Mise en œuvre |
|---|---|---|
| R1 | Un client n'est relancé que s'il doit encore quelque chose. Dès que son solde revient à 0, ses cycles de relance sont clôturés. | `SmsReminderManager`, `SmsReminderProcessor`, `onReminderSent()` |
| R2 | Le délai d'une relance part de la **plus ancienne dette encore impayée** : les paiements remboursent les dettes les plus anciennes en premier ([ADR 0002](../adr/0002-fifo-oldest-unpaid-debt.md)). | `getOldestUnpaidDebtDate()` |
| R3 | Une boutique doit avoir activé les SMS, et les relances ne partent que dans sa plage horaire d'envoi. | `ShopSmsConfiguration`, `isWithinSendingWindow()` |
| R4 | Une règle ne s'applique que si le solde du client est compris entre son montant minimum et son montant maximum. | `isAmountEligible()` |
| R5 | Un client n'a qu'un seul cycle actif par règle. | `findActiveByCustomerAndRule()` |
| R6 | Une règle `ONE_TIME` envoie un seul SMS. Une règle `RECURRING` envoie un SMS tous les `frequencyDays` jours, jusqu'à `maxOccurrences` envois. | `onReminderSent()` |
| R7 | Une même occurrence de relance ne crée jamais deux SMS. | Clé d'idempotence `reminder:<cycle>:<occurrence>` |

Exemple pour R2 : dette de 100 € en janvier, dette de 50 € en mars, paiement de 100 € en avril. Le paiement règle la dette de janvier, donc la relance part de **mars**.

## Limites connues

- Les relances ne sont déclenchées par aucune commande ni tâche planifiée.
- La plage horaire d'envoi est comparée en UTC, et non dans le fuseau horaire de la boutique.
- Aucun fournisseur SMS réel n'est branché (`FakeSmsSender`).
- La règle L4 n'est pas protégée contre deux opérations simultanées sur le même client : le contrôle et la modification ne sont pas verrouillés ensemble.
