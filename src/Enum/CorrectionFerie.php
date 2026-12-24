<?php

namespace App\Enum;

/** correction_ferie (1.3.2) : seuls les écarts avec le calendrier calculé sont enregistrés. */
enum CorrectionFerie: string
{
    case Retire = 'retiré';
    case Ajoute = 'ajouté';
}
