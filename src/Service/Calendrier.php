<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\CommentaireSemaine;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\JourFerie;
use App\Entity\Modification;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\SemainePromotion;
use App\Entity\VolumeMaximal;
use App\Enum\CorrectionFerie;
use App\Enum\EtatPromotion;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Calendrier d'une année (UC-16 ; 1.2.5, 1.3.2, 1.3.5), écran repris du wireframe /wireframes/calendrier :
 * jours fériés calculés et corrigés, commentaires de semaine, volume maximal en cascade composante › département › formation › promotion.
 * Un férié ne change jamais un volume ni un plafond : il signale la semaine.
 * Chaque valeur s'enregistre seule ; si elle a changé depuis l'affichage, rien n'est écrasé (T1).
 */
class Calendrier
{
    /** volume_maximal_semaine : 33 h par défaut pour la composante */
    public const VOLUME_PAR_DEFAUT = 33.0;

    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits)
    {
    }

    // ---------- lire ----------

    /** Lieux visibles : les composantes (leur calendrier est commun à tous), puis ce qui est dans les droits, avec ce qui le contient. */
    public function etat(Personne $moi, Annee $a): array
    {
        $repo = $this->em->getRepository(...);
        $lieux = [];
        $ajouter = static function (string $cle, string $nom, string $t, ?string $parent, bool $modif) use (&$lieux) {
            $lieux[$cle] = ['cle' => $cle, 'nom' => $nom, 't' => $t, 'p' => $parent, 'modif' => $modif];
        };
        $formations = array_filter($repo(Formation::class)->findBy([], ['nom' => 'ASC']), fn (Formation $f) => $this->droits->surNoeud($moi, $a, $f, false));
        $promos = [];
        foreach ($repo(Promotion::class)->findBy(['annee' => $a], ['nomCourt' => 'ASC']) as $p) {
            $promos[$p->getFormation()->getId()][] = $p;
        }
        $laFormation = function (Formation $f, string $parent) use ($moi, $a, $promos, $ajouter) {
            $modif = $this->droits->surNoeud($moi, $a, $f, true);
            $ajouter(FicheDroits::cle($f), $f->getNom(), 'formation', $parent, $modif);
            foreach ($promos[$f->getId()] ?? [] as $p) {
                $ajouter('pro-' . $p->getId(), $p->getLibelle(), 'promotion', FicheDroits::cle($f), $modif && EtatPromotion::Verrouillee !== $p->getEtat());
            }
        };
        foreach ($repo(Composante::class)->findBy([], ['nom' => 'ASC']) as $c) {
            $dedans = array_filter($formations, static fn (Formation $f) => $f->getComposanteEn($a) === $c);
            if ($c->isArchive() && !$dedans) {
                continue;
            }
            $ajouter(FicheDroits::cle($c), $c->getNom(), 'composante', null, $this->droits->surNoeud($moi, $a, $c, true));
            foreach ($repo(Departement::class)->findBy([], ['nom' => 'ASC']) as $d) {
                $siennes = array_filter($dedans, static fn (Formation $f) => $f->getDepartementEn($a) === $d);
                if ($siennes || ($d->getComposante() === $c && !$d->isArchive() && $this->droits->surNoeud($moi, $a, $d, false))) {
                    $ajouter(FicheDroits::cle($d), $d->getNom(), 'département', FicheDroits::cle($c), $this->droits->surNoeud($moi, $a, $d, true));
                    array_map(static fn (Formation $f) => $laFormation($f, FicheDroits::cle($d)), $siennes);
                }
            }
            foreach ($dedans as $f) {
                if (!$f->getDepartementEn($a)) {
                    $laFormation($f, FicheDroits::cle($c));
                }
            }
        }

        $com = [];
        foreach ($repo(CommentaireSemaine::class)->findBy(['annee' => $a]) as $x) {
            $com[FicheDroits::cle($x->getComposante())][$x->getLundi()->format('Y-m-d')] = $x->getTexte();
        }
        foreach ($promos as $l) {
            foreach ($l as $p) {
                foreach (isset($lieux['pro-' . $p->getId()]) ? $p->getSemaines() : [] as $s) {
                    if ($s->getNote()) {
                        $com['pro-' . $p->getId()][$s->getCle()] = $s->getNote();
                    }
                }
            }
        }

        return [
            'annee' => ['lib' => $a->getCode(), 'lundi' => $a->getPremierLundi()->format('Y-m-d'), 'nbS' => $a->getNombreSemaines(), 'close' => $a->isClose()],
            'autres' => array_values(array_map(static fn (Annee $x) => ['lib' => $x->getCode(), 'lundi' => $x->getPremierLundi()->format('Y-m-d'), 'nbS' => $x->getNombreSemaines()],
                array_filter($repo(Annee::class)->findBy([], ['code' => 'ASC']), static fn (Annee $x) => $x !== $a))),
            'feries' => $this->feries($a),
            'comp' => $this->peutCorrigerFeries($moi, $a),
            'lieux' => array_values($lieux),
            'com' => (object) $com,
            'vol' => (object) array_intersect_key($this->volumes($a), $lieux),
            'volDefaut' => self::VOLUME_PAR_DEFAUT,
        ];
    }

    /** Jours fériés de l'année, corrections comprises. @return list<array{d: string, nom: string, oui: bool, calc: bool}> oui : compté comme férié ; calc : calculé, sinon ajouté */
    public function feries(Annee $a): array
    {
        $r = [];
        foreach (JoursFeries::entre($a->getPremierLundi(), $a->getFin()) as $d => $nom) {
            $r[$d] = ['d' => $d, 'nom' => $nom, 'oui' => true, 'calc' => true];
        }
        // une correction hors de l'année reste enregistrée : elle revient si l'année est déplacée ou prolongée
        foreach ($this->em->getRepository(JourFerie::class)->findBy(['annee' => $a]) as $x) {
            $d = $x->getDate()->format('Y-m-d');
            if (CorrectionFerie::Retire === $x->getCorrection()) {
                if (isset($r[$d])) {
                    $r[$d]['oui'] = false;
                }
            } elseif (!isset($r[$d]) && $x->getDate() >= $a->getPremierLundi() && $x->getDate() <= $a->getFin()) {
                $r[$d] = ['d' => $d, 'nom' => $x->getNom(), 'oui' => true, 'calc' => false];
            }
        }
        ksort($r);

        return array_values($r);
    }

    // ---------- volume maximal ----------

    /** Valeurs saisies pour l'année. @return array<string, float> clé du nœud → heures */
    public function volumes(Annee $a): array
    {
        $r = [];
        foreach ($this->em->getRepository(VolumeMaximal::class)->findBy(['annee' => $a]) as $v) {
            $r[$v->getNoeud()] = $v->getValeur();
        }

        return $r;
    }

    /**
     * Volume qui s'applique à une promotion : sa valeur, sinon celle du niveau au-dessus (R2). À appeler aussi à la création d'une promotion.
     *
     * @param array<string, float>|null $volumes valeurs de l'année, si on les a déjà
     */
    public function volumePour(Promotion $p, ?array $volumes = null): float
    {
        $volumes ??= $this->volumes($p->getAnnee());
        foreach (self::cascade($p) as $cle) {
            if (isset($volumes[$cle])) {
                return $volumes[$cle];
            }
        }

        return self::VOLUME_PAR_DEFAUT;
    }

    /** Du plus précis au plus général, selon le rattachement de la formation cette année-là. @return list<string> */
    private static function cascade(Promotion $p): array
    {
        $f = $p->getFormation();

        return ['pro-' . $p->getId(), ...array_map(FicheDroits::cle(...), array_values(array_filter([$f, $f->getDepartementEn($p->getAnnee()), $f->getComposanteEn($p->getAnnee())])))];
    }

    /** Valeur vide : reprend celle du niveau au-dessus. Les plafonds réglés à la main sur une semaine ne changent pas (1.2.5). */
    public function volume(Personne $moi, Annee $a, string $cle, string $avant, string $valeur): void
    {
        $n = $this->lieu($a, $cle);
        $this->exigerModification($moi, $a, $n);
        $v = $this->em->getRepository(VolumeMaximal::class)->findOneBy(['annee' => $a, 'noeud' => $cle]);
        $actuel = $v ? self::texte($v->getValeur()) : '';
        $nouveau = self::nombre($valeur);
        if ($actuel === $nouveau) {
            return;
        }
        $this->sansEcraser($a, $cle, 'volumeMaximal', self::nombre($avant), $actuel);
        if ('' === $nouveau && $n instanceof Composante) {
            throw new Refus('La composante a besoin d\'une valeur : tout le reste en hérite.');
        }
        $this->ecrire(function () use ($moi, $a, $n, $cle, $v, $actuel, $nouveau) {
            if ('' === $nouveau) {
                $this->em->remove($v);
            } elseif ($v) {
                $v->setValeur((float) $nouveau);
            } else {
                $this->em->persist(new VolumeMaximal($a, $cle, $nouveau));
            }
            $volumes = $this->volumes($a);
            unset($volumes[$cle]);
            if ('' !== $nouveau) {
                $volumes[$cle] = (float) $nouveau;
            }
            foreach ($this->em->getRepository(Promotion::class)->findBy(['annee' => $a]) as $p) {
                if (\in_array($cle, self::cascade($p), true)) {
                    $p->setVolumeMaximal($this->volumePour($p, $volumes));
                }
            }
            $this->noter($moi, $a, $cle, self::nom($n), 'volumeMaximal', $actuel, $nouveau);
        });
    }

    // ---------- jours fériés ----------

    /** Les jours fériés sont les mêmes pour toute la composante (23/12/2026). */
    public function peutCorrigerFeries(Personne $p, Annee $a): bool
    {
        foreach ($this->em->getRepository(Composante::class)->findAll() as $c) {
            if ($this->droits->surNoeud($p, $a, $c, true)) {
                return true;
            }
        }

        return false;
    }

    /** Un férié calculé, compté ou non comme férié (jour travaillé). */
    public function compter(Personne $moi, Annee $a, string $date, bool $avant, bool $oui): void
    {
        $this->exigerFeries($moi, $a);
        $f = $this->ferie($a, $date);
        $this->exiger($f && $f['calc'], 'Ce jour n\'est pas un férié calculé : rechargez la page.', 404);
        if ($f['oui'] === $oui) {
            return;
        }
        $this->sansEcraser($a, 'ann-' . $a->getId(), "ferie $date", $avant ? 'oui' : 'non', $f['oui'] ? 'oui' : 'non');
        $this->ecrire(function () use ($moi, $a, $date, $f, $oui) {
            $d = new \DateTimeImmutable($date);
            if ($oui) {
                $this->em->remove($this->em->getRepository(JourFerie::class)->findOneBy(['annee' => $a, 'date' => $d]));
            } else {
                // un jour ajouté à la main, puis devenu un férié calculé, garde sa ligne
                $x = $this->em->getRepository(JourFerie::class)->findOneBy(['annee' => $a, 'date' => $d]);
                $x?->setCorrection(CorrectionFerie::Retire)->setNom($f['nom']);
                $x ?? $this->em->persist(new JourFerie($a, $d, $f['nom'], CorrectionFerie::Retire));
            }
            $this->noter($moi, $a, 'ann-' . $a->getId(), $f['nom'], "ferie $date", $oui ? 'non' : 'oui', $oui ? 'oui' : 'non');
        });
    }

    public function ajouterFerie(Personne $moi, Annee $a, string $date, string $nom): void
    {
        $this->exigerFeries($moi, $a);
        $nom = trim($nom);
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ('' === $nom || !$d || $d->format('Y-m-d') !== $date) {
            throw new Refus('Il faut une date et un libellé.');
        }
        if (mb_strlen($nom) > 60) {
            throw new Refus('Le libellé ne peut pas dépasser 60 caractères.');
        }
        if ($d < $a->getPremierLundi() || $d > $a->getFin()) {
            throw new Refus('Cette date n\'est pas dans ' . $a->getCode() . '.');
        }
        if ($this->ferie($a, $date)) {
            throw new Refus('Ce jour est déjà dans la liste.');
        }
        $this->ecrire(function () use ($moi, $a, $d, $date, $nom) {
            // une correction devenue sans objet peut occuper la date
            $x = $this->em->getRepository(JourFerie::class)->findOneBy(['annee' => $a, 'date' => $d]);
            $x?->setCorrection(CorrectionFerie::Ajoute)->setNom($nom);
            $x ?? $this->em->persist(new JourFerie($a, $d, $nom, CorrectionFerie::Ajoute));
            $this->noter($moi, $a, 'ann-' . $a->getId(), $nom, "ferie $date", null, 'ajouté');
        });
    }

    public function retirerFerie(Personne $moi, Annee $a, string $date): void
    {
        $this->exigerFeries($moi, $a);
        $f = $this->ferie($a, $date);
        $this->exiger($f && !$f['calc'], 'Seul un jour ajouté se retire : rechargez la page.', 404);
        $this->ecrire(function () use ($moi, $a, $date, $f) {
            $this->em->remove($this->em->getRepository(JourFerie::class)->findOneBy(['annee' => $a, 'date' => new \DateTimeImmutable($date)]));
            $this->noter($moi, $a, 'ann-' . $a->getId(), $f['nom'], "ferie $date", 'ajouté', null);
        });
    }

    private function ferie(Annee $a, string $date): ?array
    {
        return array_column($this->feries($a), null, 'd')[$date] ?? null;
    }

    // ---------- commentaires ----------

    /** Pour toute la composante (CommentaireSemaine) ou pour une promotion (note de sa semaine, montrée aussi sur l'écran d'un module). */
    public function commenter(Personne $moi, Annee $a, string $cle, string $lundi, string $avant, string $valeur): void
    {
        $n = $this->lieu($a, $cle);
        $this->exiger($n instanceof Composante || $n instanceof Promotion, 'Les commentaires se saisissent pour toute la composante ou pour une promotion.', 422);
        $this->exigerModification($moi, $a, $n);
        $l = array_values(array_filter($a->getLundis(), static fn (\DateTimeImmutable $x) => $x->format('Y-m-d') === $lundi))[0] ?? null;
        $this->exiger(null !== $l, 'Cette semaine n\'est plus dans ' . $a->getCode() . ' : rechargez la page.', 404);
        $valeur = trim($valeur);
        if (mb_strlen($valeur) > 255) {
            throw new Refus('Un commentaire ne peut pas dépasser 255 caractères.');
        }
        $x = $n instanceof Composante
            ? $this->em->getRepository(CommentaireSemaine::class)->findOneBy(['annee' => $a, 'composante' => $n, 'lundi' => $l])
            : $this->em->getRepository(SemainePromotion::class)->findOneBy(['promotion' => $n, 'lundi' => $l]);
        $actuel = ($x instanceof SemainePromotion ? $x->getNote() : $x?->getTexte()) ?? '';
        if ($actuel === $valeur) {
            return;
        }
        $this->sansEcraser($a, $cle, "commentaire $lundi", trim($avant), $actuel);
        $this->ecrire(function () use ($moi, $a, $n, $l, $x, $cle, $lundi, $actuel, $valeur) {
            if ($n instanceof Composante) {
                match (true) {
                    '' === $valeur => $this->em->remove($x),
                    null !== $x => $x->setTexte($valeur),
                    default => $this->em->persist(new CommentaireSemaine($a, $n, $l, $valeur)),
                };
            } else {
                // une semaine absente du calendrier de la promotion est sans cours : la commenter n'y change rien
                $x ?? $n->ajouterSemaine($x = new SemainePromotion($n, $l, false));
                $x->setNote('' === $valeur ? null : $valeur);
            }
            $this->noter($moi, $a, $cle, self::nom($n), "commentaire $lundi", $actuel, $valeur);
        });
    }

    // ---------- outils ----------

    private function lieu(Annee $a, string $cle): Composante|Departement|Formation|Promotion
    {
        [$genre, $id] = explode('-', $cle) + ['', ''];
        $classe = ['cmp' => Composante::class, 'dep' => Departement::class, 'for' => Formation::class, 'pro' => Promotion::class][$genre] ?? null;
        $n = $classe && ctype_digit($id) ? $this->em->find($classe, (int) $id) : null;
        if (!$n || ($n instanceof Promotion && $n->getAnnee() !== $a)) {
            throw new Refus('Élément introuvable : rechargez la page.', 404);
        }

        return $n;
    }

    private static function nom(Composante|Departement|Formation|Promotion $n): string
    {
        return $n instanceof Promotion ? $n->getLibelle() : $n->getNom();
    }

    private function exigerModification(Personne $moi, Annee $a, Composante|Departement|Formation|Promotion $n): void
    {
        $this->exigerOuverte($a);
        $this->exiger($this->droits->surNoeud($moi, $a, $n instanceof Promotion ? $n->getFormation() : $n, true), 'Vous n\'avez pas la modification sur ce calendrier.');
        // verrouillée (1.2.9) : figée pour tous ; elle suit quand même un volume maximal changé au-dessus, par la cascade
        $this->exiger(!$n instanceof Promotion || EtatPromotion::Verrouillee !== $n->getEtat(), 'La planification de ' . self::nom($n) . ' est verrouillée : son calendrier ne se modifie plus.');
    }

    private function exigerFeries(Personne $moi, Annee $a): void
    {
        $this->exigerOuverte($a);
        $this->exiger($this->peutCorrigerFeries($moi, $a), 'Les jours fériés se corrigent avec la modification sur la composante.');
    }

    private function exigerOuverte(Annee $a): void
    {
        $this->exiger(!$a->isClose(), 'Année ' . $a->getCode() . ' close : lecture seule.');
    }

    private function exiger(bool $vrai, string $sinon, int $statut = 403): void
    {
        if (!$vrai) {
            throw new Refus($sinon, $statut);
        }
    }

    /** Heures au dixième, écrites « 33 » ou « 33.5 » ; '' pour une valeur vide. */
    private static function nombre(string $v): string
    {
        $v = str_replace(',', '.', trim($v));
        if ('' === $v) {
            return '';
        }
        $x = is_numeric($v) ? round((float) $v, 1) : 0.0;
        if ($x <= 0 || $x > 168) {
            throw new Refus('Le volume maximal est un nombre d\'heures par semaine, plus grand que 0.');
        }

        return self::texte($x);
    }

    private static function texte(float $x): string
    {
        return (string) round($x, 1);
    }

    /** T1 : la valeur enregistrée n'est plus celle que l'écran montrait. */
    private function sansEcraser(Annee $a, string $objet, string $champ, string $avant, string $actuel): void
    {
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => $objet, 'champ' => $champ, 'annee' => $a], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['champ' => $champ, 'actuel' => $actuel]);
        }
    }

    private function noter(Personne $moi, Annee $a, string $objet, string $nom, string $champ, ?string $avant, ?string $apres): void
    {
        $this->em->persist(new Modification($moi, $objet, $nom, $champ, $avant, $apres, $a));
    }

    private function ecrire(callable $faire): void
    {
        try {
            $faire();
            $this->em->flush(); // une seule transaction
        } catch (UniqueConstraintViolationException) {
            throw new Refus('Quelqu\'un vient de modifier la même valeur : rechargez la page.', 409);
        }
    }
}
