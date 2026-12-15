<?php

namespace Lle\PdfGeneratorBundle\Tests\Controller\Fixtures;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * What a controller of the bundle asks the container, without the kernel: granted roles, CSRF tokens, session (flash
 * messages). The tests call the actions directly, as the router would, with a Request.
 */
final class ControllerContext
{
    public const TOKEN = 'valid-token';

    public readonly RequestStack $requests;

    public readonly Session $session;

    /** @param list<string> $roles roles the user has */
    public function __construct(private array $roles = [])
    {
        $this->session = new Session(new MockArraySessionStorage());
        $this->requests = new RequestStack();
    }

    public function install(AbstractController $controller): AbstractController
    {
        $checker = $this->createChecker();
        $tokens = new class () implements CsrfTokenManagerInterface {
            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, ControllerContext::TOKEN);
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return $this->getToken($tokenId);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return $token->getValue() === ControllerContext::TOKEN;
            }
        };

        $controller->setContainer(new ServiceLocator([
            'security.authorization_checker' => fn () => $checker,
            'security.token_storage' => fn () => new TokenStorage(),
            'security.csrf.token_manager' => fn () => $tokens,
            'request_stack' => fn () => $this->requests,
        ]));

        return $controller;
    }

    /**
     * A request on the host app.example.com, with the session (needed by the flash messages).
     *
     * @param array<string, mixed> $parameters
     * @param array<string, string> $server
     */
    public function request(string $method = 'GET', array $parameters = [], array $server = []): Request
    {
        $request = Request::create('https://app.example.com/pdfmodel/x', $method, $parameters, [], [], $server);
        $request->setSession($this->session);
        $this->requests->push($request);

        return $request;
    }

    /** @return list<string> flash messages of a type, read once */
    public function flashes(string $type): array
    {
        return $this->session->getFlashBag()->get($type);
    }

    private function createChecker(): AuthorizationCheckerInterface
    {
        $roles = $this->roles;

        return new class ($roles) implements AuthorizationCheckerInterface {
            /** @param list<string> $roles */
            public function __construct(private array $roles)
            {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                return in_array($attribute, $this->roles, true);
            }
        };
    }
}
