# 0002. Relances basées sur la plus ancienne dette impayée

- **Statut** : Accepté
- **Date** : 2026-12-20

## Contexte
Une règle de relance envoie un SMS « X jours après » une date de référence. Il faut décider quelle date utiliser pour un client qui a plusieurs dettes et des paiements partiels.

L'implémentation précédente (`getCurrentDebtCycleReferenceDate()`) retournait en pratique la date de la **dernière** dette. Elle posait plusieurs problèmes :
- chaque nouvel achat à crédit repoussait les relances : un client qui achète régulièrement n'était jamais relancé ;
- corriger une dette lui donnait la date du jour ;
- toutes les dettes du client étaient chargées, avec une requête de plus par écriture.

## Décision
La date de référence est celle de la **plus ancienne dette encore impayée** (`LedgerEntryRepository::getOldestUnpaidDebtDate()`) :
- les écritures sont parcourues dans l'ordre de leur date (`occurredAt`, sinon `createdAt`, puis `id`) ;
- chaque paiement rembourse d'abord les dettes les plus anciennes (FIFO) ;
- un paiement en avance est déduit des dettes suivantes ;
- les écritures annulées et leurs annulations sont ignorées, ce qui reste cohérent avec `getBalance()` ;
- une seule requête, sans charger les entités Doctrine.

En complément, une correction et une annulation de correction **conservent la date de l'écriture d'origine**.

## Options écartées
- **Date de la dernière dette** : chaque nouvel achat repousse les relances (voir le contexte).
- **Début de la période d'impayé** (le solde passe au-dessus de 0, puis redémarre quand il revient à 0) : juste dans les cas simples, mais pas avec des paiements partiels. Par exemple, avec une dette de 100 € en janvier, une dette de 50 € en mars et un paiement de 100 € en avril, cette option relance pour janvier alors que cette dette est réglée.

## Conséquences
- Dans l'exemple ci-dessus, la relance part de **mars**.
- La date est calculée en mémoire à partir des écritures d'un seul client, ce qui reste léger.
- Un cycle de relance déjà actif garde ses dates : la nouvelle date de référence ne sert qu'aux cycles créés ensuite.
- Couvert par `tests/Repository/LedgerEntryRepositoryTest.php` (12 cas, base réelle).
