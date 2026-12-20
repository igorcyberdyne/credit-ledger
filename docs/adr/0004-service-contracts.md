# 0004. Interfaces de services dans `Contracts/`

- **Statut** : Accepté
- **Date** : 2026-12-20

## Contexte
Une partie des services métier avait déjà une interface (`GetLedgerServiceInterface`, `CustomerServiceInterface`, `GetCustomerServiceInterface`), les autres non. Les contrôleurs et les services dépendaient tantôt de l'interface, tantôt de la classe concrète, et les tests simulaient parfois des classes concrètes.

## Décision
Chaque service métier de `Service/Domain/<Contexte>/` suit la même organisation :
- `Contracts/` contient l'interface (`XxxServiceInterface`), qui reprend exactement les méthodes publiques du service ;
- `Impl/` contient l'implémentation `final readonly`, qui implémente cette interface ;
- les contrôleurs, les autres services et les simulations dans les tests dépendent de **l'interface**.

Comme chaque interface n'a qu'une implémentation, Symfony l'injecte automatiquement : aucune configuration n'est nécessaire.

Les classes utilitaires qui ne sont pas des services métier à part entière restent sans interface : `CustomerLedgerTimelineBuilder`, `GetCustomersService`, `LatestLedgerEntryGuard`.

## Options écartées
- **Pas d'interface** : plus simple, mais incohérent avec l'existant, et les services `final` ne peuvent pas être simulés dans les tests.
- **Interfaces seulement là où il y a plusieurs implémentations** : aucune aujourd'hui. Cela aurait voulu dire supprimer les interfaces existantes.

## Conséquences
- Toute nouvelle méthode publique d'un service doit aussi être ajoutée à son interface.
- Un test qui récupère un service dans le conteneur utilise son interface. Pour récupérer une classe concrète privée, il faut la déclarer `public: true` dans `config/services_test.yaml`.
- Remplacer une implémentation (par exemple pour un fournisseur externe) se fait sans toucher aux classes qui l'utilisent.
