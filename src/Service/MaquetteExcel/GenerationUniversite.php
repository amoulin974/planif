<?php

namespace App\Service\MaquetteExcel;

use App\Entity\Annee;
use App\Entity\ElementEtape;
use App\Entity\Etape;
use App\Entity\Maquette;
use App\Entity\Ue;
use App\Service\EtatMaquette;
use App\Service\Xlsx\EcritureClasseur;
use App\Service\Xlsx\FeuilleAEcrire;

/**
 * Fichier demandé par l'université (2.1.11) : un classeur neuf, aux mêmes onglets, titres et positions que son modèle, sans formule ni macro.
 * Un module est répété dans chaque UE où il compte, ses heures sur une seule ligne ; l'étape qui ne porte pas reçoit 0 groupe
 * pour les types communs et le commentaire « CM porté par… ».
 */
class GenerationUniversite
{
    private const HETD = ['CM' => 1.5, 'TD' => 1.0, 'TP' => 1.0];
    private const HEURES = ['CM' => 'AI', 'TD' => 'AJ', 'TP' => 'AK'];
    private const GROUPES = ['CM' => 'AL', 'TD' => 'AM', 'TP' => 'AN'];
    /** Largeur et colonnes masquées du modèle ; les groupes de colonnes K à Z ne servent pas ici, sauf le code commun (N) */
    private const LARGEURS = ['A' => 2.3, 'B' => 14.3, 'C' => 38.4, 'D' => 11.9, 'E' => 15.6, 'F' => -5.7, 'G' => -5.7, 'H' => 36.3, 'I' => 11.9, 'J' => 15.6, 'K' => -5.7, 'L' => -5.7, 'M' => -36.3, 'N' => 11.9, 'O' => -15.6, 'P' => -5.7, 'Q' => -5.7,
        'R' => -26.1, 'S' => -11.9, 'T' => -15.6, 'U' => -5.7, 'V' => -5.7, 'W' => -27.7, 'X' => -11.9, 'Y' => -14.3, 'Z' => -5.7, 'AA' => -5.7, 'AB' => 16.3, 'AC' => 16.3, 'AD' => 8, 'AE' => 8, 'AF' => 14.4, 'AG' => 8, 'AH' => 14.4, 'AI' => 10.3, 'AJ' => 10.3, 'AK' => 10.3,
        'AL' => 4.3, 'AM' => 4.3, 'AN' => 4.3, 'AO' => 10.9, 'AP' => 10.9, 'AQ' => 29, 'AR' => 5.4, 'AS' => 5.7, 'AT' => 5.4, 'AU' => 5.7, 'BP' => 22.9, 'BQ' => 22.9, 'BR' => 30, 'BS' => 30];
    private const TITRES = [
        8 => ['B' => 'Semestre', 'C' => 'COMPÉTENCES', 'D' => 'code APOGEE', 'E' => 'Obligatoire ou optionnel', 'F' => 'Si option :', 'H' => 'CONTENUS DES ENSEIGNEMENTS - EC (Eléments Constitutifs)', 'I' => 'code APOGEE', 'J' => 'Obligatoire ou optionnel', 'K' => 'Si option :',
            'M' => 'CONTENUS DES ENSEIGNEMENTS - EC (Eléments Constitutifs)', 'N' => 'code APOGEE', 'O' => 'Obligatoire ou optionnel', 'P' => 'Si option :', 'R' => 'CONTENUS DES ENSEIGNEMENTS - EC (Eléments Constitutifs)', 'S' => 'code APOGEE', 'T' => 'Obligatoire ou optionnel', 'U' => 'Si option :',
            'W' => 'CONTENUS DES ENSEIGNEMENTS - EC (Eléments Constitutifs)', 'X' => 'code APOGEE', 'Y' => 'Obligatoire ou optionnel', 'Z' => 'Si option :', 'AB' => 'Type d\'enseignement', 'AC' => 'Conférencier ou convention', 'AD' => 'Ens. TEDS ?', 'AE' => 'Section CNU', 'AF' => 'Libellé section CNU',
            'AG' => 'Section CNU secondaire', 'AH' => 'Libellé section CNU secondaire', 'AI' => 'Volumes horaires', 'AL' => 'Nbre de groupes', 'AO' => 'Mutualisations', 'AR' => 'ECTS', 'AV' => 'MCCC', 'BP' => 'Responsable de l\'UE/EC', 'BQ' => 'Intervenant(s)', 'BR' => 'Commentaire 1', 'BS' => 'Commentaire 2',
            'BU' => 'Compétence ou bloc 1', 'BV' => 'Compétence ou bloc 2', 'BW' => 'Compétence ou bloc 3', 'BX' => 'Compétence ou bloc 4', 'BY' => 'Compétence ou bloc 5', 'BZ' => 'Compétence ou bloc 6', 'CA' => 'Compétence ou bloc 7', 'CB' => 'Compétence ou bloc 8', 'CC' => 'Compétence ou bloc 9'],
        9 => ['F' => 'Min.', 'G' => 'Max.', 'K' => 'Min.', 'L' => 'Max.', 'P' => 'Min.', 'Q' => 'Max.', 'U' => 'Min.', 'V' => 'Max.', 'Z' => 'Min.', 'AA' => 'Max.', 'AI' => 'CM', 'AJ' => 'TD', 'AK' => 'TP', 'AO' => 'Enseign. mutualisé', 'AP' => 'Enseign. porté', 'AQ' => 'Formation portant l\'élément',
            'AR' => 'EC', 'AT' => 'UE', 'AV' => 'Session 1', 'BI' => 'Session 2'],
        10 => ['AL' => 'CM', 'AM' => 'TD', 'AN' => 'TP', 'AR' => 'ECTS', 'AS' => 'COEF', 'AT' => 'ECTS', 'AU' => 'COEF', 'AV' => 'CC intégral', 'BI' => 'Examen terminal'],
        11 => ['AV' => 'Contrôle Continu', 'AW' => 'Dossier', 'AX' => 'Ecrit', 'AY' => 'Oral', 'AZ' => 'Rapport', 'BA' => 'Soutenance', 'BB' => 'Travaux Pratiques', 'BC' => 'Dossier', 'BD' => 'Ecrit', 'BE' => 'Oral', 'BF' => 'Rapport', 'BG' => 'Soutenance', 'BH' => 'Travaux Pratiques',
            'BI' => 'Dossier', 'BJ' => 'Ecrit', 'BK' => 'Oral', 'BL' => 'Rapport', 'BM' => 'Soutenance', 'BN' => 'Travaux Pratiques'],
    ];

