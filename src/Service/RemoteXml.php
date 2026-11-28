<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Utility\Xml;

/**
 * Fetches and parses remote XML documents (B3 status files, RSS feeds) with a short timeout and a small cache,
 * so a slow or dead remote server cannot hang the page.
 */
class RemoteXml
{
    /**
     * @param string $url http(s) URL
     * @param string $cacheConfig Cache configuration for the response body
     * @param int $timeout Timeout in seconds
     * @return array<string, mixed> Parsed document (CakePHP Xml::toArray format)
     * @throws \RuntimeException When the document cannot be fetched or parsed
     */
    public function fetch(string $url, string $cacheConfig = '5secs', int $timeout = 5): array
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new \RuntimeException('Only http and https URLs are supported.');
        }
        $key = 'remotexml_' . md5($url);
        $body = Cache::read($key, $cacheConfig);
        if ($body === null || $body === false || $body === '') {
            $body = $this->download($url, $timeout);
            Cache::write($key, $body, $cacheConfig);
        }
        try {
            return Xml::toArray(Xml::build($body));
        } catch (\Throwable $e) {
            throw new \RuntimeException('Invalid XML received from ' . $url, 0, $e);
        }
    }

    /**
     * @param string $url URL
     * @param int $timeout Timeout in seconds
     * @return string Response body
     */
    private function download(string $url, int $timeout): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => $timeout,
                'follow_location' => 1,
                'max_redirects' => 3,
                'ignore_errors' => false,
                'header' => "User-Agent: XLRstats\r\nAccept: application/xml, text/xml, application/rss+xml, application/atom+xml\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $context, 0, 2 * 1024 * 1024);
        if ($body === false) {
            throw new \RuntimeException('Could not fetch ' . $url);
        }

        return $body;
    }
}
