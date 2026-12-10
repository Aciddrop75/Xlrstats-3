<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;

/**
 * Decides whether visitors may create an account themselves.
 *
 * The switch is the option "allow_registration" (Dashboard > Options > Website Options). The older file setting
 * `Users.allowRegistration` => false in config/app_local.php also closes registration, so both keep working.
 * Accounts can always be created by an administrator in the Dashboard (Users > Add), whatever this says.
 */
final class RegistrationPolicy
{
    /**
     * @return bool True when the public registration page may be used
     */
    public static function isOpen(): bool
    {
        if (Configure::read('Users.allowRegistration') === false) {
            return false;
        }

        return filter_var(Configure::read('options.allow_registration', '1'), FILTER_VALIDATE_BOOLEAN);
    }
}
