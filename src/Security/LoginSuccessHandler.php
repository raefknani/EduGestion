<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        private RouterInterface $router
    ) {
    }

    public function onAuthenticationSuccess(
        Request $request,
        TokenInterface $token
    ): ?Response {

        $roles = $token->getRoleNames();

        if (in_array('ROLE_ADMIN', $roles, true)) {
    return new RedirectResponse(
        $this->router->generate('app_admin_dashboard')
    );
}

        if (in_array('ROLE_STUDENT', $roles, true)) {
            return new RedirectResponse(
                $this->router->generate('app_student_dashboard')
            );
        }

        if (in_array('ROLE_PROFESSOR', $roles, true)) {
            return new RedirectResponse(
                $this->router->generate('app_professor_dashboard')
            );
        }

        return new RedirectResponse(
            $this->router->generate('app_login')
        );
    }
}