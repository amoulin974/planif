<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\ChoixMaquette;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Formation;
use App\Entity\Maquette;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\Ue;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** Liste des maquettes, par formation (UC-33) : créer à vide ou par copie, modifier les caractéristiques, supprimer (2.1.8 à 2.1.10). */
class GestionMaquettes
{
    private const LIBELLES = ['nom' => 'nom', 'version' => 'version', 'premiereAnnee' => 'première année d\'application', 'lien' => 'lien', 'parcours' => 'parcours', 'competences' => 'compétences'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Organisation $organisation,
        private readonly JournalMaquette $journal,
        private readonly EnregistrementMaquette $enregistrement,
        private readonly EtatMaquette $etatMaquette,
    ) {
    }

    // ---------- lire ----------

    /** Formations que la personne voit, avec leurs maquettes et ce qui les suit. */
    public function etat(Personne $moi, Annee $a): array
    {
        $r = [];
        foreach ($this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']) as $f) {
            if ($this->organisation->visible($moi, $a, $f)) {
                $r[] = ['id' => $f->getId(), 'nom' => $f->getNom(), 'modif' => $this->journal->peutEcrire($moi, $a, $f), 'maquettes' => array_map($this->ligne(...), $this->maquettes($f))];
            }
        }

        return ['annee' => $a->getCode(), 'close' => $a->isClose(), 'formations' => $r];
    }

    /** @return list<Maquette> */
    private function maquettes(Formation $f): array
    {
        return $this->em->getRepository(Maquette::class)->findBy(['formation' => $f], ['version' => 'DESC', 'nom' => 'ASC']);
    }

    private function ligne(Maquette $m): array
    {
        return [
            'id' => $m->getId(), 'nom' => $m->getNom(), 'version' => (string) $m->getVersion(), 'premiereAnnee' => $m->getPremiereAnnee() ?? '', 'lien' => $m->getLienDocument() ?? '', 'etat' => $m->getEtat()->value,
            'parcours' => implode(', ', $m->getParcours()), 'competences' => implode("\n", $m->getCompetences()),
            'etapes' => $m->getEtapes()->map(static fn (Etape $e) => $e->getLibelle())->getValues(),
            'suiviePar' => array_map(static fn (Promotion $p) => ['nom' => $p->getNomCourt(), 'annee' => $p->getAnnee()->getCode()], $this->promotions($m)),
        ];
    }

    /** @return list<Promotion> */
    private function promotions(Maquette $m): array
    {
        return $this->em->createQuery('SELECT p FROM App\Entity\Promotion p JOIN p.etape e JOIN p.annee a WHERE e.maquette = :m ORDER BY a.code DESC, p.nomCourt')->setParameter('m', $m)->getResult();
    }

    public function trouver(int $id): Maquette
    {
        return $this->em->find(Maquette::class, $id) ?? throw new Refus('Cette maquette n\'existe plus : rechargez la page.', 404);
    }

    // ---------- créer ----------

    /** @param array<string, string> $v formation, nom, version, premiereAnnee, lien, copie (identifiant de la maquette à copier, ou vide) ; parcours et competences pour une maquette vide */
    public function creer(Personne $moi, Annee $a, array $v): Maquette
    {
        $f = ctype_digit($v['formation'] ?? '') ? $this->em->find(Formation::class, (int) $v['formation']) : null;
        if (!$f) {
            throw new Refus('Formation introuvable.', 404);
        }
        $this->journal->exigerEcriture($moi, $a, $f);
        $source = null;
        if ('' !== ($v['copie'] ?? '')) {
            $source = $this->trouver((int) $v['copie']);
            if ($source->getFormation() !== $f) {
                throw new Refus('On ne copie qu\'une maquette de la même formation.', 422, ['champ' => 'copie']);
            }
        }
        $m = new Maquette($f, '');
        foreach (['nom', 'version', 'premiereAnnee', 'lien', ...($source ? [] : ['parcours', 'competences'])] as $champ) {
            $this->poser($m, $champ, $this->normaliser($m, $champ, $v[$champ] ?? ''));
        }
        try {
            $this->em->wrapInTransaction(function () use ($moi, $m, $source): void {
                $this->em->persist($m);
                if ($source) {
                    $this->copier($source, $m);
                }
                $this->em->flush();
                $this->journal->noter($moi, 'maq-' . $m->getId(), $m->getNom(), 'création', null, $source ? 'copie de ' . $source->getNom() : 'maquette vide');
            });
        } catch (UniqueConstraintViolationException) {
            throw new Refus('Cette formation a déjà une maquette de ce nom.', 409, ['champ' => 'nom']);
        }

        return $m;
    }

