# La planif v2

Planification des enseignements et suivi des services du Département Informatique de l'IUT de Bayonne Pays Basque. Successeur de planifWAMP.

## Démarrer

1. `docker compose up` (PHP 8.4 + Apache, MariaDB 11.4) : le site répond sur http://localhost:8082.
2. `docker compose exec app php bin/console app:donnees-demo --oui` charge des données de démonstration (noms fictifs).
3. Sur la page de connexion, choisir une personne fictive. En production, la connexion passera par le CAS de l'université.

## Itération en cours

Itération 1 : lister et planifier un module (liste des modules, entête et grille d'un module, saisie à plusieurs). Voir `docs/iterations.md`.
