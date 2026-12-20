# 0001. Grand livre immuable

- **Statut** : Accepté (documenté a posteriori, la décision est antérieure à cet ADR)
- **Date** : 2026-12-20

## Contexte
Le grand livre sert de preuve entre le commerçant et son client : le client reçoit un SMS à chaque opération, avec son solde. Si un montant pouvait être modifié directement, l'historique ne correspondrait plus aux SMS déjà envoyés, et personne ne pourrait savoir ce qui a été changé, ni quand.

## Décision
Une écriture enregistrée ne change jamais de montant.
- **Annuler** une écriture, c'est créer une **écriture inverse** de même montant et de type opposé, liée à l'originale (`originalEntry` / `reversal`).
- **Corriger** un montant, c'est annuler l'écriture, puis en créer une nouvelle liée à l'originale (`correctedEntry` / `corrections`).
- **Annuler une correction**, c'est annuler la correction, puis rétablir l'opération d'origine dans une nouvelle écriture.

Seules la description et la date d'une écriture peuvent être modifiées sur place.

## Options écartées
- **Modifier le montant sur place** : plus simple, mais l'historique est perdu et ne correspond plus aux SMS envoyés.
- **Supprimer l'écriture** (suppression logique) : l'opération disparaîtrait de la timeline et du calcul du solde, sans trace visible pour le client.

## Conséquences
- L'historique complet reste disponible, et le solde reste la simple somme des écritures (`getBalance()`).
- Le nombre d'écritures augmente : une correction en crée deux.
- Les calculs doivent tenir compte des écritures annulées et de leurs annulations : la timeline les filtre, et `getOldestUnpaidDebtDate()` les ignore.
- Il faut des règles pour éviter les enchaînements incohérents : pas de correction d'une correction, pas d'annulation d'une écriture déjà annulée, et seule la dernière écriture est modifiable ([ADR 0003](0003-only-latest-entry-editable.md)).
