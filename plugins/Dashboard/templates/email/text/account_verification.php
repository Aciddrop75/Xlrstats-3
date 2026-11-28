<?php
/**
 * XLRstats : Real Time Player Stats (http://www.xlrstats.com)
 * (CC) BY-NC-SA 2005-2013, Mark Weirath, Özgür Uysal
 *
 * Licensed under the Creative Commons BY-NC-SA 3.0 License
 * Redistributions of files must retain the above copyright notice.
 *
 * @link          http://www.xlrstats.com
 * @license       Creative Commons BY-NC-SA 3.0 License (https://creativecommons.org/licenses/by-nc-sa/3.0/)
 * @package       app.Plugin.Dashboard.View.Emails.text
 * @since         XLRstats v3.0
 * @version       0.1
 */

echo __('Hello {0},', $user->username);
echo "\n";
echo __('To validate your account, you must visit the URL below within 24 hours');
echo "\n\n";
echo \Cake\Routing\Router::url(array('plugin' => 'Dashboard', 'prefix' => false, 'controller' => 'AppUsers', 'action' => 'verify', 'email', $user->email_token), true);
