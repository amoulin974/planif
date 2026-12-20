# Architecture

## Pile

Symfony 7.4 (Twig, Doctrine ORM, Security), MariaDB 11.4, PHP 8.4. JavaScript sans framework pour la grille, comme le wireframe de l'analyse. Docker pour le développement.

## Modèle de données (itération 1)

Correspondance avec le dictionnaire des données de l'analyse :

| Entité | Rôle | Données du dictionnaire |
|---|---|---|
| `Composante`, `Departement`, `Formation`, `Pole` | organisation (1.1.6) ; la composante porte les réglages par défaut | `filtre_mes_modules_par_defaut`, `afficher_salles_par_defaut`, `afficher_remarques_pedagogiques_par_defaut`, `pole_module` |
| `Annee` | année universitaire (T2) | `code_annee`, `annee_par_defaut` |
| `Personne` | personne connue par son identifiant CAS | `login_cas`, `courriel_personne`, `date_derniere_connexion` |
| `Promotion`, `SemainePromotion` | promotion d'une année, son parcours et son calendrier (1.2) | `maquette_suivie` (à venir) |
| `Decoupage`, `Groupe` | découpages en groupes d'une promotion et identifiants Hyperplanning (1.2.3) | `nom_decoupage`, `nature_decoupage`, `libelle_groupe`, `effectif_groupe`, `identifiants_hyperplanning_groupe` |
| `ElementMaquette` | élément pédagogique, réduit au code, au nom officiel, aux heures et aux codes Apogée | `code_element`, `libelle_element`, `nature_element`, `heures_maquette` |
| `Module`, `ModuleElement` | module, ses trois noms, ses promotions, ses éléments et le code Apogée choisi (3.4.1, 3.4.5) | `nom_usuel_module`, `nom_edt_module`, `code_apogee_element_module`, `formation_porteuse_module`, `couleur_module`, `module_hors_eleves`, `promotions_module` |
| `TypeSeance`, `TypeSeanceDecoupage` | type de séance (type, durée, découpage), salle par défaut, « Réunir les promotions » (3.4.2, 3.4.3, 3.4.6) | `type_seance_module`, `duree_seance_type`, `salle_defaut_type`, `decoupage_type_module`, `reunir_promotions_type`, `promotion_porteuse_type` (à trancher), `nombre_groupes_type` (calculé) |
| `TypeSalle` | type de salle demandé à Hyperplanning | `code_hyperplanning_type_salle` |
| `EnseignantModule` | enseignant du module, son rang et ses types assurés ; sans personne : « Sans enseignant » (3.4.4, 3.5.3) | `enseignants_module`, `types_assures_enseignant` |
| `CaseSeance` | case de la grille : semaine × enseignant × type ; version pour la saisie à plusieurs (3.5.1, T1) | `nombre_seances`, `type_salle_seance`, `evaluation_seance`, `groupes_seance` |
| `SemaineModule` | remarques et ordre des types d'une semaine (3.5.4 à 3.5.6) | `remarque_planification`, `remarque_pedagogique`, `ordre_types_semaine` |
| `FiltreListe` | filtres laissés sur une liste, retrouvés à la connexion (3.1.1) | `filtres_liste_par_page` |

Les semaines sont identifiées par la date de leur lundi.

## Connexion

En démonstration (`APP_DEMO=1`), `/connexion` propose les personnes fictives (`ConnexionDemoAuthenticator`). Le CAS de l'université (0.1.1) remplacera cette connexion ; les droits complets (0.3, affectations sur l'arborescence) viendront avec lui.

## Liste des modules

`ListeModules` calcule côté serveur une ligne par module de l'année (noms, promotions et leur état, parcours, nature, pôle, enseignants, heures étudiant planifiées face à la maquette, raison de la lecture seule). La page les reçoit en JSON et les filtre, trie et regroupe dans le navigateur (`public/js/liste-modules.js`). À chaque changement, les filtres sont envoyés à `POST /modules/filtres` et enregistrés par `FiltresListe` (une ligne `FiltreListe` par personne et par page) ; à la connexion suivante, une valeur qui n'existe plus dans l'année est écartée et signalée. À la première visite, « Mes modules » suit le réglage de la composante.
