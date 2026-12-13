<?php

namespace ApiBundle\Api;

use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;

class ApiRequest
{
    /**
     * @var ParameterBag
     */
    public $query;

    /**
     * @var ParameterBag
     */
    public $request;

    /**
     * @var HeaderBag
     */
    public $headers;

    private $pathInfo;

    private $method;

    private $httpRequest;
    private $attributes;

    public function __construct($pathInfo, $method, $query = array(), $request = array(), $headers = null, $httpRequest = null, array $attributes = [])
    {
        $this->pathInfo = $pathInfo;
        $this->method = $method;
        $this->headers = $headers;

        if ($query instanceof ParameterBag) {
            $this->query = $query;
        } else {
            $this->query = new ParameterBag($query);
        }

        if ($request instanceof ParameterBag) {
            $this->request = $request;
        } else {
            $this->request = new ParameterBag($request);
        }

        $this->httpRequest = $httpRequest;
        $this->attributes = $attributes;
    }

    public function getPathInfo()
    {
        return $this->pathInfo;
    }

    public function getMethod()
    {
        return $this->method;
    }

    /**
     * @return Request
     */
    public function getHttpRequest()
    {
        return $this->httpRequest;
    }

    public function getAttribute($key)
    {
        return $this->attributes[$key] ?? null;
    }
}
