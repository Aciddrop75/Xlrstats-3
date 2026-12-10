<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Slows down password guessing and form spam: only the forms that can be abused are counted, per visitor address.
 *
 *  - login:     failed attempts (the form is shown again), 10 in 10 minutes
 *  - reset:     requests for a password reset mail, 5 in 15 minutes
 *  - register:  sent registration forms, 10 in 60 minutes
 *
 * Over the limit the visitor gets "429 Too Many Requests" until the oldest attempt is out of the time window.
 * The limits can be changed with 'Xlr' => ['throttle' => ['login' => [20, 600]]] ([attempts, seconds]) in
 * config/app_local.php, or switched off with 'Xlr' => ['throttle' => false].
 *
 * Counts are kept in the "xlr_throttle" cache (tmp/cache/throttle). Behind a reverse proxy the address of the proxy
 * would be counted for everybody: set 'trustProxy' => true in the 'Xlr' section of config/app_local.php so that
 * the address of the visitor (X-Forwarded-For) is used. Leave it off when there is no proxy: the header can be forged.
 */
class ThrottleMiddleware implements MiddlewareInterface
{
    private const LIMITS = [
        'login' => [10, 600],
        'reset' => [5, 900],
        'register' => [10, 3600],
    ];

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $kind = $this->kind($request);
        $setting = Configure::read('Xlr.throttle', []);
        if ($kind === null || $setting === false || !in_array('xlr_throttle', Cache::configured(), true)) {
            return $handler->handle($request);
        }
        [$max, $window] = array_map('intval', (array)(($setting[$kind] ?? null) ?: self::LIMITS[$kind]));
        if ($request instanceof ServerRequest) {
            // behind a reverse proxy the visitor's address is in X-Forwarded-For; only believe that when told to
            $request->trustProxy = (bool)Configure::read('Xlr.trustProxy', false);
        }
        $address = $request instanceof ServerRequest ? (string)$request->clientIp() : '';
        if ($address === '') {
            $address = (string)($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');
        }
        $key = $kind . '_' . md5($address);
        $now = time();
        $times = array_values(array_filter((array)Cache::read($key, 'xlr_throttle'), static fn ($t): bool => is_int($t) && $t > $now - $window));
        if (count($times) >= $max) {
            Cache::write($key, $times, 'xlr_throttle');

            return (new Response())
                ->withStatus(429)
                ->withHeader('Retry-After', (string)max(1, $times[0] + $window - $now))
                ->withType('text')
                ->withStringBody(__('Too many attempts. Please wait a few minutes and try again.'));
        }
        $response = $handler->handle($request);
        // a login that worked is a redirect; the form shown again (200) is a failed attempt
        $counts = $kind !== 'login' || $response->getStatusCode() === 200;
        if ($counts) {
            $times[] = $now;
            Cache::write($key, $times, 'xlr_throttle');
        }

        return $response;
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return string|null login, reset, register, or null when the request is not one of these forms
     */
    private function kind(ServerRequestInterface $request): ?string
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return null;
        }
        $params = (array)$request->getAttribute('params');
        if (($params['controller'] ?? '') !== 'AppUsers') {
            return null;
        }
        $action = str_replace(['_', '-'], '', strtolower((string)($params['action'] ?? '')));

        return match ($action) {
            'login' => 'login',
            'resetpassword' => 'reset',
            'add' => 'register',
            default => null,
        };
    }
}
