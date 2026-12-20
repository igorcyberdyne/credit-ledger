# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Projet

API REST Symfony (PHP 8.3, Doctrine/MariaDB) de « cahier de crédit » pour commerçants : chaque `Shop` suit les dettes et paiements de ses `Customer` via des `LedgerEntry`, et leur envoie des SMS (notifications et relances).

- **Langues** : le code, les commentaires, les messages d'erreur, les SMS et la documentation sont en **français**. Les messages de commit et les descriptions de PR sont en **anglais**.
- **Documentation détaillée** : `docs/`, avec l'architecture, le glossaire, les règles métier numérotées, les ADR et la spécification OpenAPI (`docs/api/openapi.yaml`, écrite à la main). La lire avant de toucher au grand livre ou aux SMS, et la mettre à jour dans le même commit que le changement de comportement.

## Environnement et commandes

PHP n'est **pas** installé sur l'hôte : tout passe par le conteneur Docker `php` (`docker compose exec -T php …`). Le `Makefile` détecte le conteneur et préfixe automatiquement ses commandes.

```bash
make up / make down / make build        # services Docker (php, nginx, database, worker, adminer, mailcatcher)
make phpunit                            # suite complète (supprime var/cache et var/log avant)
make phpunit filter=testMethodName      # un test par nom
make phpunit path=tests/Manager/SmsReminderProcessorTest.php   # un fichier
make cs-fixer / make test-cs-fixer      # php-cs-fixer (règles @Symfony), appliquer / dry-run
make symfony-lint                       # lint:container + lint:yaml config
make test-schema / make test-routing    # validation schéma Doctrine / routes
make test                               # pipeline local complet ; `make ci` = pipeline de la CI GitHub
```

Commandes directes utiles :

```bash
docker compose exec -T php php vendor/bin/phpunit --filter NomDuTest
docker compose exec -T php php vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php <chemins…>
docker compose exec -T php php bin/console lint:container
```

- **Chaque lancement de PHPUnit recrée la base de test** (`tests/bootstrap.php` → `Tests\Tools\Database::resetDatabase()` : drop, create, migrations, fixtures). Compter environ 10 s de démarrage, même pour un seul test.
- `phpunit.dist.xml` échoue sur les dépréciations, notices et warnings.
- **php-cs-fixer** : avec plusieurs chemins, `--config=.php-cs-fixer.dist.php` est obligatoire. Il trie les imports et **supprime les imports inutilisés**. Si un remplacement de type a échoué, il supprime donc l'import ajouté sans prévenir : relire le fichier après.
- **Migrations** : elles sont **régénérées** plutôt qu'empilées. Les cibles `build-with-fixtures` et `reset-migration-with-db-fixtures` lancent `migrations-remove` (`rm migrations/*.php`) puis `make:migration`. Ne jamais les lancer sans accord : elles suppriment les migrations existantes et la base.
- **Recharger une base** : `make reset-db-with-fixtures` (dev) et `make reset-db-with-fixtures-test` (test) suppriment et recréent la base, appliquent les migrations existantes sans y toucher, puis chargent les fixtures. Elles effacent les données : demander avant de les lancer. Jeu de données : `docs/development/fixtures.md`.
- **Worker** : le service `worker` consomme en continu le transport Messenger `async`. Après une modification d'un handler, il faut le redémarrer.
- **Doc API** : Swagger UI sur http://localhost:8080/api/doc, en dev et en test uniquement (`config/routes/api_doc.yaml`, `ApiDocController`). Il sert `docs/api/openapi.yaml` tel quel. `ApiDocControllerTest` échoue si une route de l'API n'y est pas décrite.
- **Outils absents** : PHPStan n'est pas installé, ni la GitHub CLI (`gh`) sur l'hôte.
- **Push** : `git push` peut échouer depuis une session non interactive (identifiants GitHub HTTPS). Dans ce cas, demander à l'utilisateur de pousser depuis PhpStorm ou un vrai terminal.

## Architecture

**Flux d'une requête** : `Controller/RestApi/*` (hérite de `ApiController`) → service métier → `Mapper` → DTO `Dto/Response`.
- Les entrées sont des DTO `Dto/Command` et `Dto/Criteria`, injectés via `#[MapRequestPayload]` / `#[MapQueryString]`.
- Les réponses passent par `apiSuccess()` / `apiCreated()` (enveloppe `ApiSuccessResponse`, `skip_null_values`).
- Les erreurs sont des exceptions dérivées de `Exception/Domain/BusinessException`. `ApiRestExceptionListener` les convertit en `{"error": {code, message, details}}`.

