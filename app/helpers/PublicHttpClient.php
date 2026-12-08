<?php

require_once __DIR__ . '/HttpUrl.php';

/** Fetch small public HTTP responses without allowing local-network access. */
class PublicHttpClient {
    public function get($url, $maxBytes) {
        $deadline = microtime(true) + 15;
        for ($hop = 0; $hop <= 3; $hop++) {
            $parts = HttpUrl::validate($url);
            $host = trim($parts['host'], '[]');
            $addresses = $this->resolve($host);
            if (!$addresses) {
                throw new RuntimeException('HTTP host could not be resolved');
            }
            foreach ($addresses as $address) {
                if (!HttpUrl::isPublicAddress($address)) {
                    throw new RuntimeException('HTTP host is not a public address');
                }
            }
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new RuntimeException('Subcommand HTTP timeout');
            }
            $result = $this->request($url, $parts, $addresses[0], $maxBytes, $remaining);
            if (in_array($result['status'], array(301, 302, 303, 307, 308), true)) {
                if ($hop === 3 || $result['location'] === '') {
                    throw new RuntimeException('Too many or invalid HTTP redirects');
                }
                $url = HttpUrl::redirect($url, $result['location']);
                continue;
            }
            if ($result['status'] < 200 || $result['status'] >= 300) {
                throw new RuntimeException('Subcommand HTTP request failed');
            }
            return $result['body'];
        }
    }

    protected function resolve($host) {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return array($host);
        }
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = array();
        foreach ($records ?: array() as $record) {
            if (isset($record['ip'])) {
                $addresses[] = $record['ip'];
            } elseif (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }
        return array_values(array_unique($addresses));
    }

    protected function request($url, $parts, $address, $maxBytes, $seconds) {
        $body = '';
        $location = '';
        $headerBytes = 0;
        $tooLarge = false;
        $host = trim($parts['host'], '[]');
        $port = isset($parts['port']) ? $parts['port'] :
            (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        $handle = curl_init($url);
        $options = array(
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT_MS => min(3000, (int) ($seconds * 1000)),
            CURLOPT_TIMEOUT_MS => max(1, (int) ($seconds * 1000)),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'YubNub subcommand fetcher',
            CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$body, &$tooLarge, $maxBytes) {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION => function ($handle, $header) use (&$location, &$headerBytes) {
                $headerBytes += strlen($header);
                if ($headerBytes > 32768) {
                    return 0;
                }
                if (stripos($header, 'HTTP/') === 0) {
                    $location = '';
                } elseif (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                }
                return strlen($header);
            }
        );
        // Pin DNS to the checked address while retaining the hostname for TLS/SNI.
        if (!filter_var($host, FILTER_VALIDATE_IP)) {
            $options[CURLOPT_RESOLVE] = array($host . ':' . $port . ':' .
                (strpos($address, ':') !== false ? '[' . $address . ']' : $address));
        }
        curl_setopt_array($handle, $options);
        $ok = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        if ($ok === false) {
            throw new RuntimeException($tooLarge ? 'Subcommand response exceeds size limit' :
                'Subcommand HTTP request failed');
        }
        return array('status' => $status, 'location' => $location, 'body' => $body);
    }
}
