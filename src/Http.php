<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use RuntimeException;

/**
 * A GET request over HTTPS from the web server, with curl if PHP has it.
 */
final class Http
{
    public const USER_AGENT = 'webtrees module dna4webtrees';

    public static function get(string $url, int $timeout = 180): string
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);

            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_USERAGENT      => self::USER_AGENT,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            ]);

            $body   = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

            if (!is_string($body) || $status !== 200) {
                throw new RuntimeException('The download failed (HTTP ' . $status . ').');
            }

            return $body;
        }

        $context = stream_context_create(['http' => ['timeout' => $timeout, 'user_agent' => self::USER_AGENT]]);
        $body    = @file_get_contents($url, false, $context);

        if (!is_string($body)) {
            throw new RuntimeException('The download failed.');
        }

        return $body;
    }
}
