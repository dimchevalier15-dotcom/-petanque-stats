# US-023 - Palmarès tournoi d'un joueur

## Objectif

Consulter les résultats d'un joueur en tournoi : les siens, ou ceux d'un joueur que l'on affronte.

## Accès

- Tuile « Mon palmarès » sur l'accueil.
- Nom d'un joueur dans la bulle « Composition » d'un tournoi (pas sur la vue publique).
- En tête-à-tête (équipe d'un seul joueur), clic direct sur le nom dans les matchs, le classement et le tableau, sans bulle (pas sur la vue publique).
- Fiche joueur de l'espace coach.

La page est visible par tout utilisateur connecté. Elle ne montre aucune statistique d'exercice.

Quand un match de tournoi est lié à un match suivi que l'utilisateur peut ouvrir, la ligne du match mène à la feuille de ce match. Si le joueur y a des boules de tir ou de point, son taux de réussite sur ce match est affiché. Un autre utilisateur, qui ne peut pas ouvrir le match suivi, voit seulement le score.

## Résultat d'un tournoi

Le résultat porte sur le tournoi entier : seul compte l'endroit où l'équipe en sort. Finir 1er du suisse puis perdre en quart donne « Quart de finale ».

Il n'est donné qu'une fois le tournoi clôturé.

| Situation | Affichage | Compteur |
|---|---|---|
| 1re place | Vainqueur | Victoires et Podiums |
| 2e ou 3e place | 2e ou 3e | Podiums |
| 5e à 8e place d'un tableau à élimination | Quart de finale | Quarts |
| 9e à 16e place d'un tableau à élimination | 8e de finale | 8es |
| Sortie avant la phase finale | Place, derrière les qualifiés | aucun |
| Autre place | Place | aucun |
| Plusieurs poules finales sans phase à élimination | Place dans la poule | aucun |

- Seul le meilleur niveau atteint est compté.
- ABCD : le niveau vient du tableau A. Les autres tableaux ne donnent qu'une place finale.
- Sans petite finale, les deux perdants des demies sont 3es. Avec petite finale, le perdant est 4e, hors podium.
- Équipes sorties au même rang de poules différentes : elles partagent la même place.

## Enregistrement

Chaque tournoi a un niveau : non enregistré, non officiel ou officiel. Officiel et non officiel comptent de la même façon. Non enregistré n'entre dans aucun chiffre et n'apparaît pas dans l'historique, sauf si le filtre « Afficher les tournois non enregistrés » est activé. Ce filtre est désactivé par défaut.

Les nouveaux tournois sont non officiels. Les tournois déjà créés sont non enregistrés. L'administrateur peut changer le niveau à tout moment, y compris après la clôture.

Une petite pastille rappelle le niveau sur chaque tournoi de l'historique.

## Lien vers le tournoi

Chaque tournoi de l'historique propose « Voir le tournoi » aux seuls utilisateurs qui peuvent l'ouvrir : ses administrateurs et ses joueurs.

## Participation

Un joueur lié à un compte peut déclarer, depuis la page du tournoi, qu'il n'a pas joué. Le tournoi sort alors de son palmarès : masqué par défaut, visible avec le filtre « Afficher les tournois où je n'ai pas joué », et toujours hors stats. Le palmarès est le même pour tout le monde. Le joueur peut revenir en arrière. Le tournoi lui-même ne change pas.

Cela vaut pour les tournois par équipes comme pour la mêlée et la supermêlée. Par défaut, la participation compte.

## Supermêlée

Elle apparaît dans l'historique avec la mention « Hors stats » et n'entre dans aucun chiffre.

## Exploits

Un onglet à part, chargé seulement à l'ouverture, sur les mêmes filtres et hors supermêlée. Dans l'ordre : la série en cours et les 10 derniers matchs, les trophées avec leur progression, le duel des fannys, les fins de partie serrées, les scores, les phases finales et la régularité. Seuls les tournois terminés comptent comme « sans défaite ». Le face-à-face reste dans l'onglet Joueurs.

## Chiffres

- Les matchs terminés d'un tournoi en cours comptent déjà dans le bilan.
- Les exemptions et les matchs fictifs sont exclus.
- Les filtres (saison, type d'équipe) s'appliquent à tous les chiffres.
- Face à face : matchs joués contre le joueur connecté, et avec lui.
- Partenaires habituels : les trois plus fréquents, hors mêlée et supermêlée (équipes tirées au sort).

## Technique

`GET /api/players/{id}/tournament-record`, en lecture seule. Tout est calculé à la demande, rien n'est stocké. Chaque match peut porter `statsGameId`, `shootingRate` et `pointingRate` lorsque le lecteur peut ouvrir le match suivi lié.

`GET /api/players/{id}/tournament-record/highlights` calcule les faits de jeu à part, avec les mêmes filtres. Il ne charge ni partenaires, ni classements, ni stats de match suivi, pour rester utilisable quand l'historique sera paginé.

`GET /api/players/{id}/tournament-record/players` charge les interactions de l'onglet Joueurs.

`PUT /api/tournaments/{id}/participation` avec `{ "counted": false }` ou `{ "counted": true }`. Seul le compte lié au joueur inscrit peut l'appeler.
