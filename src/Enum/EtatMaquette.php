<?php

namespace App\Enum;

/** etat_maquette (2.1.9) ; pour l'instant, toute maquette est votée (23/12/2026). */
enum EtatMaquette: string
{
    case EnProjet = 'en projet';
    case Votee = 'votée';
}