    /** @param EtatMaquette|null $etatMaquette contrôles de l'écran de saisie ; absent tant que cet écran n'est pas installé */
    public function __construct(private readonly ?EtatMaquette $etatMaquette = null)
    {
    }

    /**
     * Ce qui reste à régler, par étape. SEUL point de contact avec les contrôles de l'écran de saisie (EtatMaquette::controles).
     * Le fichier est définitif s'il ne reste rien à corriger (bloquant) ni à remplir (remplir) ; « attention » n'empêche rien.
     *
     * @return list<array{etape: int, etapeNom: string, semestre: int, niveau: string, texte: string}>
     */
    public function controles(Maquette $m): array
    {
        $l = null !== $this->etatMaquette && method_exists($this->etatMaquette, 'controles') ? $this->etatMaquette->controles($m) : $this->controlesMinimaux($m);

        return array_values(array_filter($l, fn ($c) => !$this->porteParSeconde($m, $c['cle'] ?? '')));
    }

    /**
     * La planif garde une seule étape qui porte par module. Une seconde (l'alternance à côté de l'initial) se dit avec 0 groupe et le
     * commentaire « CM porté par… » : ni un oubli de groupe, ni un partage à décider.
     */
    private function porteParSeconde(Maquette $m, string $cle): bool
    {
        if (!preg_match('/^ele-(\d+):(partage|groupes\.(CM|TD|TP))$/', $cle, $x)) {
            return false;
        }
        foreach ($m->getElements() as $el) {
            $ligne = $el->getEtapes()->findFirst(static fn ($i, ElementEtape $y) => $y->getId() === (int) $x[1]);
            if ($ligne && 'partage' !== $x[2]) {
                return \in_array($x[3], self::ditPorteAilleurs($ligne)[0] ?? [], true);
            }
            if ($ligne) {
                return $el->getEtapes()->exists(static fn ($i, ElementEtape $y) => $y->getEtape()->getModalite() === $ligne->getEtape()->getModalite() && self::ditPorteAilleurs($y));
            }
        }

        return false;
    }

