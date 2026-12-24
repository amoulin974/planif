# Itérations

## Itération 1 : lister et planifier un module

Objectif (analyse) : valider l'écran le plus important de la planif, la liste des modules et l'écran d'un module (entête et grille, saisie à plusieurs), sur des données de démonstration. La création des modules n'en fait pas partie : modules, promotions et découpages viennent des données de démonstration.

Actions : 3.1.1, 3.1.3, 3.4.1 à 3.4.7, 3.5.1 à 3.5.8, 3.5.10, 3.6.1, 3.6.2. Cas : UC-34, UC-21 (sans la création), UC-4.

| Étape | État |
|---|---|
| Squelette, modèle de données, données de démonstration, connexion de démonstration | fait |
| Liste des modules : filtres, « Mes modules », tri, regroupement, filtres retrouvés à la connexion (3.1.1, 3.1.3) | fait (21/12/2026) ; colonne des alertes avec l'étape des contrôles |
| Écran d'un module : entête (identité, promotions, types et découpages, enseignants), modifiable, avec confirmation des retraits et annulation | fait (21/12/2026) |
| Grille : saisie case par case avec version, détail, sélection multiple, clic droit, copier-coller, groupes, semaines grisées et « Déplacer vers… » | fait (21/12/2026) |
| Contrôles : totaux, maquette par élément et par module, séances par groupe, charge de la promotion, alertes | fait (21/12/2026) ; colonne des alertes de la liste des modules à faire |
| Saisie à plusieurs : rafraîchissement toutes les 5 s, présence et case de chacun, conflit sur une case, coupure de connexion | fait (21/12/2026) |
| Entête en onglets (Quoi, Qui étudie, Comment, Avec qui) et un seul ascenseur, celui de la grille, repris du wireframe | fait (21/12/2026) |
| Colonnes « Autonomie » (ex-« Sans enseignant », 3.5.3) et « À pourvoir » (enseignant à trouver, bloque l'export, « Attribuer… », 3.5.11, avancée de l'itération 2) | fait (22/12/2026) |
| Menu principal (décidé le 22/12/2026) : barre de 44 px construite selon les droits (MenuPrincipal ; seules les entrées dont l'écran existe), volets, page courante, lien d'évitement, bouton « Menu » en fenêtre étroite ; écran d'un module : barre sur fond clair et fil « Modules › R3.01 » ; charte mise à jour | fait (22/12/2026) ; « responsable » = administrateur en attendant le modèle des droits (0.3.1) |
| Hors itération 1 : « Modifié depuis l'export » (export Hyperplanning), Historique, page d'une promotion (lien depuis les découpages) | — |

## Itération 2 : se connecter et recevoir ses droits

Objectif (analyse) : les droits donnés et calculés, la fiche des droits d'une personne, le message « pas encore accès », le menu principal, la connexion par le CAS. Actions : 0.1.1 à 0.1.3, 0.2.2, 0.2.7, 0.3.1, 0.3.2, 0.3.6, 0.3.8, 1.2.8, 3.5.9, 3.5.11. Cas : UC-1, UC-10.

| Étape | État |
|---|---|
| Droits donnés (affectations) et service unique de vérification ; liste et écran d'un module selon les droits ; promotion fermée : seuls les enseignants passent en lecture seule ; menu selon les droits | fait (22/12/2026) |
| Message « Vous n'avez pas encore accès » (0.1.2), avec les responsables de département | fait (22/12/2026) |
| Fiche des droits d'une personne (UC-1) et liste des personnes « Gérer les droits » | fait (22/12/2026) ; la liste est une version simple, en attendant sa maquette |
| Connexion : compte local (identifiant, mot de passe, commande app:compte-local) ; CAS prévu mais désactivé, injoignable depuis o2switch (décision du 22/12/2026) | fait (22/12/2026) |
| Connexion par le CAS (0.1.1), journal des connexions | à faire sur le serveur de l'IUT |
| Tableau de bord des problèmes à gérer (0.2.7), historique (3.5.9) | à faire, après leurs maquettes |

## Itération 3 : configurer et reprendre les données

Objectif (analyse) : gérer ce qui entoure les modules, et reprendre les données de la v1. Plan accepté le 24/12/2026 : un lot à la fois, déployé et essayé avant le suivant.

| Lot | Contenu | État |
|---|---|---|
| 1. Formations | arbre de l'organisation, composantes, départements, formations (UC-13, UC-14 ; 1.1.1 à 1.1.3, 1.1.6) ; journal des modifications | fait (24/12/2026) |
| 2. Maquette | étapes, UE, modules, coefficients, heures et partage, à plusieurs (UC-33, UC-20) ; l'écran d'un module suit les heures de l'étape | fait (24/12/2026) |
| 3. Excel | import et génération du fichier de l'université, export et réimport d'une étape (UC-3, 2.1.1, 2.1.11) | fait (24/12/2026) |
| 4. Années et calendrier | ouvrir, prolonger et choisir une année, fériés, volume maximal (UC-30, UC-11, UC-16) ; semaines repérées par leur date | fait (24/12/2026) |
| 5. Promotions | maquette de chaque semestre, création, groupes, semaines, ouvrir et fermer (UC-15) ; semestres dans l'arbre des formations | fait (24/12/2026) |
| 6. Modules | créer les modules d'un semestre, un module, un jumeau ; supprimer (UC-21, 3.3.1) | fait (24/12/2026) |
| 7. Enseignants et référentiels | UC-17, UC-18 ; un département auquel des personnes sont rattachées ne s'archive pas | fait (24/12/2026) |
| 8. Reprise de la v1 | UC-35 | attend les réponses de l'ancien développeur |

Choix techniques (18/12/2026) : Symfony + Twig + JavaScript, MariaDB, dépôt public. Saisie à plusieurs par rafraîchissement régulier dans l'itération 1 ; Mercure plus tard si le serveur de production le permet, sans changer l'écran.

Déploiement (21/12/2026) : sur o2switch (hébergement mutualisé), la saisie à plusieurs reste au rafraîchissement toutes les 5 s. Sur le serveur de l'IUT, où toute image Docker est permise, la cible est Docker Compose (application, MariaDB 11.4, hub Mercure `dunglas/mercure`) : PHP publie chaque enregistrement réussi, Mercure prévient les navigateurs, le rafraîchissement reste en secours. Voir `docs/architecture.md`, « Temps réel avec Mercure ».

Avant les premières données réelles (reprise de la v1, lot 8) : `APP_DEMO=0`, `APP_ENV=prod` et un `APP_SECRET` propre au serveur. En démonstration, n'importe qui entre sous n'importe quel compte, sans mot de passe ; c'est voulu tant que la base ne contient que des données fictives.
