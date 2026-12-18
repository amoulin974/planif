<?php

namespace App\Enum;

/** Type d'enseignement d'un type de séance ou d'un découpage (donnée type_seance_module, nature_decoupage). */
enum NatureSeance: string
{
    case CM = 'CM';
    case TD = 'TD';
    case TP = 'TP';
    case Controle = 'Contrôle';

    /** Les promotions d'un module commun sont réunies d'office pour ces natures (3.4.6). */
    public function reunieParDefaut(): bool
    {
        return self::CM === $this || self::Controle === $this;
    }
}