    /** @return array{0: list<string>, 1: string, 2: string}|null */
    private static function ditPorteAilleurs(ElementEtape $x): ?array
    {
        $r = FichierUniversite::commentairePorte(explode(' ; ', (string) $x->getCommentaire())[0]);

        return $r && 'porte' === $r[1] ? $r : null;
    }

    /** Le strict nécessaire (2.1.11) : ECTS, coefficients, codes, sections CNU, heures et groupes. */
    private function controlesMinimaux(Maquette $m): array
    {
        $r = [];
        foreach ($m->getEtapes() as $e) {
            foreach ($e->getSemestres() as $s) {
                $add = static function (string $niveau, string $texte, string $cle = '') use (&$r, $e, $s): void {
                    $r[] = ['etape' => $e->getId(), 'etapeNom' => $e->getLibelle(), 'semestre' => $s, 'niveau' => $niveau, 'texte' => $texte, 'cle' => $cle];
                };
                $ues = $e->getUes()->filter(static fn (Ue $u) => $u->getSemestre() === $s)->getValues();
                $modules = self::lignes($e, $s, false);
                $ects = array_sum(array_map(static fn (Ue $u) => $u->getEcts(), $ues));
                if (abs($ects - 30) > 0.01) {
                    $add($ues ? 'bloquant' : 'remplir', $ues ? 'les ECTS du semestre font ' . Valeur::nbr($ects) . ', pas 30' : 'aucune UE');
                }
                if (!$modules) {
                    $add('remplir', 'aucun module');
                    continue;
                }
                foreach ($ues as $u) {
                    $t = array_sum($u->getCoefficients()->map(static fn ($c) => $c->getValeur())->getValues());
                    if (abs($t - 100) > 0.01) {
                        $add($t ? 'bloquant' : 'remplir', 'UE ' . EtatEtape::nomUe(['libelle' => $u->getLibelle(), 'code' => $u->getCode() ?? '']) . ' : les coefficients font ' . Valeur::nbr($t) . ', pas 100');
                    }
                    if (!$u->getCode()) {
                        $add('remplir', 'code de l\'UE ' . EtatEtape::nomUe(['libelle' => $u->getLibelle(), 'code' => '']));
                    }
                }
                foreach ($modules as $x) {
                    $n = $x->getElement()->getCode() ?: $x->getElement()->getLibelle();
                    if (!$x->getCodeApogee()) {
                        $add('remplir', "code Apogée de $n");
                    }
                    $ici = array_filter(EtatEtape::TYPES, static fn ($t) => $x->getHeure($t) && !$x->portePar($t));
                    if (!$x->getSectionCnu()) {
                        $add($ici ? 'remplir' : 'attention', "section CNU de $n");
                    }
                    if (!array_filter(EtatEtape::TYPES, $x->getHeure(...))) {
                        $add('remplir', "heures de $n");
                    }
                    foreach ($ici as $t) {
                        if (!$x->getGroupe($t)) {
                            $add('bloquant', "$n : " . Valeur::nbr($x->getHeure($t)) . " h de $t sans groupe, comptées pour 0", "ele-{$x->getId()}:groupes.$t");
                        }
                    }
                }
            }
        }

        return $r;
    }

    public static function pret(array $controles): bool
    {
        return !array_filter($controles, static fn ($c) => \in_array($c['niveau'], ['bloquant', 'remplir'], true));
    }

    // ---------- le classeur ----------

