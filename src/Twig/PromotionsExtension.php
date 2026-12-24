<?php

namespace App\Twig;

use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Adresses et jeton dont promotions.js a besoin, dans les écrans « Formations » et « Promotions ». Un lien vers un écran pas encore réalisé est vide, et ne s'affiche pas. */
class PromotionsExtension extends AbstractExtension
{
    public function __construct(private readonly UrlGeneratorInterface $url, private readonly CsrfTokenManagerInterface $jetons)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('promotions_ecran', $this->ecran(...))];
    }

    /** @return array{jeton: string, urls: array<string, string>, liens: array<string, string>} les liens avec un identifiant finissent par 0, remplacé dans le navigateur */
    public function ecran(): array
    {
        $urls = [];
        foreach (['champ', 'etat', 'maquette', 'creer', 'completer', 'supprimer', 'annuler', 'decoupages', 'semaine'] as $a) {
            $urls[$a] = $this->url->generate("promotions_$a");
        }

        return ['jeton' => $this->jetons->getToken('promotions')->getValue(), 'urls' => $urls, 'liens' => [
            'promotion' => $this->lien('promotion', ['id' => 0]), 'formations' => $this->lien('formations'),
            'modules' => $this->lien('modules_creer'), 'module' => $this->lien('module', ['id' => 0]),
            'maquettes' => $this->lien('maquettes'), 'maquette' => $this->lien('maquette', ['id' => 0]),
        ]];
    }

    private function lien(string $route, array $p = []): string
    {
        try {
            return $this->url->generate($route, $p);
        } catch (ExceptionInterface) {
            return '';
        }
    }
}