**Services métier** (`Service/Domain/<Contexte>/`) : `Contracts/` contient les interfaces, et `Impl/` les implémentations `final readonly`, une par cas d'usage. Chaque interface n'a qu'une implémentation, et l'autowiring suffit ([ADR 0004](docs/adr/0004-service-contracts.md)). Les classes utilitaires (`CustomerLedgerTimelineBuilder`, `GetCustomersService`) n'ont pas d'interface.

**Grand livre** (`LedgerEntry`, détails dans `docs/architecture/ledger.md`) :
- `DEBT` / `PAYMENT`, montant `amountInCents` entier positif. `Money` gère l'affichage dans la devise de la boutique.
- Annulation : écriture inverse via `LedgerEntry::reverse()`, liée par `originalEntry` / `reversal`.
- Correction de montant : annulation, puis nouvelle écriture liée par `correctedEntry` / `corrections`, dans `wrapInTransaction`. Une correction de la description ou de la date seule modifie l'écriture sur place.
- Annuler une correction passe par `POST /ledgers/{uuid}/reverse` sur la correction : le contrôleur aiguille vers `UndoCorrectionService`.
- Solde : `getBalance()`. Date de référence des relances : `getOldestUnpaidDebtDate()` (FIFO, [ADR 0002](docs/adr/0002-fifo-oldest-unpaid-debt.md)). Timeline : `createCustomerHistoryQueryBuilder()` + `CustomerLedgerTimelineBuilder`.

**Événements → SMS** (détails dans `docs/architecture/sms.md`) : les services envoient des événements `Event/Domain/*` après le flush. `LedgerSmsListener` crée un `SmsMessage` (texte de `SmsTemplateBuilder`) puis envoie `SmsMessageCommand(uuid)` sur Messenger. `SendSmsHandler` envoie le SMS via `SmsSenderInterface` (seule implémentation : `FakeSmsSender`). L'écriture portée par l'événement dépend du cas :
- `LedgerReversedEvent` : l'écriture **annulée** ;
- `LedgerCorrectedEvent` : l'écriture **d'origine**, et la nouvelle est `getCorrections()->last()` ;
- `LedgerCorrectionUndoneEvent` : l'écriture **rétablie**.

**Relances** : `SmsReminderRule` (par boutique) → `SmsReminderCycle` (par client et règle) → `SmsMessage`, gérés par `SmsReminderManager`, `SmsReminderProcessor` et `SmsReminderDispatcher`. Aucune commande ni tâche planifiée ne les déclenche encore.

## Règles à respecter

Règles métier complètes et numérotées : `docs/business/rules.md`.

**Sécurité et cloisonnement par boutique**
- Toute méthode de service qui reçoit un UUID venant de l'API reçoit aussi la `Shop` (`ApiController::getShop()`) et charge la donnée avec un filtre par boutique (`getCustomerByUuidAndShop()`, `getLedgerByUuidAndShop()`…). Une donnée d'une autre boutique doit renvoyer **404**.
- Ne jamais réintroduire de chargement par UUID seul pour une donnée venant de l'API. `GetLedgerService::getLedgerByUuid()` ne sert qu'à relire en interne une écriture que le service vient de créer.
- Pour tout nouvel endpoint, ajouter un test fonctionnel qui vérifie le 404 pour une autre boutique.

**Grand livre**
- Ne jamais modifier le montant d'une écriture enregistrée : annuler, puis créer une nouvelle écriture ([ADR 0001](docs/adr/0001-immutable-ledger.md)).
- Toute **écriture active** (ni annulée, ni écriture d'annulation) peut être annulée ou corrigée, quelle que soit sa position ([ADR 0005](docs/adr/0005-any-active-entry-editable.md), qui remplace l'ADR 0003). Les contrôles passent par `canBeReversed()` / `canCorrect()` de l'entité, et la timeline les reprend : tout nouveau service qui modifie une écriture doit les appeler.
- Vérifier les règles **avant** toute modification de l'entité, pour ne jamais laisser une écriture à moitié modifiée quand une exception est levée.
- Le montant d'une correction ne se corrige pas (`canCorrect()`). Une écriture annulée ne se modifie pas.
- Une écriture créée par une correction ou une annulation de correction reprend la **date de l'écriture d'origine**, jamais la date du jour.
- Les calculs sur les écritures ignorent les écritures annulées **et** leurs écritures d'annulation (`originalEntry IS NULL`, `reversal IS NULL`), pour rester cohérents avec `getBalance()`.
- Les refus métier sont des exceptions dédiées dans `Exception/Domain/Ledger/` avec `getHttpStatus()` : 409 pour un conflit d'état, 404 pour une donnée introuvable, 422 pour une saisie invalide.