    public function ecrire(Maquette $m, Annee $a, array $controles): string
    {
        $brouillon = !self::pret($controles);
        $annee = str_replace('-', '/', $a->getCode());
        $w = new EcritureClasseur();
        $this->accueil($w->ajouter(new FeuilleAEcrire('Accueil')), $m, $annee, $controles, $brouillon);
        $general = $w->ajouter(new FeuilleAEcrire('Général'));
        $onglets = $this->onglets($m);
        $bilan = [];
        foreach ($m->getEtapes() as $i => $e) {
            $bilan[$i] = $this->etape($w->ajouter(new FeuilleAEcrire($onglets[$i])), $e, $annee, $brouillon);
        }
        $this->general($general, $m, $annee, $onglets, $brouillon);
        $this->recapitulatif($w->ajouter(new FeuilleAEcrire('Récapitulatif')), $m, $a, $annee, $bilan, $brouillon);
        $cnu = $w->ajouter(new FeuilleAEcrire('Liste CNU'))->ecrire(1, 'A', 'code CNU', 'entete')->ecrire(1, 'B', 'Libellé CNU', 'entete')->largeur('A', 10)->largeur('B', 80)->figer('A2');
        $tables = $w->ajouter(new FeuilleAEcrire('tables', true))->ecrire(1, 'R', 'code CNU')->ecrire(1, 'T', 'Libellé CNU')->ecrire(1, 'W', 'Obligatoire_Optionnel')->ecrire(1, 'X', 'Type_enseignement')
            ->ecrire(2, 'W', 'Obligatoire')->ecrire(3, 'W', 'Optionnel');
        $n = 2;
        foreach (SectionsCnu::LIBELLES as $code => $libelle) {
            $code = str_pad((string) $code, 2, '0', \STR_PAD_LEFT);
            $cnu->ecrire($n, 'A', $code)->ecrire($n, 'B', $libelle);
            $tables->ecrire($n, 'R', $code)->ecrire($n++, 'T', $libelle);
        }
        foreach (EtatEtape::ENSEIGNEMENTS as $i => $t) {
            $tables->ecrire(2 + $i, 'X', $t);
        }
        $p = $w->ajouter(new FeuilleAEcrire('paramétrage', true))->ecrire(1, 'B', 'Coefficient HeTD');
        foreach (EtatEtape::TYPES as $i => $t) {
            $p->ecrire(2 + $i, 'A', $t)->ecrire(2 + $i, 'B', self::HETD[$t]);
        }

        return $w->contenu();
    }

    /** « VET1 », et « VET3 FI », « VET3 FA » quand l'initial et l'alternance ont chacun leur étape. @return array<int, string> */
    private function onglets(Maquette $m): array
    {
        $groupes = $r = [];
        foreach ($m->getEtapes() as $i => $e) {
            $groupes[json_encode([$e->getSemestres(), $e->getParcours()])][] = $i;
        }
        $n = 0;
        foreach ($groupes as $l) {
            ++$n;
            foreach ($l as $k => $i) {
                $fin = ['initial' => ' FI', 'alternance' => ' FA', 'commune' => ''][$m->getEtapes()[$i]->getModalite()->value];
                $r[$i] = "VET$n" . (\count($l) > 1 ? $fin : '');
                if (\in_array($r[$i], \array_slice($r, 0, -1, true), true)) {
                    $r[$i] .= ' ' . ($k + 1);
                }
            }
        }

        return $r;
    }

    private function accueil(FeuilleAEcrire $f, Maquette $m, string $annee, array $controles, bool $brouillon): void
    {
        $f->largeur('A', 110);
        $n = 1;
        if ($brouillon) {
            $f->ecrire($n++, 'A', 'BROUILLON : ce fichier ne peut pas encore être envoyé, il reste des points à régler (liste plus bas).', 'gras attention');
        }
        $f->ecrire($n++, 'A', "{$m->getNom()}, année universitaire $annee.", 'gras');
        $f->ecrire($n++, 'A', 'Fichier généré par la planif : un onglet « VET » par étape. Les totaux sont des valeurs, pas des formules : pour les changer, modifiez la maquette dans la planif, puis générez de nouveau le fichier.', 'ligne');
        $f->ecrire($n++, 'A', 'La colonne « Conférencier ou convention », les responsables et les intervenants restent à remplir.', 'ligne');
        ++$n;
        foreach (['bloquant' => 'À corriger', 'remplir' => 'À remplir'] as $niveau => $titre) {
            $l = array_filter($controles, static fn ($c) => $c['niveau'] === $niveau);
            if ($l) {
                $f->ecrire($n++, 'A', $titre, 'gras');
                foreach ($l as $c) {
                    $f->ecrire($n++, 'A', "{$c['etapeNom']}, semestre {$c['semestre']} : {$c['texte']}", 'ligne');
                }
            }
        }
    }

    private function general(FeuilleAEcrire $f, Maquette $m, string $annee, array $onglets, bool $brouillon): void
    {
        $x = $m->getFormation();
        $f->largeur('A', 42)->largeur('B', 70);
        $l = [1 => ['Année universitaire', $annee], 3 => ['Contacts', null], 4 => ['Responsable enseignant', null], 5 => ['Gestionnaire', null], 8 => ['Collège', null], 9 => ['Composante', $x->getComposante()->getNom()], 11 => ['Type de diplôme', $x->getType()->value],
            12 => ['Mention', $x->getNom()], 13 => ['Libellé diplôme APOGEE', null], 14 => ['Code diplôme APOGEE', $x->getCodeDiplome()], 15 => ['Code RNCP', null], 16 => ['Domaine disciplinaire principal de la mention', null]];
        foreach ($l as $n => [$titre, $v]) {
            $f->ecrire($n, 'A', $titre, 'gras')->ecrire($n, 'B', $v, null === $v && 3 !== $n ? 'gris' : '');
        }
        if ($brouillon) {
            $f->ecrire(2, 'A', 'BROUILLON', 'gras attention');
        }
        foreach ($m->getEtapes() as $i => $e) {
            $f->ecrire(18 + $i, 'A', 'onglet ' . $onglets[$i], 'gras')->ecrire(18 + $i, 'B', $e->getLibelle());
        }
    }

