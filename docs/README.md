# Documentation credit-ledger

API REST de « cahier de crédit » pour commerçants : chaque boutique suit les dettes et les paiements de ses clients, et leur envoie des SMS (confirmations et relances).

## Sommaire

### Architecture
- [Vue d'ensemble](architecture/overview.md) : pile technique, couches, parcours d'une requête, sécurité et multi-boutique.
- [Grand livre](architecture/ledger.md) : écritures, annulations, corrections, solde et timeline.
- [SMS et relances](architecture/sms.md) : événements, Messenger, envoi, cycles de relance.

### Métier
- [Glossaire](business/glossary.md) : vocabulaire du domaine.
- [Règles métier](business/rules.md) : règles appliquées par l'API.

### API
- [Spécification OpenAPI 3.1](api/openapi.yaml) : tous les endpoints, avec les corps de requête, les réponses et les erreurs, vérifiés contre l'API réelle.
  - Dans le navigateur : **http://localhost:8080/api/doc** (Swagger UI, en dev uniquement). Le fichier brut est servi à `/api/doc.yaml`.
  - « Authorize » : coller le `token` renvoyé par `POST /api/login` pour tester les endpoints protégés.
  - `tests/Controller/ApiDocControllerTest.php` échoue si une route de l'API manque dans la spec, ou si la spec décrit une route qui n'existe pas.

### Développement
- [Jeu de données (fixtures)](development/fixtures.md) : boutiques, comptes, profils de clients, grand livre et règles de relance.

### Décisions d'architecture (ADR)
- [Index et modèle](adr/README.md)
- [0001 : Grand livre immuable](adr/0001-immutable-ledger.md)
- [0002 : Relances basées sur la plus ancienne dette impayée](adr/0002-fifo-oldest-unpaid-debt.md)
- [0003 : Seule la dernière écriture active est modifiable](adr/0003-only-latest-entry-editable.md) (remplacé par 0005)
- [0004 : Interfaces de services dans `Contracts/`](adr/0004-service-contracts.md)
- [0005 : Toute écriture active est modifiable](adr/0005-any-active-entry-editable.md)

## Autres ressources
- `http/rest-api.http` : requêtes d'exemple exécutables depuis PhpStorm (client HTTP intégré).
- `CLAUDE.md` : guide destiné à Claude Code (commandes, architecture résumée).

## Contribuer
- Une page par sujet, en Markdown. Les diagrammes sont écrits en [Mermaid](https://mermaid.js.org/) : GitHub les affiche directement, et PhpStorm aussi avec le plugin Mermaid.
- Toute décision structurante fait l'objet d'un ADR (voir [adr/README.md](adr/README.md)).
- Mettre à jour la page concernée dans la même pull request que le changement de code.
