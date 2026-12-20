# Glossaire

| Terme | Définition | Dans le code |
|---|---|---|
| **Boutique** | Commerce qui utilise l'application. Toutes les données sont rattachées à une boutique. | `Shop` |
| **Utilisateur** | Personne qui se connecte pour le compte d'une boutique : gérant ou employé. | `User`, rôles `ROLE_MANAGER`, `ROLE_EMPLOYEE` |
| **Onboarding** | Inscription d'une nouvelle boutique avec son premier gérant. | `OnboardingService` |
| **Client** | Personne qui achète à crédit dans une boutique. Il peut être archivé. | `Customer` (`ACTIVE`, `ARCHIVED`) |
| **Ardoise** / **grand livre** | Ensemble des opérations d'un client. | `LedgerEntry` |
| **Écriture** / **opération** | Ligne du grand livre : une dette ou un paiement. | `LedgerEntry` |
| **Dette** | Montant que le client doit à la boutique (achat à crédit). Augmente le solde. | `LedgerTypeEnum::DEBT` |
| **Paiement** | Montant réglé par le client. Diminue le solde. | `LedgerTypeEnum::PAYMENT` |
| **Solde** | Ce que le client doit encore : total des dettes moins total des paiements, jamais négatif dans l'affichage. | `getBalance()` |
| **Paiement en avance** | Paiement supérieur à ce qui est dû. Il est déduit des dettes suivantes. | `getOldestUnpaidDebtDate()` |
| **Annulation** / **contre-passation** | Neutralisation d'une écriture par une écriture inverse de même montant. L'écriture d'origine reste visible, avec le statut « annulée ». | `reverse()`, `ReverseLedgerEntryService` |
| **Écriture d'annulation** | Écriture technique créée par une annulation. Jamais affichée dans la timeline. | `isReverseEntry()`, `originalEntry` |
| **Correction** | Changement du montant d'une écriture : l'écriture est annulée et remplacée par une nouvelle. | `CorrectLedgerEntryService`, `correctedEntry` |
| **Écriture corrigée** / **remplacée** | Écriture d'origine annulée par une correction. | `getCorrections()` non vide |
| **Annulation de correction** | Retour au montant d'origine : la correction est annulée et l'opération d'origine est rétablie. | `UndoCorrectionService` |
| **Écriture active** | Écriture qui n'est ni annulée ni une écriture d'annulation. Elle peut être annulée ou corrigée, quelle que soit sa position. | `canBeReversed()`, `canCorrect()` |
| **Date de l'opération** | Date à laquelle l'opération a eu lieu, saisie sur le mobile. Elle peut être antérieure à la saisie. | `occurredAt` |
| **Date de saisie** | Date d'enregistrement dans l'application. | `createdAt` |
| **Timeline** | Historique des opérations d'un client affiché dans l'application. | `CustomerLedgerTimelineBuilder` |
| **SMS de notification** | SMS envoyé au client après une opération (dette, paiement, annulation, correction). | `LedgerSmsListener` |
| **Relance** | SMS envoyé automatiquement à un client qui a une dette impayée. | `SmsReminderCycle` |
| **Règle de relance** | Paramètres d'une relance pour une boutique : délai, montants, fréquence, nombre d'envois, message. | `SmsReminderRule` |
| **Cycle de relance** | Relance en cours pour un client et une règle. Il se termine quand le client ne doit plus rien ou que la règle est épuisée. | `SmsReminderCycle` |
| **Date de référence** | Point de départ du délai d'une relance : la date de la plus ancienne dette encore impayée. | `referenceDate` |
| **Plage horaire d'envoi** | Heures pendant lesquelles une boutique accepte l'envoi de relances. | `ShopSmsConfiguration` |
