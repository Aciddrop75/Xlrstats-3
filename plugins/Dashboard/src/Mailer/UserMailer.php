<?php
declare(strict_types=1);

namespace Dashboard\Mailer;

use Cake\Datasource\EntityInterface;
use Cake\Mailer\Mailer;

/**
 * E-mails sent to users: account verification and password reset.
 */
class UserMailer extends Mailer
{
    /**
     * @param \Cake\Datasource\EntityInterface $user User with e-mail address and verification token
     * @return void
     */
    public function verification(EntityInterface $user): void
    {
        $this
            ->setTo((string)$user->get('email'))
            ->setSubject(__('Account verification'))
            ->setEmailFormat('text')
            ->setViewVars(['user' => $user])
            ->viewBuilder()
            ->setTemplate('Dashboard.account_verification');
    }

    /**
     * @param \Cake\Datasource\EntityInterface $user User
     * @param string $token Password reset token
     * @return void
     */
    public function passwordReset(EntityInterface $user, string $token): void
    {
        $this
            ->setTo((string)$user->get('email'))
            ->setSubject(__('Password Reset'))
            ->setEmailFormat('text')
            ->setViewVars(['user' => $user, 'token' => $token])
            ->viewBuilder()
            ->setTemplate('Dashboard.password_reset_request');
    }
}
