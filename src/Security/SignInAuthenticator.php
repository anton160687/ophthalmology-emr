<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class SignInAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function supports(Request $request): bool
    {
        return $request->attributes->get('_route') === 'api_login';
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $data = $request->toArray();
        } catch (JsonException $error) {
            throw new BadCredentialsException('Invalid credentials.', 0, $error);
        }

        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;
        $csrf = $data['csrf'] ?? null;
        if (!is_string($email) || trim($email) === '' || strlen($email) > 180
            || !is_string($password) || $password === '' || strlen($password) > 256 || !is_string($csrf)) {
            throw new BadCredentialsException();
        }

        return new Passport(
            new UserBadge(strtolower(trim($email))),
            new PasswordCredentials($password),
            [new CsrfTokenBadge('login', $csrf)],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): JsonResponse
    {
        return new JsonResponse(null, 204);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            return new JsonResponse(['message' => 'Too many sign-in attempts. Try again in a minute.'], 429);
        }

        return new JsonResponse(['message' => 'Sign-in failed. Check your credentials or reload the page.'], 401);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return new JsonResponse(['message' => 'Sign in to continue.'], 401);
    }
}