    /** Copie tout le contenu ; chaque élément garde un lien vers celui dont il vient. L'original n'est pas touché. */
    private function copier(Maquette $de, Maquette $vers): void
    {
        $this->etatMaquette->precharger($de);
        $vers->setParcours($de->getParcours())->setCompetences($de->getCompetences());
        $etapes = $ues = [];
        foreach ($de->getEtapes() as $e) {
            $etapes[$e->getId()] = $n = (new Etape($vers, $e->getLibelle(), $e->getSemestres()))->setCode($e->getCode())->setParcours($e->getParcours())->setModalite($e->getModalite())->setVoies($e->getVoies())
                ->setInscrits($e->getInscrits())->setPrevision($e->getPrevision())->setGroupes($e->getGroupes())->setRang($e->getRang());
            foreach ($e->getUes() as $u) {
                $n->ajouterUe($ues[$u->getId()] = (new Ue($n, $u->getSemestre(), $u->getLibelle()))->setCode($u->getCode())->setEcts($u->getEcts())->setCompetence($u->getCompetence())->setOptionnelle($u->isOptionnelle())->setRang($u->getRang()));
            }
            $vers->ajouterEtape($n);
        }
        foreach ($de->getElements() as $el) {
            $n = (new ElementMaquette($vers, $el->getCode(), $el->getLibelle(), $el->getNature()))->setHorsUe($el->isHorsUe())->setModeSuivi($el->getModeSuivi())->setTeds($el->isTeds())->setTypesCommuns($el->getTypesCommuns())
                ->setEtapePorteuse($el->getEtapePorteuse() ? $etapes[$el->getEtapePorteuse()->getId()] : null)->setCodeCommun($el->getCodeCommun())->setPartageEcarte($el->isPartageEcarte())
                ->setParcours($el->getParcours())->setModalites($el->getModalites())->setCopieDe($el)->setRang($el->getRang());
            foreach ($el->getEtapes() as $x) {
                $this->enregistrement->copierLigne($x, $n, $etapes[$x->getEtape()->getId()], $ues, true);
            }
            $vers->ajouterElement($n);
        }
    }

    // ---------- modifier ----------

    public function modifier(Personne $moi, Annee $a, Maquette $m, string $champ, string $avant, string $valeur): void
    {
        $this->journal->transaction($moi, $a, $m, function (Maquette $m) use ($moi, $champ, $avant, $valeur): void {
            if (!isset(self::LIBELLES[$champ])) {
                throw new Refus('Champ inconnu.', 400);
            }
            $actuel = $this->ligne($m)[$champ];
            $cle = 'maq-' . $m->getId();
            $nouveau = $this->normaliser($m, $champ, $valeur, $actuel);
            if ($nouveau === $actuel) {
                return;
            }
            $this->journal->sansEcraser($cle, $champ, $avant, $actuel);
            $nom = $m->getNom();
            $this->poser($m, $champ, $nouveau);
            $this->journal->noter($moi, $cle, $nom, $champ, $actuel, $nouveau);
        });
    }

    private function poser(Maquette $m, string $champ, string $v): void
    {
        match ($champ) {
            'nom' => $m->setNom($v),
            'version' => $m->setVersion((int) $v),
            'premiereAnnee' => $m->setPremiereAnnee($v),
            'lien' => $m->setLienDocument($v ?: null),
            'parcours' => $this->poserParcours($m, self::liste($v, ',')),
            'competences' => $this->poserCompetences($m, self::liste($v, "\n")),
        };
    }

    private function normaliser(Maquette $m, string $champ, string $v, ?string $actuel = null): string
    {
        $v = trim($v);
        $refus = static fn (string $t) => throw new Refus($t, 422, ['champ' => $champ]);
        if ($v === $actuel) {
            return $v; // une valeur ancienne, qui ne suivrait pas les règles, ne gêne pas
        }
        if ('' === $v && \in_array($champ, ['nom', 'version', 'premiereAnnee'], true)) {
            $refus('Champ obligatoire : ' . self::LIBELLES[$champ] . '.');
        }
        switch ($champ) {
            case 'nom':
                if (mb_strlen($v) > 80) {
                    $refus('80 caractères au plus.');
                }
                foreach ($this->maquettes($m->getFormation()) as $x) {
                    if ($x !== $m && JournalMaquette::plat($x->getNom()) === JournalMaquette::plat($v)) {
                        $refus("« $v » existe déjà dans cette formation.");
                    }
                }
                break;
            case 'version':
                if (!preg_match('/^[1-9]\d{0,3}$/', $v)) {
                    $refus('La version est un nombre entier, à partir de 1.');
                }
                foreach ($this->maquettes($m->getFormation()) as $x) {
                    if ($x !== $m && $x->getVersion() === (int) $v) {
                        $refus("La version $v est déjà celle de " . $x->getNom() . '.');
                    }
                }
                break;
            case 'premiereAnnee':
                if (!preg_match('/^(\d{4})-(\d{4})$/', $v, $r) || (int) $r[2] !== (int) $r[1] + 1) {
                    $refus('Écrivez l\'année comme 2026-2027.');
                }
                break;
            case 'lien':
                if ('' !== $v && (!preg_match('#^https?://#i', $v) || !filter_var($v, \FILTER_VALIDATE_URL) || \strlen($v) > 255)) {
                    $refus('Le lien commence par http:// ou https://, sans espace, 255 caractères au plus.');
                }
                break;
            case 'parcours':
                $v = implode(', ', $l = self::liste($v, ','));
                array_filter($l, static fn (string $x) => mb_strlen($x) > 20) && $refus('Un parcours a 20 caractères au plus.');
                break;
            case 'competences':
                $v = implode("\n", $l = self::liste($v, "\n"));
                array_filter($l, static fn (string $x) => mb_strlen($x) > 110) && $refus('Une compétence a 110 caractères au plus.');
                break;
        }

        return $v;
    }

