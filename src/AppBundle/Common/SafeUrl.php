<?php

namespace AppBundle\Common;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Build options for one fresh cURL handle. Never reuse the handle across hops.
 */
class SafeUrl
{
    const PORTS = ['http' => 80, 'https' => 443];

    const RESERVED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8',
        '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    // Only global unicast IPv6, excluding special-purpose and transition ranges.
    const RESERVED_V6 = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];

    private static function isValidHttpOrigin($parts, $scheme, $host)
    {
        if (empty($host) || !isset(self::PORTS[$scheme])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return !isset($parts['port']) || self::PORTS[$scheme] === $parts['port'];
    }

    public static function parse($url)
    {
        if (!is_string($url) || strlen($url) > 8192 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new \InvalidArgumentException('Invalid URL');
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (!self::isValidHttpOrigin($parts, $scheme, $host)) {
            throw new \InvalidArgumentException('Invalid HTTP origin');
        }

        // Require a canonical IP literal or a fully qualified ASCII hostname.
        $literal = '[' === $host[0] ? substr($host, 1, -1) : $host;
        if (filter_var($literal, FILTER_VALIDATE_IP, '[' === $host[0] ? FILTER_FLAG_IPV6 : FILTER_FLAG_IPV4)) {
            self::requirePublicIp($literal);
        } elseif (strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/D', $host)) {
            throw new \InvalidArgumentException('Invalid hostname');
        }

        $parts['scheme'] = $scheme;
        $parts['host'] = $host;
        $parts['port'] = self::PORTS[$scheme];

        return $parts;
    }

    /**
     * Mock requests target a fixed developer origin, never an arbitrary remote URL.
     */
    public static function requireLocalPath($path)
    {
        if (!is_string($path) || !preg_match('~^/(?!/)[^\x00-\x20\x7f\\\\#]*$~D', $path)) {
            throw new \InvalidArgumentException('Expected a local application path');
        }

        return $path;
    }

    public static function curlOptions($url)
    {
        $parts = self::parse($url);
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        $host = $parts['host'];
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return $options;
        }

        $addresses = static::lookup($host);
        if (empty($addresses)) {
            throw new \InvalidArgumentException('Unresolved hostname');
        }

        foreach ($addresses as $ip) {
            self::requirePublicIp($ip);
        }
        $ip = reset($addresses);
        $address = false === strpos($ip, ':') ? $ip : '['.$ip.']';
        $options[CURLOPT_RESOLVE] = [$host.':'.$parts['port'].':'.$address];

        return $options;
    }

    protected static function lookup($host)
    {
        $records = @dns_get_record($host.'.', DNS_A | DNS_AAAA);
        if (!$records) {
            return [];
        }

        return array_merge(array_column($records, 'ip'), array_column($records, 'ipv6'));
    }

    private static function requirePublicIp($ip)
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !IpUtils::checkIp($ip, self::RESERVED_V4)) {
            return;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && IpUtils::checkIp($ip, '2000::/3')
            && !IpUtils::checkIp($ip, self::RESERVED_V6)) {
            return;
        }

        throw new \InvalidArgumentException('Expected a public IP address');
    }
}
