# 0003. Seule la dernière écriture active est modifiable

- **Statut** : Remplacé par l'[ADR 0005](0005-any-active-entry-editable.md) (règle provisoire, abandonnée)
- **Date** : 2026-12-20

## Contexte
Avec un grand livre immuable ([ADR 0001](0001-immutable-ledger.md)), annuler ou corriger une écriture ancienne crée de nouvelles écritures au milieu d'un historique déjà suivi par d'autres opérations. Le solde affiché dans les SMS précédents et la compréhension de l'historique deviennent difficiles à suivre.

La timeline contenait déjà une tentative de règle « seule la dernière écriture est modifiable », mais elle n'était pas appliquée. Elle ne regardait que la première ligne de la page affichée, et l'API acceptait de modifier n'importe quelle écriture.

## Décision
Seule la **dernière écriture active** d'un client peut être annulée ou corrigée, y compris pour une simple modification de la description ou de la date.
- **Dernière écriture active** : l'écriture saisie le plus récemment qui n'est ni annulée ni une écriture d'annulation (`LedgerEntryRepository::findLatestActiveEntry()`).
- **Dans l'API** : `LatestLedgerEntryGuard` est appelé par `ReverseLedgerEntryService`, `UndoCorrectionService` et `CorrectLedgerEntryService`. En cas de refus, `LedgerEntryNotLatestException` renvoie une erreur **409**.
- **Dans la timeline** : seule cette écriture a `canReverse`, `canCorrect` ou `canCorrectAmount` à vrai, quelle que soit la page affichée.

## Options écartées
- **Dernière écriture *affichée*** (même si elle est annulée) : annuler la dernière écriture aurait bloqué tout le compte, car l'écriture annulée n'est plus modifiable et aucune autre ne le serait devenue.
- **Contrôle seulement dans la timeline** : l'API resterait permissive pour tout appel direct.

## Conséquences
- Une fois la dernière écriture annulée, la précédente devient modifiable : on peut « remonter » l'historique en annulant les écritures une par une.
- Changement de comportement de l'API : modifier une ancienne écriture renvoie maintenant une erreur 409.
- Le contrôle et la modification ne sont pas verrouillés ensemble : deux opérations simultanées sur le même client pourraient toutes deux passer. Si besoin, verrouiller le client en base (`SELECT … FOR UPDATE`) au début de la transaction.
- Règle provisoire : la lever demandera de revoir l'affichage de la timeline et les SMS envoyés lors d'une modification d'une écriture ancienne.
