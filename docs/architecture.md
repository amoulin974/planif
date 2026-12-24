# Architecture

## Pile

Symfony 7.4 (Twig, Doctrine ORM, Security), MariaDB 11.4, PHP 8.4. JavaScript sans framework pour la grille, comme le wireframe de l'analyse. Docker pour le développement.

## Modèle de données (itération 1)

Correspondance avec le dictionnaire des données de l'analyse :

| Entité | Rôle | Données du dictionnaire |
|---|---|---|
| `Composante`, `Departement`, `Formation`, `Pole` | organisation (1.1.6) ; la composante porte les réglages par défaut | `filtre_mes_modules_par_defaut`, `afficher_salles_par_defaut`, `afficher_remarques_pedagogiques_par_defaut`, `pole_module` |
| `Formation`, `RattachementPasse` | type, codes, rattachement et ceux des années passées (1.1.2, 1.1.6) | `nom_formation`, `type_formation`, `code_diplome`, `code_hyperplanning_formation`, `rattachement_formation` |
| `Modification` | journal des modifications (T1) | `modification_objet`, `modification_valeurs`, `modification_auteur` |
| `Annee` | année universitaire (T2) | `code_annee`, `annee_par_defaut` |
| `Personne` | personne connue par son identifiant CAS | `login_cas`, `courriel_personne`, `date_derniere_connexion` |
| `Promotion`, `SemainePromotion` | promotion d'une année, son parcours et son calendrier (1.2) | `maquette_suivie` (à venir) |
| `Decoupage`, `Groupe` | découpages en groupes d'une promotion et identifiants Hyperplanning (1.2.3) | `nom_decoupage`, `nature_decoupage`, `libelle_groupe`, `effectif_groupe`, `identifiants_hyperplanning_groupe` |
| `ElementMaquette` | élément pédagogique, réduit au code, au nom officiel, aux heures, aux codes Apogée et à sa formation (une promotion compte ses heures sur l'élément de sa formation) | `code_element`, `libelle_element`, `nature_element`, `heures_maquette` |
| `Module`, `ModuleElement` | module, ses trois noms, ses promotions, ses éléments et le code Apogée choisi (3.4.1, 3.4.5) | `nom_usuel_module`, `nom_edt_module`, `code_apogee_element_module`, `formation_porteuse_module`, `couleur_module`, `module_hors_eleves`, `promotions_module` |
| `TypeSeance`, `TypeSeanceDecoupage` | type de séance (type, durée, découpage), salle par défaut, « Réunir les promotions » (3.4.2, 3.4.3, 3.4.6) | `type_seance_module`, `duree_seance_type`, `salle_defaut_type`, `decoupage_type_module`, `reunir_promotions_type`, `promotion_porteuse_type` (saisie dans le module, 21/12/2026), `nombre_groupes_type` (calculé) |
| `TypeSalle` | type de salle demandé à Hyperplanning | `code_hyperplanning_type_salle` |
| `EnseignantModule` | enseignant du module, son rang et ses types assurés ; sans personne : colonne « Autonomie » (3.5.3) ou, avec `a_pourvoir`, colonne « À pourvoir » (3.5.11) (3.4.4) | `enseignants_module`, `types_assures_enseignant` |
| `CaseSeance` | case de la grille : semaine × enseignant × type ; version pour la saisie à plusieurs (3.5.1, T1) | `nombre_seances`, `type_salle_seance`, `evaluation_seance`, `groupes_seance` |
| `SemaineModule` | remarques et ordre des types d'une semaine (3.5.4 à 3.5.6) | `remarque_planification`, `remarque_pedagogique`, `ordre_types_semaine` |
| `Presence` | personne présente sur l'écran d'un module et sa case active, mise à jour à chaque rafraîchissement | — |
| `FiltreListe` | filtres laissés sur une liste, retrouvés à la connexion (3.1.1) | `filtres_liste_par_page` |

Les semaines sont identifiées par la date de leur lundi, sur le serveur comme dans le navigateur (`SemainePromotion::getCle()`) ; « S39 » n'est qu'un affichage, car une année prolongée peut avoir deux fois le même numéro. `Module.versionEntete` numérote les versions de l'entête.

## Connexion

En démonstration (`APP_DEMO=1`), `/connexion` propose les personnes fictives (`ConnexionDemoAuthenticator`). Le CAS de l'université (0.1.1) remplacera cette connexion ; les droits complets (0.3, affectations sur l'arborescence) viendront avec lui.

