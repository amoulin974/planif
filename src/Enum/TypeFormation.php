<?php

namespace App\Enum;

/** Type d'une formation (type_formation, 1.1.2). */
enum TypeFormation: string
{
    case But = 'BUT';
    case LicencePro = 'Licence professionnelle';
    case Du = 'DU';
    case Autre = 'Autre';
}
