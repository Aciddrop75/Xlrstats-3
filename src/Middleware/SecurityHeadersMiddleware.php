<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Core\Configure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Adds the usual protective response headers to every page the application builds:
 *  - X-Content-Type-Options: nosniff     (the browser must not guess that a text is a script)
 *  - X-Frame-Options: SAMEORIGIN         (other sites cannot put the pages in a frame: click-jacking)
 *  - Referrer-Policy                     (other sites only learn the address of this site, not the full page address)
 *  - Strict-Transport-Security           (only when Xlr.hsts is switched on and the request came over HTTPS)
 *
 * Switch them off with 'Xlr' => ['securityHeaders' => false] in config/app_local.php. Files that Apache serves
 * itself (pictures, scripts) do not pass through here.
 */
class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!Configure::read('Xlr.securityHeaders', true)) {
            return $response;
        }
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        $https = $request->getUri()->getScheme() === 'https';
        if ($https && Configure::read('Xlr.hsts', false)) {
            $headers['Strict-Transport-Security'] = 'max-age=15552000';
        }
        foreach ($headers as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
