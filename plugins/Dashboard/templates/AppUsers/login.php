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
 * @package       app.Plugin.Dashboard.View.Users
 * @since         XLRstats v3.0
 * @version       0.1
 */

$this->assign('title', __('Login • XLRstats'));
?>

<div class="login-box clearfix">
	<div class="login-logo">
		<?php
		echo $this->Html->link(
			\App\Service\BrandingService::has('logo')
				? $this->Branding->logo(array('alt' => 'Home'))
				: $this->Branding->logo(array('title' => 'Powered by XLRstats', )),
			\App\Service\BrandingService::has('logo') ? '/' : 'http://www.xlrstats.com',
			array('escape' => false)
		);
		?>
	</div>
	<hr>
	<div class="users index">
		<fieldset>
			<?php
				echo $this->Form->create(null, array('id' => 'login-form'));

				echo $this->Form->control('email', array(
					'label' => __('E-mail')));

				echo $this->Form->control('password', array(
					'label' => __('Password')));

				//echo '<p>' . $this->Form->control('remember_me', array('type' => 'checkbox', 'label' =>  __('Remember Me'))) . '</p>';

				echo $this->Form->submit('Sign in', array(
						'class' => 'btn btn-large'
					)
				);

				echo $this->Form->end();
			?>
		</fieldset>
	</div>
	<hr>
	<div class="login-footer">
		<?php if (!isset($allowRegistration) || $allowRegistration): ?>
		<div class="register"><?php echo __('Need an account?'); ?> <?php echo $this->Html->link(__('Register Here'), '/register'); ?></div>
		<?php endif; ?>
		<div class="forgot-password"><?php echo $this->Html->link(__('I forgot my password'), array('plugin' => 'Dashboard', 'prefix' => false, 'controller' => 'AppUsers', 'action' => 'resetPassword')); ?></div>
		<div><?php echo $this->Html->link(__('Back to Stats Home'), '/'); ?></div>
	</div>
</div>