    /** @return array{nom: string, niveau: string, inscrits: ?int, semestres: array<int, array{heures: float, hetd: float, ects: float, groupes: int}>} */
    private function etape(FeuilleAEcrire $f, Etape $e, string $annee, bool $brouillon): array
    {
        foreach (self::LARGEURS as $c => $l) {
            $f->largeur($c, abs($l), $l < 0);
        }
        foreach (self::TITRES as $n => $l) {
            foreach ($l as $c => $t) {
                $f->ecrire($n, $c, $t, 'entete');
            }
        }
        foreach (['F8:G8', 'K8:L8', 'P8:Q8', 'U8:V8', 'Z8:AA8', 'AI8:AK8', 'AL8:AN9', 'AO8:AQ8', 'AR8:AU8', 'AR9:AS9', 'AT9:AU9', 'AV8:BN8', 'AV9:BH9', 'BI9:BN9', 'AV10:BB10', 'BC10:BH10', 'BI10:BN10'] as $p) {
            $f->fusionner($p);
        }
        $f->figer('D12');
        $niveau = trim((string) preg_replace('/\s*(parcours\s.*|initial|alternance)$/u', '', $e->getLibelle()));
        $f->ecrire(1, 'B', 'Année univ.', 'gras')->ecrire(1, 'C', $annee)->ecrire(2, 'B', 'Code APOGEE', 'gras')->ecrire(2, 'C', $e->getCode())->ecrire(3, 'B', 'Niveau', 'gras')->ecrire(3, 'C', $niveau)
            ->ecrire(4, 'B', 'Parcours', 'gras')->ecrire(4, 'C', $e->getParcours() ?? '-')->ecrire(5, 'B', 'Libellé web', 'gras')->ecrire(5, 'C', $e->getLibelle())
            ->ecrire(2, 'H', 'Contact enseignant', 'gras')->ecrire(4, 'H', 'Inscrits ' . self::anneeAvant($annee), 'gras')->ecrire(4, 'I', $e->getInscrits())->ecrire(5, 'H', "Prévision $annee", 'gras')->ecrire(5, 'I', $e->getPrevision())
            ->ecrire(1, 'AB', 'Voies d\'accès proposées à l\'université', 'gras')->ecrire(1, 'AF', 'Nombre d\'UECF (hors stage) autorisé', 'gras')->ecrire(2, 'AF', 'Semestre impair')->ecrire(3, 'AF', 'Semestre pair')
            ->ecrire(2, 'AR', 'Informations générales sur les MCCC de la formation :', 'gras');
        foreach (['etudiant' => 'FI - étudiant', 'apprenti' => 'FI - apprentis', 'pro' => 'FC - contrat pro', 'fc' => 'Autres FC'] as $k => $t) {
            $n = 2 + array_search($k, array_keys(EtatEtape::VOIES), true);
            $f->ecrire($n, 'AB', $t)->ecrire($n, 'AC', \in_array($k, $e->getVoies(), true) ? 'oui' : 'non');
        }
        if ($brouillon) {
            $f->ecrire(6, 'C', 'BROUILLON', 'gras attention');
        }

        $n = FichierUniversite::PREMIERE_LIGNE;
        $bilan = [];
        foreach ($e->getSemestres() as $s) {
            $b = ['heures' => 0.0, 'hetd' => 0.0, 'ects' => 0.0, 'groupes' => 0];
            $debut = static function (int $n, bool $option, string $colonne = 'E') use ($f, $s): void {
                $f->ecrire($n, 'B', $s % 2 ? 'Impair' : 'Pair')->ecrire($n, $colonne, $option ? 'Optionnel' : 'Obligatoire');
            };
            $modules = self::lignes($e, $s, false);
            $vus = [];
            foreach ($e->getUes() as $u) {
                if ($u->getSemestre() !== $s) {
                    continue;
                }
                $debut($n, $u->isOptionnelle());
                $f->ecrire($n, 'A', 3)->ecrire($n, 'C', $u->getLibelle(), 'gras')->ecrire($n, 'D', $u->getCode())->ecrire($n, 'AB', 'présentiel')->ecrire($n++, 'AT', $u->getEcts(), 'gras');
                $b['ects'] += $u->getEcts();
                foreach ($modules as $x) {
                    $coef = $x->getCoefficients()->findFirst(static fn ($i, $c) => $c->getUe() === $u)?->getValeur();
                    if (!$coef) {
                        continue;
                    }
                    $debut($n, $u->isOptionnelle());
                    $f->ecrire($n, 'A', $x->getElement()->getCodeCommun() ? 4 : 3)->ecrire($n, 'C', $u->getLibelle())->ecrire($n, 'D', $u->getCode())->ecrire($n, 'H', self::nom($x))->ecrire($n, 'I', $x->getCodeApogee())
                        ->ecrire($n, 'J', $x->isOptionnel() ? 'Optionnel' : 'Obligatoire')->ecrire($n, 'N', $x->getElement()->getCodeCommun())->ecrire($n, 'AS', $coef);
                    $this->module($f, $n++, $x, !isset($vus[$x->getId()]), $x->getCoefficients()->count() > 1, $b);
                    $vus[$x->getId()] = true;
                }
            }
            // portfolio et autres modules qui ne comptent dans aucune UE, puis encadrement et suivis : des lignes d'UE
            foreach ($modules as $x) {
                if (!isset($vus[$x->getId()])) {
                    $debut($n, $x->isOptionnel());
                    $f->ecrire($n, 'A', 2)->ecrire($n, 'C', self::nom($x))->ecrire($n, 'D', $x->getCodeApogee())->ecrire($n, 'N', $x->getElement()->getCodeCommun());
                    $this->module($f, $n++, $x, true, false, $b);
                }
            }
            foreach (self::lignes($e, $s, true) as $x) {
                $debut($n, $x->isOptionnel());
                $f->ecrire($n, 'A', 2)->ecrire($n, 'C', $x->getElement()->getLibelle())->ecrire($n, 'D', $x->getCodeApogee())->ecrire($n, 'AB', 'présentiel');
                $this->suivi($f, $n++, $x, $b);
            }
            $bilan[$s] = $b;
        }
        $this->totaux($f, $n + 2, $bilan);

        return ['nom' => $e->getLibelle(), 'niveau' => $niveau, 'inscrits' => $e->getInscrits(), 'semestres' => $bilan];
    }

