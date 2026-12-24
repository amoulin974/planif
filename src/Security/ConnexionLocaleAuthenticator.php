<?php

namespace App\Security;

use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;

/**
 * Connexion locale : identifiant et mot de passe d'un compte créé par la commande app:compte-local.
 * En attendant le CAS de l'université (désactivé, injoignable depuis l'hébergement actuel).
 * Après 5 échecs pour un même identifiant depuis une même adresse, la connexion est bloquée 15 minutes ;
 * aussi après 30 échecs depuis une adresse, ou 50 sur un même compte, toutes adresses confondues.
 * L'identifiant n'a qu'une forme (minuscules, sans espace ni accent) : une variante ne contourne pas le blocage.
 */
class ConnexionLocaleAuthenticator extends AbstractAuthenticator
{
    private const FORME = '/^[a-z0-9._-]{2,50}$/D';
    /** Échecs permis, par clé de comptage */
    private const ESSAIS = ['paire' => 5, 'adresse' => 30, 'compte' => 50];
    private const BLOCAGE = 900;

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'cache.connexion')]
        private readonly CacheItemPoolInterface $cache,
        private readonly PasswordHasherFactoryInterface $hachage,
        private readonly TraceConnexions $trace,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return 'connexion' === $request->attributes->get('_route') && $request->isMethod('POST') && $request->request->has('identifiant');
    }

    private static function identifiant(Request $request): string
    {
        return strtolower(trim((string) $request->request->get('identifiant')));
    }

    /** @return array<string, string> */
    private static function cles(Request $request): array
    {
        [$id, $ip] = [self::identifiant($request), (string) $request->getClientIp()];

        return array_map(static fn (string $x) => 'connexion_locale_' . hash('sha256', $x), ['paire' => "$id|$ip", 'adresse' => "|$ip", 'compte' => "$id|"]);
    }

    public function authenticate(Request $request): Passport
    {
        foreach (self::cles($request) as $quoi => $cle) {
            $essais = $this->cache->getItem($cle);
            if ($essais->isHit() && $essais->get() >= self::ESSAIS[$quoi]) {
                throw new CustomUserMessageAuthenticationException('Trop d\'essais : réessayez dans 15 minutes.');
            }
        }
        $mdp = (string) $request->request->get('mot_de_passe');
        $chercher = function (string $id) use ($mdp): Personne {
            $p = preg_match(self::FORME, $id) ? $this->em->getRepository(Personne::class)->findOneBy(['loginCas' => $id]) : null;
            if (!$p?->getPassword()) {
                // même durée que pour un vrai compte : le temps de réponse ne dit pas quels identifiants existent
                $this->hachage->getPasswordHasher(Personne::class)->hash(mb_substr($mdp, 0, 1000));
                throw new UserNotFoundException();
            }

            return $p;
        };

        return new Passport(
            new UserBadge(self::identifiant($request) ?: '-', $chercher),
            new PasswordCredentials($mdp),
            [new CsrfTokenBadge('authenticate', (string) $request->request->get('_csrf_token'))],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $this->cache->deleteItem(self::cles($request)['paire']);
        $p = $token->getUser();
        if ($p instanceof Personne) {
            $p->setDerniereConnexion(new \DateTimeImmutable());
            $this->em->flush();
            $this->trace->noter(self::identifiant($request), 'compte local', true, $p);
        }

        return new RedirectResponse($this->urls->generate('accueil'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $bloque = $exception instanceof CustomUserMessageAuthenticationException;
        if (!$bloque) { // déjà bloqué : rien à compter, rien à écrire
            foreach (self::cles($request) as $cle) {
                $essais = $this->cache->getItem($cle);
                $essais->set(($essais->isHit() ? $essais->get() : 0) + 1)->expiresAfter(self::BLOCAGE);
                $this->cache->save($essais);
            }
            $this->trace->noter(self::identifiant($request), 'compte local', false);
        }
        // même message pour un identifiant inconnu et un mauvais mot de passe
        $message = $bloque ? strtr($exception->getMessageKey(), $exception->getMessageData()) : 'Identifiant ou mot de passe incorrect.';
        $request->getSession()->getFlashBag()->add('erreur', $message);

        return new RedirectResponse($this->urls->generate('connexion'));
    }
}
