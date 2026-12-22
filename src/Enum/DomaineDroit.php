<?php

namespace App\Enum;

/** Domaines des droits (décidé le 09/12/2026) : planification (étapes 0 à 6) et financier (étapes 7 à 10). */
enum DomaineDroit: string
{
    case Planification = 'planification';
    case Financier = 'financier';
}
