<?php

/** URL policy for browser embeddings and server-side HTTP requests. */
class HttpUrl {
    public static function validate($url) {
        if (!is_string($url) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new InvalidArgumentException('Invalid HTTP URL');
        }
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) ||
                !in_array(strtolower($parts['scheme']), array('http', 'https'), true) ||
                isset($parts['user']) || isset($parts['pass']) ||
                !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Only absolute HTTP/HTTPS URLs are allowed');
        }
        return $parts;
    }

    public static function isPublicAddress($address) {
        $packed = @inet_pton($address);
        if ($packed === false) {
            return false;
        }
        // Accept only global unicast IPv6, excluding transition and special ranges.
        if (strlen($packed) === 16) {
            if (!self::inRange($address, '2000::', 3)) {
                return false;
            }
            foreach (array(array('2001::', 23), array('2001:db8::', 32),
                    array('2002::', 16), array('3fff::', 20)) as $range) {
                if (self::inRange($address, $range[0], $range[1])) {
                    return false;
                }
            }
            return true;
        }
        foreach (array(array('0.0.0.0', 8), array('10.0.0.0', 8),
                array('100.64.0.0', 10), array('127.0.0.0', 8),
                array('169.254.0.0', 16), array('172.16.0.0', 12),
                array('192.0.0.0', 24), array('192.0.2.0', 24),
                array('192.88.99.0', 24), array('192.168.0.0', 16),
                array('198.18.0.0', 15), array('198.51.100.0', 24),
                array('203.0.113.0', 24), array('224.0.0.0', 3)) as $range) {
            if (self::inRange($address, $range[0], $range[1])) {
                return false;
            }
        }
        return true;
    }

    private static function inRange($address, $network, $bits) {
        $address = inet_pton($address);
        $network = inet_pton($network);
        $bytes = intdiv($bits, 8);
        $remaining = $bits % 8;
        return substr($address, 0, $bytes) === substr($network, 0, $bytes) &&
            (!$remaining || ((ord($address[$bytes]) ^ ord($network[$bytes])) >> (8 - $remaining)) === 0);
    }

    public static function redirect($base, $location) {
        if ($location === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $location)) {
            throw new InvalidArgumentException('Invalid HTTP redirect');
        }
        $parts = self::validate($base);
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $location)) {
            self::validate($location);
            return $location;
        }
        if (strpos($location, '//') === 0) {
            $url = $parts['scheme'] . ':' . $location;
        } else {
            $origin = $parts['scheme'] . '://' . $parts['host'] .
                (isset($parts['port']) ? ':' . $parts['port'] : '');
            $path = isset($parts['path']) ? $parts['path'] : '/';
            if ($location[0] === '?') {
                $url = $origin . $path . $location;
            } elseif ($location[0] === '#') {
                $url = preg_replace('/#.*$/', '', $base) . $location;
            } else {
                $url = $origin . ($location[0] === '/' ? $location :
                    substr($path, 0, strrpos($path, '/') + 1) . $location);
            }
        }
        self::validate($url);
        return $url;
    }
}
