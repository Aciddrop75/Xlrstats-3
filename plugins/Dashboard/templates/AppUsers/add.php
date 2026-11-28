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

$this->assign('title', __('Register • XLRstats'));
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
	<div class="users form">
		<fieldset>
			<?php
				$this->Form->setTemplates(['error' => '<div class="error-message alert alert-error">{{content}}</div>']);
				echo $this->Form->create($userEntity);

				echo $this->Form->control('username', array(
						'label' => __('Username')
					)
				);

				echo $this->Form->control('email', array(
						'label' => __('E-mail (used as login)'),
					)
				);

				echo $this->Form->control('password', array(
					'label' => __('Password'),
					'type' => 'password'));

				echo $this->Form->control('temppassword', array(
						'label' => __('Confirm Password'),
						'type' => 'password'
					)
				);

				$tosLink = $this->Html->link(__('Terms of Service'), array(
						'plugin' => null,
						'prefix' => false,
						'controller' => 'Pages',
						'action' => 'display',
						'tos',
						'server' => \Cake\Core\Configure::read('server_id'),
					)
				);

				echo $this->Form->control('tos', array(
						'label' => __('I have read and agreed to ') . $tosLink,
						'escape' => false,
					)
				);

			echo $this->Form->submit('Register', array(
					'class' => 'btn btn-large btn-primary'
				)
			);

			echo $this->Form->end();
			?>
		</fieldset>
		<hr>
		<div class="login-footer">
			<div><?php echo $this->Html->link(__('Back to Login'), '/login'); ?></div>
		</div>
	</div>
</div>