<?php
declare(strict_types=1);

namespace App\Auth;

use Authentication\PasswordHasher\AbstractPasswordHasher;
use Cake\Core\Configure;

/**
 * Verifies the password hashes created by XLRstats v3 beta (CakePHP 2):
 * sha1(Security.salt . password).
 *
 * To keep existing accounts working after an upgrade, put the Security.salt of the old
 * installation into `Xlr.legacyPasswordSalt` (config/app_local.php). Hashes are upgraded to bcrypt
 * the next time the user logs in. Without a configured salt nothing matches (new installations).
 */
class LegacySha1PasswordHasher extends AbstractPasswordHasher
{
    /**
     * @inheritDoc
     */
    public function hash(string $password): string
    {
        return sha1($this->salt() . $password);
    }

    /**
     * @inheritDoc
     */
    public function check(string $password, string $hashedPassword): bool
    {
        if ($this->salt() === '' || strlen($hashedPassword) !== 40 || !ctype_xdigit($hashedPassword)) {
            return false;
        }

        return hash_equals(strtolower($hashedPassword), sha1($this->salt() . $password));
    }

    /**
     * @inheritDoc
     */
    public function needsRehash(string $password): bool
    {
        return true;
    }

    /**
     * @return string
     */
    private function salt(): string
    {
        return (string)Configure::read('Xlr.legacyPasswordSalt');
    }
}
