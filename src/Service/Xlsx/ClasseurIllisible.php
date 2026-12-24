<?php

namespace App\Service\Xlsx;

/** Le fichier n'est pas un classeur lisible, ou il dépasse les limites ; le message s'affiche à la personne. */
final class ClasseurIllisible extends \RuntimeException
{
}
