<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Enum\EtatPromotion;
use Doctrine\ORM\EntityManagerInterface;

/** Ce que partagent les écrans des promotions (UC-15) : droits vérifiés à chaque demande (NF1), valeur jamais écrasée en silence (T1), journal. */
class AccesPromotion
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits)
    {
    }

    /** Peut-on créer, modifier ou supprimer des promotions de cette formation, cette année-là ? */
    public function modifie(Personne $moi, Annee $a, Formation $f): bool
    {
        return !$a->isClose() && $this->droits->surNoeud($moi, $a, $f, true);
    }

    public function exigerFormation(Personne $moi, Annee $a, Formation $f): void
    {
        if ($a->isClose()) {
            throw new Refus('L\'année ' . $a->getCode() . ' est close : lecture seule.', 403);
        }
        if (!$this->droits->surNoeud($moi, $a, $f, true)) {
            throw new Refus('Vous ne pouvez pas modifier les promotions de ' . $f->getNom() . '.', 403);
        }
    }

    /** Raison de la lecture seule d'une promotion, ou ''. */
    public function lectureSeule(Personne $moi, Promotion $p): string
    {
        return match (true) {
            $p->getAnnee()->isClose() => 'l\'année ' . $p->getAnnee()->getCode() . ' est close.',
            !$this->droits->surNoeud($moi, $p->getAnnee(), $p->getFormation(), true) => 'vous n\'avez pas la modification en planification sur cette formation.',
            EtatPromotion::Verrouillee === $p->getEtat() => 'la planification de la promotion est verrouillée. Les séances réalisées et les paiements restent possibles.',
            default => '',
        };
    }

    public function exiger(Personne $moi, Promotion $p): void
    {
        $this->exigerFormation($moi, $p->getAnnee(), $p->getFormation());
        if (EtatPromotion::Verrouillee === $p->getEtat()) {
            throw new Refus($p->getLibelle() . ' est verrouillée : rien ne s\'y modifie.', 403);
        }
    }

    /** Un module commun dont une promotion est verrouillée ne change plus, même depuis une autre de ses promotions (1.2.9). @param iterable<Module> $modules */
    public function exigerModules(iterable $modules): void
    {
        foreach ($modules as $m) {
            foreach ($m->getPromotions() as $p) {
                if (EtatPromotion::Verrouillee === $p->getEtat()) {
                    throw new Refus('Impossible : le module « ' . $m->getNomUsuel() . ' » est aussi celui de ' . $p->getLibelle() . ', qui est verrouillée.', 403);
                }
            }
        }
    }

    public function promotion(string $id): Promotion
    {
        return (ctype_digit($id) ? $this->em->find(Promotion::class, (int) $id) : null) ?? throw new Refus('Cette promotion n\'existe plus : rechargez la page.', 404);
    }

    public static function cle(Promotion $p): string
    {
        return 'pro-' . $p->getId();
    }

    /** T1 : la valeur enregistrée n'est plus celle que l'écran montrait. */
    public function sansEcraser(string $cle, string $champ, string $avant, string $actuel, ?string $nom = null): void
    {
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => $cle, 'champ' => $champ], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['champ' => $champ, 'actuel' => $actuel, 'actuelNom' => $nom ?? $actuel]);
        }
    }

    public function noter(Personne $moi, Annee $a, string $cle, string $nom, string $champ, ?string $avant, ?string $apres): void
    {
        $this->em->persist(new Modification($moi, $cle, mb_substr($nom, 0, 150), $champ, $avant, $apres, $a));
    }

    public function noterPromo(Personne $moi, Promotion $p, string $champ, ?string $avant, ?string $apres): void
    {
        $this->noter($moi, $p->getAnnee(), self::cle($p), $p->getLibelle(), $champ, $avant, $apres);
    }

    public static function plat(string $t): string
    {
        return trim((string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t));
    }

    public static function texte(string $v, int $max, string $quoi, string $champ, bool $obligatoire = true): string
    {
        $v = trim($v);
        if ('' === $v && $obligatoire) {
            throw new Refus("$quoi est obligatoire.", 422, ['champ' => $champ]);
        }
        if (mb_strlen($v) > $max) {
            throw new Refus("$quoi ne peut pas dépasser $max caractères.", 422, ['champ' => $champ]);
        }
        if (preg_match('/\p{Cc}/u', $v)) {
            throw new Refus("$quoi contient un caractère invisible (tabulation, retour à la ligne).", 422, ['champ' => $champ]);
        }

        return $v;
    }

    /** Entier positif ; vide : null. */
    public static function entier(string $v, string $champ, string $quoi = 'L\'effectif'): ?int
    {
        $v = trim($v);
        if ('' === $v) {
            return null;
        }
        if (!ctype_digit($v) || \strlen($v) > 5) {
            throw new Refus("$quoi doit être un nombre entier.", 422, ['champ' => $champ]);
        }

        return (int) $v;
    }

    /** Heures par semaine, une décimale, virgule ou point ; vide : null. */
    public static function heures(string $v, string $champ): ?float
    {
        $v = str_replace(',', '.', trim($v));
        if ('' === $v) {
            return null;
        }
        if (!preg_match('/^\d{1,3}(\.\d)?$/', $v) || (float) $v > 168) {
            throw new Refus('Un nombre d\'heures par semaine, avec une décimale au plus.', 422, ['champ' => $champ]);
        }

        return (float) $v;
    }

    /** Un nombre comme l'écran le montre et le renvoie : « 33 », « 31,5 », vide. */
    public static function nombre(?float $n): string
    {
        return null === $n ? '' : str_replace('.', ',', (string) round($n, 2));
    }
}
