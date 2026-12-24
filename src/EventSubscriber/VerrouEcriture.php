<?php

namespace App\EventSubscriber;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Une écriture à la fois (T1) : « comparer la valeur enregistrée, puis écrire » ne vaut que si personne n'écrit entre les deux.
 * Le verrou est pris avant que l'action ne lise la base et rendu avec la réponse ; il tombe seul si la connexion à la base se ferme.
 * Les écritures durent quelques millisecondes ; un import de classeur peut faire attendre les autres quelques secondes.
 * SQLite (tests) n'a pas ce verrou : tests/concurrence.py le vérifie sur MariaDB.
 */
final class VerrouEcriture implements EventSubscriberInterface
{
    /** Appels du navigateur qui ne modifient aucune donnée partagée */
    private const SANS_VERROU = ['module_etat', 'modules_filtres', 'annee_choisir', 'enseignants_chercher'];
    private const ATTENTE = 10;

    private bool $pris = false;

    public function __construct(private readonly Connection $cx)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => ['prendre', 100], KernelEvents::RESPONSE => ['rendre', -100]];
    }

    private function nom(): string
    {
        return 'planif-' . substr(hash('sha256', (string) $this->cx->getDatabase()), 0, 16); // le verrou vaut pour tout le serveur MariaDB
    }

    public function prendre(ControllerEvent $event): void
    {
        $r = $event->getRequest();
        if (!$event->isMainRequest() || $r->isMethodSafe() || \in_array($r->attributes->get('_route'), self::SANS_VERROU, true)
            || !$this->cx->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }
        if (1 === (int) $this->cx->fetchOne('SELECT GET_LOCK(?, ?)', [$this->nom(), self::ATTENTE])) {
            $this->pris = true;

            return;
        }
        $event->setController(static fn () => new JsonResponse(['erreur' => 'Trop d\'enregistrements en même temps : rien n\'est enregistré, recommencez.'], 503));
    }

    public function rendre(ResponseEvent $event): void
    {
        if ($this->pris && $event->isMainRequest()) {
            $this->pris = false;
            $this->cx->fetchOne('SELECT RELEASE_LOCK(?)', [$this->nom()]);
        }
    }
}
