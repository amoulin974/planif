<?php

namespace App\Enum;

/** Ouverte, fermée (lecture seule pour les enseignants, 1.2.8) ou verrouillée (lecture seule pour tous, 1.2.9). */
enum EtatPromotion: string
{
    case Ouverte = 'ouverte';
    case Fermee = 'fermée';
    case Verrouillee = 'verrouillée';
}