    /** Une valeur une seule fois, sans les vides. @return list<string> */
    private static function liste(string $v, string $separateur): array
    {
        $l = [];
        foreach (explode($separateur, str_replace("\r", '', $v)) as $x) {
            $x = trim($x);
            if ('' !== $x) {
                $l[JournalMaquette::plat($x)] ??= $x;
            }
        }

        return array_values($l);
    }

    /** @param list<string> $l */
    private function poserParcours(Maquette $m, array $l): void
    {
        foreach ($m->getEtapes() as $e) {
            if ($e->getParcours() && !\in_array($e->getParcours(), $l, true)) {
                throw new Refus('Le parcours ' . $e->getParcours() . ' est celui de ' . $e->getLibelle() . ' : changez d\'abord l\'étape.', 422, ['champ' => 'parcours']);
            }
        }
        $m->setParcours($l);
    }

    /** Une compétence corrigée à sa place l'est aussi dans ses UE ; une compétence qui sert à une UE ne se retire pas. @param list<string> $l */
    private function poserCompetences(Maquette $m, array $l): void
    {
        $avant = $m->getCompetences();
        $renommees = \count($avant) === \count($l) ? array_filter(array_combine($avant, $l), static fn (string $n, string $a) => !\in_array($a, $l, true) && !\in_array($n, $avant, true), \ARRAY_FILTER_USE_BOTH) : [];
        foreach ($m->getEtapes() as $e) {
            foreach ($e->getUes() as $u) {
                $c = $u->getCompetence();
                if (isset($renommees[$c])) {
                    $u->setCompetence($renommees[$c]);
                } elseif (null !== $c && !\in_array($c, $l, true)) {
                    throw new Refus("« $c » est la compétence d'une UE de " . $e->getLibelle() . ' : elle ne se retire pas.', 422, ['champ' => 'competences']);
                }
            }
        }
        $m->setCompetences($l);
    }

    // ---------- supprimer ----------

    /** Impossible tant qu'une promotion la suit, qu'un semestre d'une année l'a choisie ou qu'un module est rattaché à l'un de ses éléments (2.1.10). */
    public function supprimer(Personne $moi, Annee $a, Maquette $m): string
    {
        $nom = $m->getNom();
        $this->journal->transaction($moi, $a, $m, function (Maquette $m) use ($moi, $nom): void {
            $l = array_map(static fn (Promotion $p) => 'promotion ' . $p->getNomCourt() . ' (' . $p->getAnnee()->getCode() . ')', $this->promotions($m));
            $semestres = [];
            foreach ($this->em->getRepository(ChoixMaquette::class)->findBy(['maquette' => $m], ['semestre' => 'ASC']) as $c) {
                $semestres[$c->getAnnee()->getCode()][] = 'S' . $c->getSemestre();
            }
            foreach ($semestres as $annee => $s) {
                $l[] = "choisie en $annee pour " . implode(', ', $s);
            }
            foreach ($this->em->createQuery('SELECT DISTINCT x FROM App\Entity\Module x JOIN x.elements me JOIN me.element el WHERE el.maquette = :m ORDER BY x.nomUsuel')->setParameter('m', $m)->getResult() as $x) {
                /** @var Module $x */
                $l[] = 'module ' . EnregistrementMaquette::nomPlanif($x);
            }
            if ($l) {
                throw new Refus("$nom ne peut pas être supprimée : elle sert encore.", 422, ['liste' => $l]);
            }
            $this->journal->noter($moi, 'maq-' . $m->getId(), $nom, 'suppression', $nom, null);
            foreach ($m->getElements() as $el) {
                $el->setEtapePorteuse(null);
            }
            $this->em->flush();
            $this->em->remove($m);
        });

        return "$nom : supprimée.";
    }
}
