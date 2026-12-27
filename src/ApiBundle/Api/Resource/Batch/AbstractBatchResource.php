<?php

namespace ApiBundle\Api\Resource\Batch;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\User\UserException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

abstract class AbstractBatchResource extends AbstractResource
{
    const MAX_BATCH_SIZE = 100;

    protected function assertSuperAdmin()
    {
        $currentUser = $this->getCurrentUser();
        if (empty($currentUser) || !$currentUser->isSuperAdmin()) {
            throw UserException::PERMISSION_DENIED();
        }
    }

    /**
     * @return array
     */
    protected function getBatchItems(ApiRequest $request)
    {
        $httpRequest = $request->getHttpRequest();
        if (empty($httpRequest)) {
            throw $this->invalidJsonException();
        }

        $contentType = $httpRequest->headers->get('Content-Type');
        if (empty($contentType) || !$this->isJsonContentType($contentType)) {
            throw $this->invalidJsonException();
        }

        $items = json_decode($httpRequest->getContent(), false);
        if (JSON_ERROR_NONE !== json_last_error()) {
            throw $this->invalidJsonException();
        }

        if (!is_array($items)) {
            throw $this->invalidArgumentException();
        }

        $count = count($items);
        if ($count < 1 || $count > self::MAX_BATCH_SIZE) {
            throw $this->invalidArgumentException();
        }

        return array_values($items);
    }

    protected function extractItemFields($item, array $allowedFields, array $fieldTypes = [])
    {
        if (!$item instanceof \stdClass) {
            throw $this->invalidArgumentException();
        }

        $fields = get_object_vars($item);
        foreach (array_keys($fields) as $field) {
            if (!in_array($field, $allowedFields, true)) {
                throw $this->invalidArgumentException();
            }
        }

        foreach ($fieldTypes as $field => $type) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }

            if ('string' === $type && !is_string($fields[$field])) {
                throw $this->invalidArgumentException();
            }

            if ('int' === $type && !is_int($fields[$field])) {
                throw $this->invalidArgumentException();
            }
        }

        return $fields;
    }

    protected function processBatchItems(array $items, \Closure $processor)
    {
        $results = [];
        foreach ($items as $index => $item) {
            try {
                $data = $processor($item, $index);
                $results[] = [
                    'index' => $index,
                    'success' => true,
                    'data' => $data,
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'index' => $index,
                    'success' => false,
                    'error' => $this->convertItemException($e),
                ];
            }
        }

        return $results;
    }

    protected function methodNotAllowedException()
    {
        return new MethodNotAllowedHttpException(
            ['POST'],
            'exception.common_not_allowed_method',
            null,
            ErrorCode::METHOD_NOT_ALLOWED
        );
    }

    protected function invalidJsonException()
    {
        return new BadRequestHttpException(
            '请求体不是合法的 JSON，或未设置 Content-Type: application/json。',
            null,
            ErrorCode::BAD_REQUEST
        );
    }

    protected function invalidArgumentException($message = '请求参数不正确。')
    {
        return new BadRequestHttpException($message, null, ErrorCode::INVALID_ARGUMENT);
    }

    private function isJsonContentType($contentType)
    {
        $parts = explode(';', $contentType, 2);

        return 'application/json' === strtolower(trim($parts[0]));
    }

    private function convertItemException(\Throwable $e)
    {
        if ($e instanceof HttpExceptionInterface) {
            $code = (int) $e->getCode();
            if ($code <= 0) {
                $statusCode = (int) $e->getStatusCode();
                if ($statusCode >= 500) {
                    $code = ErrorCode::INTERNAL_SERVER_ERROR;
                } elseif (400 === $statusCode) {
                    $code = ErrorCode::INVALID_ARGUMENT;
                } else {
                    $code = $statusCode;
                }
            }

            return [
                'code' => $code,
                'message' => $this->translate($e->getMessage()),
            ];
        }

        $this->logItemException($e);

        return [
            'code' => ErrorCode::INTERNAL_SERVER_ERROR,
            'message' => $this->translate('Internal server error'),
        ];
    }

    private function logItemException(\Throwable $e)
    {
        if (empty($this->biz['logger'])) {
            return;
        }

        $this->biz['logger']->error('Batch API item failed', [
            'exception' => get_class($e),
            'code' => $e->getCode(),
        ]);
    }

    private function translate($message)
    {
        $translator = $this->container->get('translator');

        return $translator ? $translator->trans($message) : $message;
    }
}
