<?php

namespace App\Enum;

/** etat_annee (11.1). */
enum EtatAnnee: string
{
    case EnPreparation = 'en préparation';
    case Active = 'active';
    case Close = 'close';
}
