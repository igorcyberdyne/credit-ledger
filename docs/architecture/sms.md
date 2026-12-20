# SMS et relances

Deux sortes de SMS partent vers les clients :
- les **SMS de notification**, envoyés à chaque opération sur le grand livre ;
- les **SMS de relance**, envoyés automatiquement tant qu'une dette reste impayée.

Dans les deux cas, le SMS est d'abord **enregistré en base** (`SmsMessage`), puis envoyé de façon **asynchrone** par Messenger.

## Envoi d'un SMS

```mermaid
flowchart LR
    subgraph API["Requête API (conteneur php)"]
        S[Service métier] -->|événement| L[LedgerSmsListener]
        P[SmsReminderDispatcher]
        L --> DB[(SmsMessage PENDING)]
        P --> DB
        L -->|SmsMessageCommand uuid| Q[[Transport async]]
        P -->|SmsMessageCommand uuid| Q
    end
    subgraph W["Conteneur worker"]
        Q --> H[SendSmsHandler]
        H --> SND[SmsSenderInterface]
        H -->|relance envoyée| RM[SmsReminderManager::onReminderSent]
    end
```

`SendSmsHandler` (dans `messenger:consume async`) :
1. ignore un SMS déjà `SENT`, `PROCESSING` ou `CANCELLED` ;
2. passe le SMS à `PROCESSING` et enregistre la tentative **avant** d'appeler le fournisseur ;
3. appelle `SmsSenderInterface`. En cas d'échec, le SMS est marqué en échec et l'exception est relancée, pour que Messenger réessaie (3 fois, puis transport `failed`) ;
4. passe le SMS à `SENT` et, s'il s'agit d'une relance, met à jour son cycle dans le même enregistrement.

Statuts d'un SMS : `PENDING` → `PROCESSING` → `SENT`, ou `FAILED` / `CANCELLED`.

> La seule implémentation de `SmsSenderInterface` est pour l'instant `FakeSmsSender` : aucun SMS réel n'est envoyé.
> Après une modification d'un handler, il faut redémarrer le conteneur `worker`.

## SMS de notification

`LedgerSmsListener` écoute les événements du grand livre et construit le texte avec `SmsTemplateBuilder` :

| Événement | Écriture portée par l'événement | Exemple de SMS |
|---|---|---|
| `DebtCreatedEvent` | la dette créée | « Bonjour Jean, une dette de 10,00 € a été ajoutée chez Épicerie Test. Solde actuel : 10,00 €. Merci ! » |
| `PaymentCreatedEvent` | le paiement créé | « Bonjour Jean, paiement de 3,00 € reçu chez Épicerie Test. Solde restant : 7,00 €. Merci ! » |
| `LedgerReversedEvent` | l'écriture **annulée** (pas l'écriture d'annulation) | « Bonjour Jean, votre dette de 10,00 € chez Épicerie Test a été annulée. Solde actuel : 0,00 €. » |
| `LedgerCorrectedEvent` | l'écriture **d'origine** ; le nouveau montant est dans `getCorrections()->last()` | « … votre dette de 10,00 € chez Épicerie Test a été corrigée à 15,00 €. Solde actuel : 15,00 €. » |
| `LedgerCorrectionUndoneEvent` | l'écriture **rétablie** | « … la correction de votre dette chez Épicerie Test a été annulée : montant rétabli à 10,00 €. Solde actuel : 10,00 €. » |

Un seul SMS par opération, et aucun SMS si le client n'a pas de numéro. Voir [Règles métier](../business/rules.md#sms).

## Relances automatiques

### Modèle

| Entité | Rôle |
|---|---|
| `ShopSmsConfiguration` | Active les SMS pour une boutique et définit la plage horaire d'envoi (`sendingStartTime`, `sendingEndTime`) |
| `SmsReminderRule` | Règle de relance d'une boutique : délai après la date de référence (`daysAfterReferenceDate`), montant minimum et maximum, fréquence (`ONE_TIME` ou `RECURRING` avec `frequencyDays`), nombre maximal d'envois (`maxOccurrences`), modèle de message |
| `SmsReminderCycle` | Relance en cours pour un client et une règle : date de référence, prochain envoi (`nextSendAt`), nombre d'envois, statut (`ACTIVE`, `COMPLETED`, `CANCELLED`) |

### Déroulement

```mermaid
sequenceDiagram
    participant RM as SmsReminderManager
    participant PR as SmsReminderProcessor
    participant DI as SmsReminderDispatcher
    participant H as SendSmsHandler (worker)

    Note over RM: processCustomer(client)
    RM->>RM: solde ≤ 0 → clôture des cycles actifs
    RM->>RM: date de référence = getOldestUnpaidDebtDate()
    RM->>RM: pour chaque règle active et éligible (montant) : création d'un cycle<br/>nextSendAt = date de référence + daysAfterReferenceDate

    Note over PR: processDueCycles(now)
    PR->>PR: cycles échus, solde > 0, numéro présent,<br/>SMS activés, dans la plage horaire
    PR->>DI: cycles éligibles
    DI->>DI: SmsMessage (clé d'idempotence reminder:<cycle>:<occurrence>)<br/>nextSendAt = null
    DI->>H: SmsMessageCommand
    H->>RM: onReminderSent(cycle)
    RM->>RM: ONE_TIME, maxOccurrences atteint ou solde ≤ 0 → COMPLETED<br/>sinon nextSendAt = envoi + frequencyDays
```

- La **date de référence** est la date de la plus ancienne dette encore impayée (FIFO), voir [ADR 0002](../adr/0002-fifo-oldest-unpaid-debt.md). Elle n'est utilisée qu'à la création d'un cycle : un cycle déjà actif garde ses dates.
- La **clé d'idempotence** empêche de créer deux fois le SMS d'une même occurrence si le traitement est relancé.
- Le solde est vérifié trois fois : à la création du cycle, juste avant la création du SMS, et à la réception de l'envoi.

### Limites actuelles
- **Rien ne déclenche encore les relances** : aucune commande console ni aucune tâche planifiée n'appelle `processCustomer()` ou `processDueCycles()`. Ces méthodes ne sont appelées que dans les tests.
- **La plage horaire est comparée en UTC** (`$now->format('H:i')`), alors que la boutique a un fuseau horaire (`Shop::timezone`, par défaut `Europe/Paris`).
- `POST /customers/{uuid}/reminders` (relance manuelle) se contente pour l'instant d'écrire la demande dans les logs.
