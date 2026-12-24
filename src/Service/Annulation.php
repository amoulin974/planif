<?php

namespace App\Service;

use App\Entity\Personne;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * De quoi annuler la dernière action (« Annuler » dans le message qui la suit) : gardé dans la session de la personne,
 * jamais envoyé au navigateur, qui n'en reçoit que le jeton. Ne sert qu'une fois ; l'annulation revérifie droits et état.
 */
class Annulation
{
    private const CLE = 'annulations';
    private const GARDEES = 10;

    public function __construct(private readonly RequestStack $requetes)
    {
    }

    /** @param array<string, mixed> $donnees valeurs simples seulement (pas d'entité) */
    public function garder(Personne $moi, string $genre, array $donnees): string
    {
        $s = $this->requetes->getSession();
        $jeton = 'a' . bin2hex(random_bytes(8));
        $s->set(self::CLE, \array_slice([...$s->get(self::CLE, []), $jeton => ['qui' => $moi->getId(), 'genre' => $genre, 'donnees' => $donnees]], -self::GARDEES, null, true));

        return $jeton;
    }

    /** @return array{genre: string, donnees: array<string, mixed>} */
    public function prendre(Personne $moi, string $jeton): array
    {
        $x = $this->requetes->getSession()->get(self::CLE, [])[$jeton] ?? null;
        if (!$x || $x['qui'] !== $moi->getId()) {
            throw new Refus('Cette action ne peut plus être annulée.', 409);
        }

        return ['genre' => $x['genre'], 'donnees' => $x['donnees']];
    }

    public function oublier(string $jeton): void
    {
        $s = $this->requetes->getSession();
        $l = $s->get(self::CLE, []);
        unset($l[$jeton]);
        $s->set(self::CLE, $l);
    }
}