**SMS**
- **Un seul SMS par opération.** Les écritures créées en interne par un service appellent `CreateDebtService` / `CreatePaymentService` avec `$isPureDebt` / `$isPurePayment` à `false`, sinon le client reçoit un SMS « dette ajoutée » en plus. Seuls les contrôleurs passent `true`.
- Aucun SMS sans numéro de téléphone, et aucun SMS pour une modification de la description ou de la date seule.
- Un SMS est toujours enregistré en base avant d'être envoyé sur Messenger. Les relances utilisent une clé d'idempotence (`reminder:<cycle>:<occurrence>`).

**Dates**
- Tout est en **UTC** (`Kernel::boot()`, bootstrap de test). Les dates du mobile passent par `DateFormatter::fromApi()`, et les dates renvoyées par `DateFormatter::toApi()`.
- Date d'une opération : `occurredAt ?? createdAt`. Ne jamais utiliser `updatedAt`, qui change à chaque modification.

**Performances Doctrine**
- `LedgerEntry::getReversal()` est le côté inverse d'une relation un-à-un : Doctrine le charge avec une requête par écriture. Dans une liste, le charger par jointure (`leftJoin` + `addSelect`) ou filtrer en SQL.
- Pour un calcul sur beaucoup d'écritures, lire des valeurs brutes (`getScalarResult()`) plutôt que des entités.

**Divers**
- `TaskExecutor` n'exécute la tâche que si `APP_ENABLE_TASK_EXECUTOR=1` (valeur de `.env`). Sinon `execute()` renvoie `null`, et les services qui attendent un résultat (par exemple `CustomerService::update()`) plantent.
- Ne pas modifier ni commiter `http/http-client.env.json` : il contient la configuration locale de l'utilisateur.

## Tests

- Arborescence : `tests/` reflète `src/` (`Repository`, `Manager`, `MessageHandler`, `EventListener`, `Service`…), avec en plus `Functional/` (API HTTP, base `AuthenticatedApiTestCase` qui génère un JWT) et `Integration/`.
- Données : factories Zenstruck Foundry dans `tests/Factory`, en plus des fixtures `src/DataFixtures` chargées au bootstrap.
- Tests sur base réelle : `KernelTestCase` dans une transaction annulée dans `tearDown()` (exemple : `tests/Repository/LedgerEntryRepositoryTest.php`), ou `wrapInRollback()` dans les tests fonctionnels.
- SMS en test : le transport `messenger.transport.async` est en mémoire (`InMemoryTransport`). On lit les messages avec `->get()` et on vide la file avec `->reset()` (exemple : `tests/EventListener/Domain/LedgerSmsListenerTest.php`).
- Services : les récupérer dans le conteneur par leur **interface**. Pour une classe concrète privée, la déclarer `public: true` dans `config/services_test.yaml`. Les simulations (mocks) portent sur les interfaces, les classes `final` ne pouvant pas être simulées.
- Pour une correction de bug, vérifier que le nouveau test **échoue sans la correction**, par exemple en mettant temporairement le fichier corrigé de côté avec `git stash push -- <fichier>`, puis `git stash pop`.
- `make test-orphan-tests` exige que chaque `*Test.php` déclare une classe et au moins une méthode `test*` ou `#[Test]`. `make test-lost-dev-code` refuse `dump`, `var_dump` et `die` dans `src` et `tests`.

## Commits

- **Proposer la liste des commits** à chaque proposition de code, avant de commiter. Pour chaque commit, donner le titre, la description et les fichiers concernés. Attendre l'accord de l'utilisateur avant de lancer `git commit`.
- **Titre et description obligatoires** : chaque commit a un titre court à l'impératif (en anglais, environ 70 caractères au plus) et, après une ligne vide, une description qui explique le pourquoi et le quoi, avec une puce par changement notable.
- **Pas de ligne `Co-Authored-By`** ni d'autre mention d'attribution dans les commits et les descriptions de PR : l'auteur est l'utilisateur.
- Un commit par sujet cohérent : par exemple, une correction de sécurité et une documentation ne vont pas dans le même commit.
- Ne jamais réécrire l'historique (`--amend`, rebase, squash) ni pousser sans demande explicite.

## Avant de terminer une tâche

1. `php-cs-fixer` (dry-run sur tout le projet) : rien à corriger.
2. `bin/console lint:container` : OK.
3. PHPUnit complet : tout passe.
4. `docs/` à jour si une règle métier ou un comportement de l'API a changé (y compris `docs/api/openapi.yaml` pour tout endpoint, champ ou code d'erreur), et ADR ajouté pour toute décision structurante.
5. Signaler tout changement visible par l'application mobile : nouveau champ, nouveau code d'erreur, libellé modifié.
