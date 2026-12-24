<?php

namespace App\Security;

use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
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
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Connexion de démonstration (APP_DEMO=1) : on choisit une personne fictive, sans mot de passe.
 * Refusée si APP_DEMO n'est pas activé ; en production, connexion locale ou CAS de l'université (0.1.1).
 */
class ConnexionDemoAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(bool:APP_DEMO)%')]
        private readonly bool $demo,
        private readonly TraceConnexions $trace,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return 'connexion' === $request->attributes->get('_route') && $request->isMethod('POST') && $request->request->has('login');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        if (!$this->demo) {
            throw new CustomUserMessageAuthenticationException('La connexion de démonstration est désactivée.');
        }
        $login = (string) $request->request->get('login');

        return new SelfValidatingPassport(new UserBadge($login), [new CsrfTokenBadge('authenticate', (string) $request->request->get('_csrf_token'))]);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $p = $token->getUser();
        if ($p instanceof Personne) {
            $p->setDerniereConnexion(new \DateTimeImmutable());
            $this->em->flush();
            $this->trace->noter($p->getUserIdentifier(), 'démonstration', true, $p);
        }

        return new RedirectResponse($this->urls->generate('accueil'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $request->getSession()->getFlashBag()->add('erreur', $exception->getMessageKey() === 'Invalid credentials.' ? 'Connexion refusée.' : strtr($exception->getMessageKey(), $exception->getMessageData()));

        return new RedirectResponse($this->urls->generate('connexion'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->urls->generate('connexion'));
    }
}
