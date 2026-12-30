# US-024 - Jour J du joueur

## Objectif

Un joueur qui arrive sur l'accueil ouvre en un clic le tournoi qu'il joue aujourd'hui, sans chercher dans la liste.

## Accès

Sur l'accueil, un bloc mis en évidence, avec une pastille, n'apparaît que si le joueur a un tournoi à jouer ce jour-là. Un clic ouvre sa page Jour J. S'il en a plusieurs, une page intermédiaire lui fait choisir le tournoi.

Le bloc est visible lorsque :

- le joueur est inscrit et sa participation est encore comptée (`counted`). S'il indique « Je n'ai pas joué », le tournoi disparaît de ses matchs du jour ;
- le tournoi n'est pas terminé ;
- aujourd'hui (Europe/Paris) tombe entre la date de début et la date de fin, bornes comprises ;
- ou, si les deux dates sont vides, le tournoi est en cours.

Un tournoi à venir daté d'aujourd'hui est inclus. Un tournoi en cours dont les dates sont déjà passées est exclu.

## Page Jour J

Elle montre le match en cours, sinon le prochain match à jouer, sinon le dernier match terminé du joueur. Le match s'affiche avec la même carte que la liste du tournoi, en mode non admin : le joueur peut saisir le score, le modifier et terminer son match. Elle indique aussi le terrain, l'état (tirage, à jouer, en cours, terminé, exempt, qualifié d'office), la place au classement, et le face-à-face de ce tournoi contre l'adversaire du moment s'il y a déjà eu un match. Un clic sur la place ouvre le classement du tournoi, et le retour ramène à Jour J. Un lien ouvre la page du tournoi.

En dessous, l'historique des matchs déjà joués dans ce tournoi, y compris les exemptions, dans le même style que le palmarès. Quand un adversaire est connu, une fiche montre ses résultats dans ce tournoi, et les matchs déjà joués contre le joueur connecté, y compris hors de ce tournoi. En mêlée, une fiche par adversaire.

La page se rafraîchit toute seule, comme le tournoi.

## Technique

`GET /api/me/tournament-days` liste les tournois du jour. `GET /api/tournaments/{id}/player-day` renvoie la fiche. Les deux sont en lecture seule.
