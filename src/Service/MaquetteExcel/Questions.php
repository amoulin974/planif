<?php

namespace App\Service\MaquetteExcel;

/**
 * Points d'un fichier qui demandent une réponse (UC-3) : l'outil propose une correction, la première des réponses possibles.
 * Tant que la personne n'a pas répondu, c'est elle qui sert à montrer le résultat ; rien n'est importé sans réponse.
 */
final class Questions
{
    /** @var array<string, array{id: string, titre: string, probleme: string, choix: list<array{0: string, 1: string}>, reponse: ?string}> */
    private array $l = [];

    /** @param array<string, string> $reponses */
    public function __construct(private readonly array $reponses)
    {
    }

    /** @param array<string, string> $choix réponse => libellé ; la première est proposée */
    public function poser(string $quoi, string $titre, string $probleme, array $choix): string
    {
        // la réponse vaut pour cette question-là : si le problème ou les choix changent, on la repose
        $id = substr(hash('xxh128', $quoi . '|' . $titre . '|' . implode('|', array_keys($choix))), 0, 16);
        $r = $this->reponses[$id] ?? null;
        $r = null !== $r && isset($choix[$r]) ? $r : null;
        $this->l[$id] = ['id' => $id, 'titre' => $titre, 'probleme' => $probleme, 'choix' => array_map(null, array_map(strval(...), array_keys($choix)), array_values($choix)), 'reponse' => $r];

        return $r ?? (string) array_key_first($choix);
    }

    /** @return list<array{id: string, titre: string, probleme: string, choix: list<array{0: string, 1: string}>, reponse: ?string}> */
    public function liste(): array
    {
        return array_values($this->l);
    }

    public function reste(): int
    {
        return \count(array_filter($this->l, static fn ($q) => null === $q['reponse']));
    }
}
