<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Download one file over http(s) to disk (cURL when available, PHP streams otherwise).
 */
class FileDownloader
{
    /**
     * @param string $url http(s) address
     * @param string $file Where to write the file (removed again on failure)
     * @param int $maxBytes Give up when the file is larger than this
     * @param string|null $userPwd "user:password" for HTTP Basic authentication (needs cURL)
     * @param string $userAgent User-Agent header (GitHub refuses requests without one)
     * @return string|null Error text, null on success
     */
    public static function get(string $url, string $file, int $maxBytes, ?string $userPwd = null, string $userAgent = 'XLRstats GeoIP updater'): ?string
    {
        if (!preg_match('#^https://#i', $url)) {
            return 'only https addresses are allowed';
        }
        $error = function_exists('curl_init')
            ? self::viaCurl($url, $file, $maxBytes, $userPwd, $userAgent)
            : self::viaStreams($url, $file, $maxBytes, $userPwd, $userAgent);
        if ($error !== null && is_file($file)) {
            @unlink($file);
        }

        return $error;
    }

    /**
     * @param string $url Address
     * @param string $file Target
     * @param int $maxBytes Size limit
     * @param string|null $userPwd Basic authentication
     * @param string $userAgent User-Agent header
     * @return string|null
     */
    private static function viaCurl(string $url, string $file, int $maxBytes, ?string $userPwd, string $userAgent): ?string
    {
        $handle = @fopen($file, 'wb');
        if ($handle === false) {
            return 'cannot write ' . basename($file);
        }
        $curl = curl_init($url);
        $options = [
            CURLOPT_FILE => $handle,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 900,
            CURLOPT_FAILONERROR => true,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_PROGRESSFUNCTION => static fn ($r, $total, $now): int => $now > $maxBytes || $total > $maxBytes ? 1 : 0,
        ];
        if (defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if ($userPwd !== null) {
            // cURL does not send these credentials to another host after a redirect.
            $options[CURLOPT_USERPWD] = $userPwd;
            $options[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
        }
        curl_setopt_array($curl, $options);
        $ok = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $message = curl_error($curl);
        curl_close($curl);
        fclose($handle);
        if ($ok === false) {
            return $code >= 400 ? 'HTTP ' . $code : ($message !== '' ? $message : 'download failed');
        }

        return null;
    }

    /**
     * @param string $url Address
     * @param string $file Target
     * @param int $maxBytes Size limit
     * @param string|null $userPwd Basic authentication (not supported here)
     * @param string $userAgent User-Agent header
     * @return string|null
     */
    private static function viaStreams(string $url, string $file, int $maxBytes, ?string $userPwd, string $userAgent): ?string
    {
        if ($userPwd !== null) {
            return 'this download needs PHP\'s curl extension (enable extension=curl in php.ini)';
        }
        $context = stream_context_create(['http' => [
            'timeout' => 60, 'follow_location' => 1, 'max_redirects' => 5,
            'user_agent' => $userAgent, 'ignore_errors' => false,
        ]]);
        $in = @fopen($url, 'rb', false, $context);
        if ($in === false) {
            $code = '';
            foreach ((array)($http_response_header ?? []) as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$line, $m)) {
                    $code = 'HTTP ' . $m[1];
                }
            }

            return $code !== '' ? $code : 'not available (HTTP error or no connection)';
        }
        $out = @fopen($file, 'wb');
        if ($out === false) {
            fclose($in);

            return 'cannot write ' . basename($file);
        }
        $size = 0;
        $error = null;
        while (!feof($in)) {
            $chunk = fread($in, 65536);
            if ($chunk === false) {
                $error = 'download failed';
                break;
            }
            $size += strlen($chunk);
            if ($size > $maxBytes) {
                $error = 'file too large';
                break;
            }
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);

        return $error;
    }
}
