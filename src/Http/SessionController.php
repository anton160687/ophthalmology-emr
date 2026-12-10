<?php

declare(strict_types=1);

namespace App\Http;

use App\Security\Staff;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class SessionController
{
    #[Route('/api/session', name: 'api_session', methods: ['GET'])]
    public function session(#[CurrentUser] ?Staff $staff, CsrfTokenManagerInterface $tokens): JsonResponse
    {
        return new JsonResponse([
            'staff' => $staff === null ? null : ['name' => $staff->name, 'role' => $staff->role],
            'csrf' => $tokens->getToken($staff === null ? 'login' : 'chart-write')->getValue(),
            'logoutCsrf' => $staff === null ? null : $tokens->getToken('logout')->getValue(),
        ]);
    }

    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    #[Route('/api/logout', name: 'api_logout', methods: ['POST'])]
    public function firewallOnly(): never
    {
        throw new \LogicException('The security firewall must handle this route.');
    }
}