## Liste des modules

`ListeModules` calcule côté serveur une ligne par module de l'année (noms, promotions et leur état, parcours, nature, pôle, enseignants, heures étudiant planifiées face à la maquette, raison de la lecture seule). La page les reçoit en JSON et les filtre, trie et regroupe dans le navigateur (`public/js/liste-modules.js`). À chaque changement, les filtres sont envoyés à `POST /modules/filtres` et enregistrés par `FiltresListe` (une ligne `FiltreListe` par personne et par page) ; à la connexion suivante, une valeur qui n'existe plus dans l'année est écartée et signalée. À la première visite, « Mes modules » suit le réglage de la composante.

## Écran d'un module (UC-4)

Repris du wireframe de l'analyse (`templates/wireframe/module.html.twig` du dépôt analysePlanif) : même structure HTML, même feuille de style (`public/css/module.css`), même script (`public/js/module.js`), dont la simulation est remplacée par l'enregistrement réel. Toute évolution du wireframe se reporte ici.

- `EtatModule` construit l'état complet en JSON : identité, promotions et candidates, découpages, types, enseignants (« Autonomie » a l'identifiant 0, « À pourvoir » -1), calendrier commun, cases avec leur numéro de version, remarques, charge des autres modules et plafond par semaine, maquette par élément, personnes présentes. La page le reçoit au chargement ; `POST /modules/{id}/etat` le renvoie toutes les 5 secondes (saisies des autres, présence, case active envoyée).
- Le navigateur garde le dernier état confirmé (`base`) et envoie ce qui en diffère, peu après la sortie d'une case : l'entête d'abord (`POST …/entete`, avec sa version ; les types et enseignants créés reçoivent leur identifiant, `correspondances`), puis les cases (`POST …/cases`), puis les semaines (`POST …/semaines`).
- `EnregistrementModule` vérifie tout (NF1) : jeton, droit de modification (`ListeModules::lectureSeule`), case existante, enseignant qui assure le type, semaine où toutes les promotions ont cours (vider reste permis sur une semaine grisée), nombre de 0 à 99,9. Une case dont la version a changé n'est pas écrasée (T1) : le conflit revient avec la valeur enregistrée et son auteur, l'écran propose « Garder la mienne » ou « Prendre la sienne ». Une case vidée est gardée à 0 pour que sa version continue.
- Coupure de connexion : saisie suspendue, saisies non confirmées listées et renvoyées au rafraîchissement suivant qui aboutit.
- Maquette (3.6.1, règle du 21/12/2026) : par élément de maquette et code Apogée, tous les modules de ce code confondus (les alternants, sous un autre code, ne s'additionnent pas aux initiaux) ; un type aux promotions réunies compte sur l'élément de la promotion qui porte, sinon sur l'élément de chaque promotion. Les heures des autres modules viennent du serveur ; celles du module sont recalculées dans le navigateur à chaque saisie.

## Temps réel avec Mercure (cible du serveur de l'IUT, 21/12/2026)

Sur le serveur de l'IUT, la planif tourne avec Docker Compose : le service `app` et `base` du `docker-compose.yml`, plus un hub Mercure (image `dunglas/mercure`) derrière le même domaine en HTTPS (`/.well-known/mercure`). Le serveur PHP reste seul à enregistrer et à vérifier (droits, versions) ; Mercure ne fait que prévenir.

- Après chaque enregistrement réussi (cases, semaines, entête), le serveur publie sur le sujet du module un court message : clés et versions modifiées, auteur. Aucune donnée de séance ne passe par le hub.
- Le navigateur s'abonne au sujet de son module avec un jeton signé par le serveur, propre à la personne et au module, valable quelques minutes. À chaque message, il appelle `rafraichir()` : l'état vient toujours du serveur PHP et passe par `fusionner()`, qui ne change pas.
- La présence (case active) passe par une requête courte au serveur, publiée de la même façon.
- Le rafraîchissement régulier reste en secours, espacé (30 s) quand le hub répond, immédiat à la reconnexion ; sans hub (o2switch), il reste à 5 s.

## Tests et intégration continue

- `tests/` (PHPUnit) : chaque test repart d'une copie de la base SQLite de démonstration (`tests/bootstrap.php`, `AvecDonneesDeDemo`) et appelle l'application comme le navigateur (personne connectée, JSON, jeton). Ils couvrent les droits (NF1), les versions des cases (T1), les refus du serveur, l'entête et la règle de la maquette.
- `tests/e2e/` (pytest + Playwright) : le serveur intégré de PHP sur une base SQLite jetable, remise à zéro avant chaque test ; parcours essentiels de l'écran d'un module, à deux personnes, coupure de connexion comprise. Toute erreur JavaScript fait échouer le test.
- `.github/workflows/verifications.yml` : configuration, migrations et `doctrine:schema:validate` sur MariaDB 11.4, données de démonstration sur MariaDB, PHPUnit, puis Playwright.

## Menu principal

`src/Service/MenuPrincipal.php` décrit toutes les entrées du menu (wireframe `/wireframes/menu` de l'analyse) avec la route de leur écran ; une entrée n'apparaît que si sa route existe et si la personne y a droit, ce qui fait apparaître les écrans des itérations suivantes sans toucher au menu. `src/Twig/MenuExtension.php` fournit `menu_principal()` au gabarit `templates/_menu.html.twig` ; `public/js/menu.js` gère les volets, `public/css/menu.css` la mise en forme. « Responsable » : qui a la modification en planification sur au moins une formation, ou au-dessus (service Droits).

## Droits

- `Affectation` (table `affectation`) : un droit donné à une personne pour une année, dans un domaine (`planification` ou `financier`), en lecture ou en modification, sur un seul nœud : une colonne par niveau (`composante_id`, `departement_id`, `formation_id`, `pole_id`, `module_id`) et une contrainte `CHECK` « une seule renseignée » (modèle tranché le 21/12/2026). Début, fin (retirer un droit clôt l'affectation, qui reste dans l'historique), personne qui l'a donné (jamais soi-même). Un droit financier porte au minimum sur une formation.
- `src/Service/Droits.php`, service unique : les droits descendent l'arborescence (composante › département › formation porteuse › pôle › module), recalculés à chaque requête, sans cache des droits effectifs. Voir un module : un droit donné ou y enseigner ; le modifier : un droit de modification sur le module ou au-dessus ; y enseigner, tant que ses promotions sont ouvertes, ouvre la grille mais pas l'entête (1.2.8, `ListeModules::lectureEntete`) ; une promotion verrouillée fige tout le monde. L'administrateur garde tous les droits (installation, dépannage).
- La liste des modules ne montre que les modules visibles ; l'écran d'un module et ses appels JSON répondent 403 hors des droits.
- `AccesSubscriber` : une personne sans droit ni module pour l'année est renvoyée vers `/pas-encore-acces` (0.1.2), qui liste les responsables de département (`Departement.responsable`, rôle de contact, 0.3.8).

## Modèle de l'itération 3

- **Maquette** : `Maquette` › `Etape` (VET : semestres, parcours, modalité, groupes, voies d'accès) › `Ue`. Un `ElementMaquette` (numéro unique dans la maquette) est suivi par des étapes : `ElementEtape` porte son code Apogée, ses heures et ses groupes dans chacune, `Coefficient` le relie aux UE. `Partage` (élément, étape porteuse, types communs, code commun) : un élément peut en avoir plusieurs, par exemple un pour l'initial et un pour l'alternance ; une étape n'en suit qu'un (`ElementEtape::partage`). Les types communs se saisissent chez l'étape porteuse et se lisent ailleurs par `ElementEtape::getHeure()`. `ElementMaquette::getHeuresPour($codeApogee)` donne les heures comparées sur l'écran d'un module : l'étape qui a ce code, sinon l'étape porteuse du partage de ce code commun, sinon la première.
- **Années** : `Annee` (premier lundi, nombre de semaines, état) ; `AnneeTravail` est la seule source de l'année des écrans : celle choisie pour la session, sinon l'année par défaut. Deux années peuvent se chevaucher (T2).
- **Promotions** : `ChoixMaquette` (maquette d'un semestre pour une année), `Promotion::etape`. `VolumeMaximal` garde la valeur saisie à chaque niveau, `Promotion::volumeMaximal` le résultat de la cascade.
- **Enseignants** : `PersonneAnnee` (statut, décharge, rattachement), `Intervention` (disponible dans une formation), `AvisDepartement`. Une personne sans compte CAS a un `identifiantRh` et ne se connecte pas.
- **Référentiels** : `Statut` et `StatutAnnee`, `TypeEnseignement`, `TypeSalle`, `NombreSalles`, `Pole` ; `desactive` au lieu de supprimer.
- **Statuts** : `php bin/console app:statuts` crée les onze statuts de la v1 pour les années non closes ; se relance sans rien écraser.
- **Clés des nœuds** : `cmp-1`, `dep-2`, `for-3` (`FicheDroits::cle`), `pro-4` pour une promotion.
- **Navigateur** : `public/js/commun.js` (`PL`) porte les outils des écrans de configuration ; `saisie.css` et `iteration3.css` leur mise en page.

## Formations et organisation (UC-13, UC-14)

`Organisation` construit l'état de l'écran `/formations` selon les droits et enregistre : un champ à la fois (`POST /formations/champ`), la création (`/creer`), l'archivage (`/archiver`). Chaque réponse rend l'état à jour ; un refus (`Refus`) porte son statut, le champ en cause et, si besoin, un lien.

- **Rien n'est écrasé (T1)** : le navigateur envoie la valeur qu'il affichait ; si elle a changé, réponse 409 avec la valeur enregistrée et son auteur, et l'écran fait choisir.
- **Années passées** : changer le rattachement d'une formation écrit un `RattachementPasse` pour chaque année antérieure ; `Formation::getDepartementEn($annee)` et `getComposanteEn($annee)` donnent celui d'alors, et `Droits` s'en sert.
- **Journal** : `Modification` (objet, champ, avant, après, auteur, date), avec le nom de l'objet à ce moment-là. L'écran « Historique » (3.5.9) viendra ensuite.
- **Données de démonstration** : `app:donnees-demo` refuse d'effacer une base qui contient d'autres personnes ou des modifications enregistrées, sauf avec `--effacer-les-vraies-donnees`.

## Écrans de configuration (itération 3)

- **Maquette** (UC-33, UC-20) : `EtatMaquette` calcule l'état, les heures équivalent TD, le partage et les contrôles, sans rien écrire ; `EnregistrementMaquette` enregistre une case (`ele-12`, `heures.CM`) ou une action ; `GestionMaquettes` : liste, copie, suppression. `JournalMaquette::transaction()` réunit droits, année close, verrou de la maquette et journal. Le navigateur envoie les versions d'étapes qu'il connaît : seules les étapes changées reviennent, toutes les 5 s.
- **Excel** (UC-3, 2.1.1, 2.1.11) : `Service/Xlsx` lit et écrit les classeurs sans dépendance (tailles bornées, DOCTYPE refusé, aucune formule écrite). `EtatEtape` est la forme commune à la planif, à la copie de l'export et aux fichiers ; `Comparaison` en tire les changements. `FichierUniversite` lit, `Questions` propose, `Rapprochement` relie, `Application` écrit, `GenerationUniversite` génère ; `Sauvegarde` garde les lignes d'avant dans `ImportMaquette::etatAvant` pour annuler en une fois. Le fichier importé n'est pas gardé.
- **Années** (UC-30) : `GestionAnnees` ouvre, prolonge et déplace, sans laisser de semaine hors de toute année. Une année close est en lecture seule pour tous : `Droits` y refuse toute modification, même à l'administrateur. Ouvrir une année n'y copie aucun droit (reconduction, 11.1.2).
- **Calendrier** (UC-11, UC-16) : `JoursFeries` calcule, `JourFerie` ne garde que les corrections ; `Calendrier::volumePour()` donne le volume maximal en cascade.
- **Promotions** (UC-15) : `Promotions` (liste, création, maquette par semestre), `PagePromotion`, `DecoupagesPromotion`, `ChangementMaquette` (rattache les modules à l'élément « copié de »), `VolumePromotion` ; droits et conflits dans `AccesPromotion`. Un refus avec `confirmer` décrit ce qui est touché ; la demande repart avec `confirme=1`. `Annulation` garde en session de quoi annuler ; le navigateur n'a qu'un jeton.
- **Modules** (UC-21) : `CreationModules` crée en une transaction les modules des éléments qui n'en ont pas ; types communs réunis avec leur promotion porteuse ; un élément hors UE donne un module par étape, « hors présence », sans type s'il n'a pas d'heures CM, TD ou TP. `SuppressionModule` retire le module et ce qui en dépend (3.3.1).
- **Enseignants** (UC-17) : une personne est dans une formation par son `Intervention` ou par un module ; aucun droit n'en vient. `AvisDepartement` est écrit quand le changement vient d'une autre formation que le département de rattachement.
- **Référentiels** (UC-18) : clés `sta-1`, `typ-CM`, `sal-3`, `pol-4` ; utilisé, un élément se désactive ; jamais utilisé, il se supprime.
- **Une écriture à la fois** : `VerrouEcriture` prend un verrou MariaDB (`GET_LOCK`) avant chaque action qui écrit, et le rend avec la réponse ; comparer puis écrire (T1) n'a donc pas de faille entre deux personnes. `tests/concurrence.py` le vérifie sur MariaDB.
- **En-têtes de sécurité** : `EntetesSecurite` (CSP : aucun script en ligne ni d'un autre site).
- **Données RH** : motif de décharge et identifiant RH ne partent qu'au département de rattachement (`Enseignants::voitDonneesRh`).
- `EnregistrementJson` : trait des contrôleurs JSON (jeton, `Refus`).

## Connexion

Page `/connexion`, trois façons de se connecter :
- **CAS de l'université** (0.1.1) : prévu, désactivé (`APP_CAS=0`) tant que le CAS n'est pas joignable depuis l'hébergement ; `/connexion/cas` l'explique et renvoie vers la connexion.
- **Compte local** : identifiant et mot de passe (`ConnexionLocaleAuthenticator`) ; seule l'empreinte du mot de passe est enregistrée (`personne.mot_de_passe`, hachage « auto » de Symfony) ; même message pour un identifiant inconnu et un mauvais mot de passe ; 5 essais manqués pour un identifiant depuis une adresse, 30 depuis une adresse ou 50 sur un compte bloquent 15 minutes (pool de cache `cache.connexion`) ; chaque connexion va dans `JournalConnexion` (douze mois). Les comptes se créent sur le serveur : `php bin/console app:compte-local <identifiant>` (demande prénom, nom et courriel pour une nouvelle personne, puis le mot de passe sans l'afficher, 12 caractères au moins) ; `--administrateur` pour la première administratrice ou le premier administrateur, `--retirer` pour fermer le compte local.
- **Démonstration** (`APP_DEMO=1`) : choix d'une personne fictive, sans mot de passe.
