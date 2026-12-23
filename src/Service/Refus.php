<?php

namespace App\Service;

/** Enregistrement refusé : message pour la personne, statut HTTP, et de quoi l'aider (champ en cause, valeur actuelle, lien). */
final class Refus extends \DomainException
{
    /** @param array<string, mixed> $details */
    public function __construct(string $message, public readonly int $statut = 422, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
