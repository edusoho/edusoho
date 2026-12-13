<?php

namespace ApiBundle\Api\Resource;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Exception\ErrorCode;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;

abstract class RegistrationApiResource extends AbstractResource
{
    protected function assertCsrfToken(ApiRequest $request)
    {
        $token = $request->headers ? (string) $request->headers->get('X-CSRF-Token', '') : '';
        $csrfToken = new CsrfToken('site', $token);

        if (!$this->container->get('security.csrf.token_manager')->isTokenValid($csrfToken)) {
            throw new AccessDeniedHttpException('exception.form.expire', null, ErrorCode::CSRF_TOKEN_INVALID);
        }
    }
}