    private function module(FeuilleAEcrire $f, int $n, ElementEtape $x, bool $avecHeures, bool $plusieursUe, array &$b): void
    {
        $el = $x->getElement();
        $partage = $x->isPartage() && $el->getEtapePorteuse();
        $f->ecrire($n, 'AB', $x->getTypeEnseignement())->ecrire($n, 'AD', $el->isTeds() ? 'Oui' : null)->ecrire($n, 'AE', $x->getSectionCnu())->ecrire($n, 'AF', SectionsCnu::libelle($x->getSectionCnu()))
            ->ecrire($n, 'AG', $x->getSectionCnu2())->ecrire($n, 'AH', SectionsCnu::libelle($x->getSectionCnu2()))->ecrire($n, 'AO', $plusieursUe || $partage ? 'oui' : 'non');
        match ($x->getEvaluation()) {
            EtatEtape::EVALUATIONS[1] => $f->ecrire($n, 'AZ', 'x')->ecrire($n, 'BA', 'x'),
            EtatEtape::EVALUATIONS[2] => $f->ecrire($n, 'BD', 'x'),
            default => $f->ecrire($n, 'AV', 1),
        };
        if (!$avecHeures) {
            $f->ecrire($n, 'AP', 'non');

            return;
        }
        $ailleurs = [];
        $ici = false;
        foreach (EtatEtape::TYPES as $t) {
            $h = $x->getHeure($t);
            if (!$h) {
                continue;
            }
            $porte = null !== $x->portePar($t);
            $g = $porte ? 0 : $x->getGroupe($t);
            $f->ecrire($n, self::HEURES[$t], $h)->ecrire($n, self::GROUPES[$t], $g);
            $b['heures'] += $h;
            $b['hetd'] += $h * $g * self::HETD[$t];
            $b['groupes'] = max($b['groupes'], $g);
            $porte ? $ailleurs[] = $t : $ici = true;
        }
        $commentaires = array_values(array_filter(explode(' ; ', (string) $x->getCommentaire())));
        if ($ailleurs) {
            $f->ecrire($n, 'AQ', implode('/', $ailleurs) . ' porté par ' . $el->getEtapePorteuse()->getLibelle(), 'ligne');
        } elseif (self::ditPorteAilleurs($x)) {
            $f->ecrire($n, 'AQ', array_shift($commentaires), 'ligne');
        }
        // « oui » tant qu'elle garde un type à elle, sinon ses heures ne seraient pas comptées
        $f->ecrire($n, 'AP', $ici || !$ailleurs ? 'oui' : 'non')->ecrire($n, 'BR', implode(' ; ', $commentaires), 'ligne');
    }

