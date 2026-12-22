<?php

namespace App\Security;

use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;

/**
 * Connexion locale : identifiant et mot de passe d'un compte créé par la commande app:compte-local.
 * En attendant le CAS de l'université (désactivé, injoignable depuis l'hébergement actuel).
 * Après 5 échecs pour un même identifiant depuis une même adresse, la connexion est bloquée 15 minutes.
 */
class ConnexionLocaleAuthenticator extends AbstractAuthenticator
{
    private const ESSAIS = 5;
    private const BLOCAGE = 900;

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'cache.connexion')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return 'connexion' === $request->attributes->get('_route') && $request->isMethod('POST') && $request->request->has('identifiant');
    }

    private function cle(Request $request): string
    {
        return 'connexion_locale_' . hash('sha256', mb_strtolower((string) $request->request->get('identifiant')) . '|' . $request->getClientIp());
    }

    public function authenticate(Request $request): Passport
    {
        $essais = $this->cache->getItem($this->cle($request));
        if ($essais->isHit() && $essais->get() >= self::ESSAIS) {
            throw new CustomUserMessageAuthenticationException('Trop d\'essais : réessayez dans 15 minutes.');
        }
        $identifiant = trim((string) $request->request->get('identifiant'));

        return new Passport(
            new UserBadge($identifiant),
            new PasswordCredentials((string) $request->request->get('mot_de_passe')),
            [new CsrfTokenBadge('authenticate', (string) $request->request->get('_csrf_token'))],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $this->cache->deleteItem($this->cle($request));
        $p = $token->getUser();
        if ($p instanceof Personne) {
            $p->setDerniereConnexion(new \DateTimeImmutable());
            $this->em->flush();
        }

        return new RedirectResponse($this->urls->generate('accueil'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $essais = $this->cache->getItem($this->cle($request));
        $essais->set(($essais->isHit() ? $essais->get() : 0) + 1)->expiresAfter(self::BLOCAGE);
        $this->cache->save($essais);
        // même message pour un identifiant inconnu et un mauvais mot de passe
        $message = $exception instanceof CustomUserMessageAuthenticationException ? strtr($exception->getMessageKey(), $exception->getMessageData()) : 'Identifiant ou mot de passe incorrect.';
        $request->getSession()->getFlashBag()->add('erreur', $message);

        return new RedirectResponse($this->urls->generate('connexion'));
    }
}
