# Jeu de données (fixtures)

Les fixtures (`src/DataFixtures`) remplissent la base de dev et la base de test. Elles suivent les règles métier ([rules.md](../business/rules.md)) et construisent le grand livre comme le ferait l'API ([ledger.md](../architecture/ledger.md)).

- Chargement en dev : `bin/console doctrine:fixtures:load` (**vide la base** avant de la remplir).
- En test : rechargées à chaque lancement de PHPUnit (`tests/bootstrap.php`).
- Faker utilise une graine fixe (`BaseFixtures::FAKER_SEED`) : les noms, montants et profils sont identiques d'un chargement à l'autre. Les dates sont calculées à partir du jour du chargement.

## Boutiques et comptes

| Boutique | Type | Ville | SMS | Plage d'envoi |
|---|---|---|---|---|
| Le Balto (bar-tabac) | `BUSINESS` | Paris | activés | 09:00 – 19:00 |
| Chez Nono (épicerie) | `INDIVIDUAL` | Lyon | désactivés | 08:00 – 20:00 |

Devise `EUR`, fuseau `Europe/Paris`. Le mot de passe de chaque compte est son adresse e-mail.

| Compte | Rôle | Boutique |
|---|---|---|
| `manager@balto.fr` | Gérant | Le Balto |
| `manager@nono.fr` | Gérant | Chez Nono |
| `julie@…`, `sarah@…`, `employee@…` (`balto.fr` / `nono.fr`) | Employé | selon le domaine |
| compte système (`SystemUserProvider::USER_SYSTEM_EMAIL`) | Système | Chez Nono |

## Clients

210 clients répartis au hasard entre les deux boutiques :
- `customer.1` à `customer.110` : actifs, avec téléphone (les 10 premiers ont des noms fixes : Mohamed Ben Ali, Karim Bouzid, Fatou Diallo…) ;
- `customer.111` à `customer.210` : 30 % sans téléphone (aucun SMS), 5 % archivés.

## Grand livre

Chaque client suit un profil, qui détermine son historique :

| Profil | Part | Historique | Solde |
|---|---|---|---|
| Nouveau | 5 % | aucune opération | 0 |
| À jour | 20 % (et tous les archivés) | dettes et paiements il y a 2 à 5 mois, puis solde réglé | 0 |
| Régulier | 35 % | achats tous les 1 à 6 jours jusqu'à aujourd'hui, paiements partiels | positif |
| En retard | 20 % | plus aucune opération depuis 35 à 70 jours | positif, ancien |
| Récent | 20 % | quelques dettes ces derniers jours | positif, récent |

- Produits et prix propres à chaque boutique : petites consommations au Balto (café, formule midi…), courses plus importantes Chez Nono.
- Paiements : jamais plus que le solde ; espèces surtout, puis CB, virement, chèque, mobile.
- Les opérations ont une date (`occurredAt`) aux heures d'ouverture, et sont saisies dans l'ordre chronologique : la timeline (ordre de saisie) suit donc l'ordre des dates.
- Auteur (`createdBy`) : un utilisateur de la boutique pour la saisie courante, le gérant pour les annulations et les corrections.

Cas particuliers générés, pour la timeline et les calculs :
- **dette annulée** (erreur de saisie, environ 5 % des dettes) ;
- **montant corrigé** (environ 5 %) : annulation, puis correction à la date d'origine ;
- **correction annulée** (environ 2 %) : le lendemain, la correction est annulée et l'opération d'origine rétablie ;
- **chèque refusé** : un chèque sur trois est annulé trois jours après.

## Règles de relance

| Boutique | Règle | Active | Délai | Solde | Fréquence |
|---|---|---|---|---|---|
| Le Balto | Rappel amical | oui | J+7 | ≥ 5 € | une fois |
| Le Balto | Relance hebdomadaire | oui | J+14 | ≥ 20 € | tous les 7 jours, 4 SMS au plus |
| Le Balto | Dernier rappel | oui | J+45 | ≥ 50 € | une fois |
| Le Balto | Rappel petits montants | **non** | J+3 | ≤ 5 € | une fois |
| Chez Nono | Relance mensuelle | oui | J+30 | 10 € – 300 € | tous les 30 jours, sans limite |
| Chez Nono | Gros montant | oui | J+3 | > 300 € | une fois |

Le délai part de la plus ancienne dette impayée ([ADR 0002](../adr/0002-fifo-oldest-unpaid-debt.md)). Les règles Chez Nono ne s'appliquent pas tant que les SMS de la boutique sont désactivés.

Les fixtures ne créent ni cycle de relance ni SMS : ce sont des données de fonctionnement, créées par `SmsReminderManager` à partir des règles.
