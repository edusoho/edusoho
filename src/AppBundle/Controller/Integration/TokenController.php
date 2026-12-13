<?php

namespace AppBundle\Controller\Integration;

use AppBundle\Controller\BaseController;
use AppBundle\Integration\ServiceSignature;
use Firebase\JWT\JWT;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class TokenController extends BaseController
{
    public function assertionAction(Request $request)
    {
        if (!$this->getParameter('lms_integration_enabled')) {
            return new JsonResponse(['code' => 'INTEGRATION_DISABLED'], 404);
        }

        $sourceToken = $request->headers->get('X-Auth-Token');
        if (!$this->hasSourceToken($sourceToken)) {
            return new JsonResponse(['code' => 'EDUSOHO_TOKEN_REQUIRED', 'loginUrl' => '/login'], 401);
        }
        if (!$this->hasValidTokenSignature($request, $sourceToken)) {
            return new JsonResponse(['code' => 'INVALID_SERVICE_SIGNATURE'], 403);
        }

        $token = $this->getUserService()->getToken('mobile_login', $sourceToken);
        if (!$this->hasMobileLoginToken($token)) {
            return new JsonResponse(['code' => 'EDUSOHO_TOKEN_REQUIRED', 'loginUrl' => '/login'], 401);
        }
        $user = $this->getUserService()->getUser($token['userId']);
        if (empty($user)) {
            return new JsonResponse(['code' => 'EDUSOHO_TOKEN_REQUIRED', 'loginUrl' => '/login'], 401);
        }

        return $this->createTokenAssertionResponse($sourceToken, $token['userId']);
    }

    private function hasSourceToken($sourceToken)
    {
        return is_string($sourceToken) && '' !== $sourceToken;
    }

    private function hasValidTokenSignature(Request $request, $sourceToken)
    {
        $timestamp = (string) $request->headers->get('X-Integration-Timestamp');

        return ServiceSignature::isValid(
            $this->getParameter('secret'),
            $timestamp,
            $request->headers->get('X-Integration-Signature'),
            ServiceSignature::tokenAssertionPayload($timestamp, $sourceToken)
        );
    }

    private function hasMobileLoginToken($token)
    {
        return !empty($token) && !empty($token['userId']);
    }

    private function createTokenAssertionResponse($sourceToken, $userId)
    {
        $now = time();
        $payload = [
            'iss' => 'EDUSOHO',
            'aud' => 'CURRENT_SYSTEM_TOKEN_EXCHANGE',
            'sub' => (string) $userId,
            'token_hash' => hash('sha256', $sourceToken),
            'jti' => bin2hex(random_bytes(16)),
            'iat' => $now,
            'exp' => $now + 60,
        ];
        $key = hash('sha256', "EDUSOHO_SESSION_ASSERTION\n".$this->getParameter('secret'), true);
        $response = new JsonResponse(['assertion' => JWT::encode($payload, $key, 'HS256')]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
