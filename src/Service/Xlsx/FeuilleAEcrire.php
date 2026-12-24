<?php

namespace App\Service\Xlsx;

/** Une feuille à écrire. Un texte reste un texte, même s'il commence par = + - ou @ : aucune formule n'est jamais écrite. */
final class FeuilleAEcrire
{
    /** @var array<int, array<int, array{0: string|int|float|bool|null, 1: string}>> */
    public array $cases = [];
    /** @var array<int, array{0: float, 1: bool}> colonne => largeur, masquée */
    public array $colonnes = [];
    /** @var array<int, true> */
    public array $lignesMasquees = [];
    /** @var list<string> « A1:C1 » */
    public array $fusions = [];
    /** @var list<array{0: string, 1: list<string>}> plage, valeurs proposées */
    public array $listes = [];
    public ?string $fige = null;

    public function __construct(public readonly string $nom, public readonly bool $masquee = false)
    {
    }

    /** Styles : '' (ordinaire), et au choix, séparés par une espace : gras, barre, entete, ligne (retour à la ligne), gris, calcul, attention */
    public function ecrire(int $ligne, string $colonne, string|int|float|bool|null $valeur, string $style = ''): self
    {
        if ('' !== $valeur && (null !== $valeur || '' !== $style)) {
            $this->cases[$ligne][Feuille::numero($colonne)] = [$valeur, $style];
        }

        return $this;
    }

    public function largeur(string $colonne, float $largeur, bool $masquee = false): self
    {
        $this->colonnes[Feuille::numero($colonne)] = [$largeur, $masquee];

        return $this;
    }

    public function masquerLigne(int $ligne): self
    {
        $this->lignesMasquees[$ligne] = true;

        return $this;
    }

    /** Lignes et colonnes figées avant cette case : « D3 » */
    public function figer(string $case): self
    {
        $this->fige = $case;

        return $this;
    }

    public function fusionner(string $plage): self
    {
        $this->fusions[] = $plage;

        return $this;
    }

    /** @param list<string> $valeurs sans virgule ni guillemet */
    public function proposer(string $plage, array $valeurs): self
    {
        $this->listes[] = [$plage, $valeurs];

        return $this;
    }
}