    private function suivi(FeuilleAEcrire $f, int $n, ElementEtape $x, array &$b): void
    {
        $e = $x->getEtape();
        $h = (float) ($x->getHeures()['suivi'] ?? 0);
        $g = match ($x->getElement()->getModeSuivi()->value ?? 'forfait') {
            'etudiant' => $e->getPrevision() ?? 0,
            'groupe' => $e->getGroupes()['TD'] ?? 0,
            default => 1,
        };
        $f->ecrire($n, 'AJ', $h)->ecrire($n, 'AL', 0)->ecrire($n, 'AM', $g)->ecrire($n, 'AN', 0)->ecrire($n, 'AO', 'non')->ecrire($n, 'AP', 'oui');
        $b['heures'] += $h;
        $b['hetd'] += $h * $g;
    }

    /** @param array<int, array{heures: float, hetd: float, ects: float, groupes: int}> $bilan */
    private function totaux(FeuilleAEcrire $f, int $n, array $bilan): void
    {
        $f->ecrire($n, 'AG', 'Heures étudiant encadrées :', 'gras')->ecrire($n, 'AQ', 'ECTS UE :', 'gras')->ecrire($n + 5, 'AG', 'HeTD enseignants (portées) :', 'gras');
        $i = 1;
        foreach ($bilan as $s => $b) {
            $t = 'Total sem. ' . ($s % 2 ? 'Impair' : 'Pair');
            $f->ecrire($n + $i, 'AI', $t)->ecrire($n + $i, 'AJ', round($b['heures'], 2), 'calcul')->ecrire($n + $i, 'AS', $t)->ecrire($n + $i, 'AT', round($b['ects'], 1), 'calcul')
                ->ecrire($n + 5 + $i, 'AI', $t)->ecrire($n + 5 + $i, 'AJ', round($b['hetd'], 2), 'calcul');
            ++$i;
        }
        $somme = static fn (string $k) => round(array_sum(array_column($bilan, $k)), 2);
        $f->ecrire($n + $i, 'AI', 'TOTAL', 'gras')->ecrire($n + $i, 'AJ', $somme('heures'), 'gras calcul')->ecrire($n + $i, 'AS', 'TOTAL', 'gras')->ecrire($n + $i, 'AT', $somme('ects'), 'gras calcul')
            ->ecrire($n + 5 + $i, 'AI', 'TOTAL', 'gras')->ecrire($n + 5 + $i, 'AJ', $somme('hetd'), 'gras calcul');
    }

