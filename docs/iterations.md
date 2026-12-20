# Itérations

## Itération 1 : lister et planifier un module

Objectif (analyse) : valider l'écran le plus important de la planif, la liste des modules et l'écran d'un module (entête et grille, saisie à plusieurs), sur des données de démonstration. La création des modules n'en fait pas partie : modules, promotions et découpages viennent des données de démonstration.

Actions : 3.1.1, 3.1.3, 3.4.1 à 3.4.7, 3.5.1 à 3.5.8, 3.5.10, 3.6.1, 3.6.2. Cas : UC-34, UC-21 (sans la création), UC-4.

| Étape | État |
|---|---|
| Squelette, modèle de données, données de démonstration, connexion de démonstration | fait |
| Liste des modules : filtres, « Mes modules », tri, regroupement, filtres retrouvés à la connexion (3.1.1, 3.1.3) | fait (21/12/2026) ; colonne des alertes avec l'étape des contrôles |
| Écran d'un module : entête (identité, promotions, types et découpages, enseignants) | à faire (page provisoire en lecture : résumé du module) |
| Grille : saisie case par case avec version, détail, sélection multiple, clic droit, copier-coller, groupes | à faire |
| Contrôles : totaux, maquette, séances par groupe, charge de la promotion, alertes | à faire |
| Saisie à plusieurs : rafraîchissement régulier (5 à 10 s), présence, conflit sur une case | à faire |

Choix techniques (18/12/2026) : Symfony + Twig + JavaScript, MariaDB, dépôt public. Saisie à plusieurs par rafraîchissement régulier dans l'itération 1 ; Mercure plus tard si le serveur de production le permet, sans changer l'écran.
