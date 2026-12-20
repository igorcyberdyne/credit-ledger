# Décisions d'architecture (ADR)

Un ADR (*Architecture Decision Record*) garde la trace d'une décision structurante : le contexte, la décision et ses conséquences. On n'efface pas un ADR. Si une décision change, on en écrit un nouveau, puis on passe l'ancien au statut « Remplacé par ADR XXXX ».

## Index

| # | Titre | Statut | Date |
|---|---|---|---|
| [0001](0001-immutable-ledger.md) | Grand livre immuable | Accepté (documenté a posteriori) | 2026-12-20 |
| [0002](0002-fifo-oldest-unpaid-debt.md) | Relances basées sur la plus ancienne dette impayée | Accepté | 2026-12-20 |
| [0003](0003-only-latest-entry-editable.md) | Seule la dernière écriture active est modifiable | Remplacé par 0005 | 2026-12-20 |
| [0004](0004-service-contracts.md) | Interfaces de services dans `Contracts/` | Accepté | 2026-12-20 |
| [0005](0005-any-active-entry-editable.md) | Toute écriture active est modifiable | Accepté | 2026-12-20 |

## Modèle

Copier ce modèle dans `NNNN-titre-court.md`, avec le numéro suivant :

```markdown
# NNNN. Titre

- **Statut** : Proposé | Accepté | Remplacé par ADR XXXX | Abandonné
- **Date** : AAAA-MM-JJ

## Contexte
Le problème, les contraintes, ce qui oblige à décider.

## Décision
Ce qui a été décidé, formulé simplement.

## Options écartées
Les autres options envisagées et pourquoi elles n'ont pas été retenues.

## Conséquences
Ce que la décision implique : avantages, inconvénients, travail à prévoir.
```
