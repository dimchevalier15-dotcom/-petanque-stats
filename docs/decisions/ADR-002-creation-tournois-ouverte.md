# ADR-002 : création de tournois ouverte à tous les comptes

## Contexte

La création de tournois était réservée aux rôles `TOURNAMENT_ORGANIZER` et `MASTER`. La phase actuelle est l'acquisition d'utilisateurs.

## Décision

Tout compte connecté peut créer un tournoi.

La recherche de comptes par début d'e-mail (ajout d'un administrateur) reste réservée à `TOURNAMENT_ORGANIZER` et `MASTER`. Les autres comptes saisissent l'adresse complète.

## Alternatives

Ouvrir aussi la recherche partielle : tout inscrit pourrait alors lister les adresses e-mail des autres comptes.

## Conséquences

Avantages : un organisateur peut démarrer sans demander d'accès.

Inconvénients : aucune limite au nombre de tournois par compte. Les applications Android déjà installées masquent encore le bouton aux comptes ordinaires jusqu'à leur mise à jour.
