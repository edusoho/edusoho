<?php

namespace AppBundle\Component\File;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\UriInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Only pass an ESCloud SDK download URL issued after checking the user's access.
 */
class CloudAttachmentResponse
{
    private $client;

    public function __construct(ClientInterface $client = null)
    {
        $this->client = $client ?: new Client();
    }

    public function create(Request $request, $cloudUrl, $filename = null)
    {
        $range = $request->headers->get('Range');
        if (null !== $range && !preg_match('/^bytes=(?:[0-9]+-[0-9]*|-[0-9]+)$/D', $range)) {
            return new Response('', 416);
        }

        // Release the session before streaming so other requests can continue.
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $request->getSession()->save();
        }

        try {
            $upstream = $this->open($cloudUrl, $range, $request->isMethod('HEAD'));
        } catch (\Exception $e) {
            // The transport exception may contain the signed URL.
            return new Response('', 502);
        }
        if (!$upstream || !in_array($upstream->getStatusCode(), [200, 206], true)) {
            return new Response('', $upstream && 416 === $upstream->getStatusCode() ? 416 : 502);
        }

        $body = $upstream->getBody();
        $response = new StreamedResponse(function () use ($body) {
            try {
                while (!$body->eof() && !connection_aborted()) {
                    $chunk = $body->read(65536);
                    if (false === $chunk || '' === $chunk) {
                        break;
                    }
                    echo $chunk;
                }
            } catch (\RuntimeException $e) {
                // Headers are already sent. Close the partial response without remote details.
            } finally {
                $body->close();
            }
        }, $upstream->getStatusCode(), [
            'Content-Type' => null === $filename ? 'video/mp4' : 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Accel-Buffering' => 'no',
            'Accept-Ranges' => 'bytes',
        ]);
        foreach (['Content-Length', 'Content-Range'] as $header) {
            if ($upstream->hasHeader($header)) {
                $response->headers->set($header, $upstream->getHeaderLine($header));
            }
        }
        if (null !== $filename) {
            $filename = str_replace(['/', '\\', "\r", "\n"], '_', $filename);
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', $filename, 'download'));
        }

        return $response;
    }

    private function isCloudDownloadUri(UriInterface $uri)
    {
        if ('https' !== $uri->getScheme() || null !== $uri->getPort() || '' !== $uri->getUserInfo()) {
            return false;
        }

        return 1 === preg_match('/^(?:[a-z0-9-]+\.)+(?:qiqiuyun|edusoho)\.net$/D', $uri->getHost());
    }

    private function open($url, $range, $head)
    {
        $uri = new Uri($url);
        if ('play.qiqiuyun.net' !== $uri->getHost() || '/sdk_api/download' !== $uri->getPath()) {
            return null;
        }
        // The SDK can redirect to a cloud CDN. Never follow arbitrary locations
        // and never pass through the browser's cookies or authorization headers.
        for ($hop = 0; $hop <= 3; ++$hop) {
            if (!$this->isCloudDownloadUri($uri)) {
                return null;
            }
            $upstream = $this->client->request($head ? 'HEAD' : 'GET', $uri, [
                'allow_redirects' => false,
                'http_errors' => false,
                'stream' => true,
                'decode_content' => false,
                'timeout' => 10,
                'read_timeout' => 30,
                'headers' => $range ? ['Range' => $range] : [],
            ]);
            if (!in_array($upstream->getStatusCode(), [301, 302, 303, 307, 308], true) || !$upstream->hasHeader('Location')) {
                return $upstream;
            }
            $upstream->getBody()->close();
            $uri = UriResolver::resolve($uri, new Uri($upstream->getHeaderLine('Location')));
        }

        return null;
    }
}
