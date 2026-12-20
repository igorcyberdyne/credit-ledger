# Vue d'ensemble

## Pile technique

| Élément | Choix |
|---|---|
| Langage et framework | PHP 8.3, Symfony |
| Base de données | MariaDB, Doctrine ORM et migrations |
| Authentification | JWT (LexikJWTAuthenticationBundle) et refresh token (GesdinetJWTRefreshTokenBundle) |
| Traitements asynchrones | Symfony Messenger, transport `async` (Doctrine), consommé par le conteneur `worker` |
| Pagination | KnpPaginator |
| Audit et suppression logique | Subscribers maison (`Blameable`, `Timestampable`) et filtre Gedmo `softdeleteable` |
| Tests | PHPUnit 11, Zenstruck Foundry |
| Environnement | Docker Compose : `php`, `nginx`, `database`, `worker`, `adminer`, `mailcatcher` |

Toutes les dates sont manipulées en **UTC** (`Kernel::boot()`).

## Organisation du code (`src/`)

| Dossier | Rôle |
|---|---|
| `Controller/RestApi` | Contrôleurs REST, tous dérivés de `ApiController` |
| `Dto/Command`, `Dto/Criteria` | Données reçues par l'API (`#[MapRequestPayload]`, `#[MapQueryString]`) |
| `Dto/Response` | Données renvoyées par l'API |
| `Service/Domain/<Contexte>` | Logique métier : `Contracts/` (interfaces) et `Impl/` (implémentations), voir [ADR 0004](../adr/0004-service-contracts.md) |
| `Entity`, `Repository` | Modèle Doctrine et requêtes |
| `Manager` | Gestion des SMS et des relances |
| `Event/Domain`, `EventListener` | Événements métier, envoi des SMS, conversion des erreurs en JSON |
| `MessageHandler`, `Notification/Sms` | Envoi asynchrone des SMS |
| `Mapper` | Conversion des entités en DTO de réponse |
| `Exception/Domain` | Exceptions métier, toutes dérivées de `BusinessException` |
| `Enum`, `ValueObject` | Énumérations et objets valeur (`Money`, `CustomerBalance`…) |
| `Validator` | Validation métier des commandes |

## Parcours d'une requête

```mermaid
sequenceDiagram
    participant App as Application mobile
    participant C as Contrôleur (ApiController)
    participant S as Service métier (Contracts/Impl)
    participant R as Repository / Doctrine
    participant E as EventDispatcher
    participant M as Mapper

    App->>C: Requête JSON + JWT
    C->>C: DTO Command/Criteria (validation)
    C->>S: appel avec la boutique de l'utilisateur (getShop())
    S->>R: lecture / écriture (transaction)
    S->>E: événement métier (après flush)
    S->>M: entité → DTO de réponse
    M-->>C: DTO
    C-->>App: {"data": …} via apiSuccess() / apiCreated()
```

- **Réponses** : `ApiSuccessResponse`, avec `skip_null_values`.
- **Erreurs** : toute exception dérivée de `BusinessException` porte un code métier, un statut HTTP et des détails. `ApiRestExceptionListener` la convertit en `{"error": {"code", "message", "details"}}`. Les contrôleurs ne construisent pas de réponse d'erreur eux-mêmes.

## Sécurité et multi-boutique

- **Connexion** : `POST /api/login` (email et mot de passe) renvoie un JWT, et `POST /api/token/refresh` le renouvelle.
- **Routes publiques** : `/api/login`, `/api/token/refresh`, `/api/onboarding` et `/api/doc`. Toutes les autres routes `/api` exigent un JWT valide.
- **Rôles** : `ROLE_SYSTEM` ⊃ `ROLE_MANAGER` ⊃ `ROLE_EMPLOYEE`. Les contrôleurs métier (clients, grand livre, tableau de bord, boutique) exigent `ROLE_EMPLOYEE`.
- **Cloisonnement** : chaque utilisateur appartient à une boutique (`Shop`). `ApiController::getShop()` la renvoie, et les services chargent les données par boutique (par exemple `getLedgerByUuidAndShop()`, `getCustomerByUuidAndShop()`). Une donnée d'une autre boutique renvoie **404**, comme si elle n'existait pas.
- Toute nouvelle méthode de service qui reçoit un UUID venant de l'API doit aussi recevoir la boutique et charger la donnée avec un filtre par boutique.

## Modèle de données

```mermaid
erDiagram
    Shop ||--o{ User : "emploie"
    Shop ||--o{ Customer : "a pour clients"
    Shop ||--o{ LedgerEntry : "enregistre"
    Customer ||--o{ LedgerEntry : "a pour écritures"
    Shop ||--o| ShopSmsConfiguration : "configure"
    Shop ||--o{ SmsReminderRule : "définit"
    Customer ||--o{ SmsReminderCycle : "est relancé par"
    SmsReminderRule ||--o{ SmsReminderCycle : "génère"
    SmsReminderCycle ||--o{ SmsMessage : "envoie"
    LedgerEntry |o--o| LedgerEntry : "originalEntry / reversal"
    LedgerEntry }o--o| LedgerEntry : "correctedEntry / corrections"
```

- Les entités héritent de `BaseEntity` ou `BaseEntitySoftDeletable`.
- Les champs d'audit (`createdAt`, `updatedAt`, `createdBy`, `updatedBy`, `deletedBy`) sont remplis automatiquement.
- Les relations des entités SMS (`SmsReminderRule`, `SmsReminderCycle`, `SmsMessage`, `ShopSmsConfiguration`) n'ont pas de côté inverse : on les retrouve par leurs repositories.

Détails : [Grand livre](ledger.md), [SMS et relances](sms.md).
