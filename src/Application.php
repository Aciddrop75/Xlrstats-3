<?php
declare(strict_types=1);

namespace App;

use App\Auth\LegacySha1PasswordHasher;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\ThrottleMiddleware;
use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Identifier\Resolver\OrmResolver;
use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\Router;
use Psr\Http\Message\ServerRequestInterface;

/**
 * XLRstats web front application.
 */
class Application extends BaseApplication implements AuthenticationServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function bootstrap(): void
    {
        // Loads config/bootstrap.php and config/plugins.php
        parent::bootstrap();

        // The session cookie is Secure on HTTPS (CakePHP detects that itself; Xlr.secureCookies forces it),
        // and is not sent along with requests that other sites trigger (SameSite=Lax).
        $session = (array)Configure::read('Session');
        $session['ini']['session.cookie_samesite'] = 'Lax';
        $session['ini']['session.use_strict_mode'] = 1;
        if (Configure::read('Xlr.secureCookies', false)) {
            $session['ini']['session.cookie_secure'] = 1;
        }
        Configure::write('Session', $session);
    }

    /**
     * @inheritDoc
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            ->add(new SecurityHeadersMiddleware())
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))
            ->add(new AssetMiddleware(['cacheTime' => Configure::read('Asset.cacheTime')]))
            ->add(new RoutingMiddleware($this))
            ->add(new BodyParserMiddleware())
            ->add(new ThrottleMiddleware());

        // Until the installer has run there is no database, so no users to authenticate.
        if (Configure::read('Xlr.installed')) {
            $middlewareQueue->add(new AuthenticationMiddleware($this));
        }

        // Xlr.secureCookies (config/app_local.php): true once the whole site runs on HTTPS
        $middlewareQueue->add(new CsrfProtectionMiddleware([
            'httponly' => true,
            'secure' => (bool)Configure::read('Xlr.secureCookies', false),
        ]));

        return $middlewareQueue;
    }

    /**
     * @inheritDoc
     */
    public function services(ContainerInterface $container): void
    {
    }

    /**
     * Authentication: session, login form and "remember me" cookie. Users log in with their user name.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Authentication\AuthenticationServiceInterface
     */
    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {
        $loginUrl = Router::url(['plugin' => 'Dashboard', 'prefix' => false, 'controller' => 'AppUsers', 'action' => 'login']);
        // Users log in with their e-mail address (a user name works too); the form field is called "email".
        $fields = ['username' => 'email', 'password' => 'password'];

        $service = new AuthenticationService();
        $service->setConfig([
            'unauthenticatedRedirect' => $loginUrl,
            'queryParam' => 'redirect',
        ]);

        $service->loadIdentifier('Authentication.Password', [
            'fields' => ['username' => ['email', 'username'], 'password' => 'password'],
            'resolver' => [
                'className' => OrmResolver::class,
                'userModel' => 'AppUsers',
                'finder' => 'auth',
            ],
            // New passwords use bcrypt/argon (PHP default); old XLRstats 3 hashes are still accepted and upgraded on login.
            'passwordHasher' => [
                'className' => 'Authentication.Fallback',
                'hashers' => [
                    'Authentication.Default',
                    ['className' => LegacySha1PasswordHasher::class],
                ],
            ],
        ]);

        $service->loadAuthenticator('Authentication.Session');
        $service->loadAuthenticator('Authentication.Form', [
            'fields' => $fields,
            'loginUrl' => $loginUrl,
        ]);

        return $service;
    }
}
