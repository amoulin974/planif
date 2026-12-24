<?php

namespace App\Enum;

/** Modalité d'une étape, d'un élément ou d'une promotion ; « commune » : initiaux et alternants ensemble. */
enum Modalite: string
{
    case Commune = 'commune';
    case Initial = 'initial';
    case Alternance = 'alternance';
}
