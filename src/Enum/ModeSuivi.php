<?php

namespace App\Enum;

/** mode_calcul_suivi (2.2.1). */
enum ModeSuivi: string
{
    case Forfait = 'forfait';
    case ParGroupe = 'groupe';
    case ParEtudiant = 'etudiant';
}