    private function recapitulatif(FeuilleAEcrire $f, Maquette $m, Annee $a, string $annee, array $bilan, bool $brouillon): void
    {
        foreach (['A' => 4, 'B' => 60, 'C' => 14, 'D' => 12, 'E' => 18, 'F' => 14, 'G' => 14, 'H' => 14, 'I' => 3, 'J' => 10, 'K' => 3, 'L' => 24] as $c => $l) {
            $f->largeur($c, $l);
        }
        $avant = self::anneeAvant($annee);
        $f->ecrire(1, 'A', "Année universitaire $annee" . ($brouillon ? ' (BROUILLON)' : ''), $brouillon ? 'gras attention' : 'gras')->ecrire(2, 'A', $m->getFormation()->getComposante()->getNom())->ecrire(3, 'A', $m->getFormation()->getNom(), 'gras')
            ->ecrire(2, 'G', 'Vu, le')->ecrire(2, 'H', 'Validé, le')->ecrire(3, 'F', 'Scolarité')->ecrire(4, 'F', 'Responsable pédagogique')->ecrire(5, 'F', 'Composante')->ecrire(6, 'F', 'Collège')->ecrire(8, 'L', 'Pour information');
        $titres = ['B' => 'Formation', 'C' => 'Niveau', 'E' => "Total des inscriptions en $avant", 'F' => 'Nombre max. de groupes', 'G' => 'Heures encadrées', 'H' => 'HeTD portées', 'J' => 'H/E', 'L' => 'HeTD portées réalisées en ' . self::anneeAvant($avant)];
        foreach ($titres as $c => $t) {
            $f->ecrire(9, $c, $t, 'entete');
            $f->ecrire(15, $c, 'J' === $c ? 'ECTS' : $t, 'entete');
        }
        $f->ecrire(15, 'D', 'Semestre', 'entete');
        $n = 16;
        $niveaux = [];
        foreach ($bilan as $x) {
            $total = ['heures' => 0.0, 'hetd' => 0.0, 'ects' => 0.0];
            $groupes = 0;
            foreach ($x['semestres'] as $s => $b) {
                $f->ecrire($n, 'B', $x['nom'])->ecrire($n, 'C', $x['niveau'])->ecrire($n, 'D', $s % 2 ? 'Impair' : 'Pair')->ecrire($n, 'F', $b['groupes'])->ecrire($n, 'G', round($b['heures'], 2))->ecrire($n, 'H', round($b['hetd'], 2))->ecrire($n++, 'J', $b['ects']);
                $groupes = max($groupes, $b['groupes']);
                foreach (array_keys($total) as $k) {
                    $total[$k] += $b[$k];
                }
            }
            $f->ecrire($n, 'C', $x['niveau'], 'calcul')->ecrire($n, 'D', 'Total', 'gras calcul')->ecrire($n, 'E', $x['inscrits'], 'calcul')->ecrire($n, 'G', round($total['heures'], 2), 'gras calcul')->ecrire($n, 'H', round($total['hetd'], 2), 'gras calcul')->ecrire($n++, 'J', $total['ects'], 'calcul');
            $y = &$niveaux[$x['niveau']];
            $y = ['e' => ($y['e'] ?? 0) + ($x['inscrits'] ?? 0), 'f' => max($y['f'] ?? 0, $groupes), 'g' => max($y['g'] ?? 0, $total['heures']), 'h' => ($y['h'] ?? 0) + $total['hetd']];
            unset($y);
        }
        $ratio = static fn (float $h, int $e) => $e ? round($h / $e, 2) : null;
        $e = array_sum(array_column($niveaux, 'e'));
        $h = array_sum(array_column($niveaux, 'h'));
        $f->ecrire(10, 'B', 'Total de la mention', 'gras')->ecrire(10, 'E', $e, 'gras')->ecrire(10, 'G', round(array_sum(array_column($niveaux, 'g')), 2), 'gras')->ecrire(10, 'H', round($h, 2), 'gras')->ecrire(10, 'J', $ratio($h, $e), 'gras');
        // le modèle a trois lignes de niveaux avant le détail
        foreach (\array_slice($niveaux, 0, 3, true) as $niveau => $y) {
            $l = 11 + array_search($niveau, array_keys($niveaux), true);
            $f->ecrire($l, 'C', (string) $niveau)->ecrire($l, 'E', $y['e'])->ecrire($l, 'F', $y['f'])->ecrire($l, 'G', round($y['g'], 2))->ecrire($l, 'H', round($y['h'], 2))->ecrire($l, 'J', $ratio($y['h'], $y['e']));
        }
    }

    /** @return list<ElementEtape> */
    private static function lignes(Etape $e, int $s, bool $horsUe): array
    {
        $l = $e->getElements()->filter(static fn (ElementEtape $x) => $x->getSemestre() === $s && $x->getElement()->isHorsUe() === $horsUe)->getValues();
        usort($l, static fn (ElementEtape $a, ElementEtape $b) => [$a->getRang(), $a->getId()] <=> [$b->getRang(), $b->getId()]);

        return $l;
    }

    private static function nom(ElementEtape $x): string
    {
        return trim($x->getElement()->getCode() . ' ' . $x->getElement()->getLibelle());
    }

    /** « 2026/2027 » : « 2025/2026 » */
    private static function anneeAvant(string $annee): string
    {
        return (string) preg_replace_callback('/\d{4}/', static fn ($m) => (string) ($m[0] - 1), $annee);
    }
}
