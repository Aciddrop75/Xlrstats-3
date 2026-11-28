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

$this->assign('title', __('Change Your Password • XLRstats'));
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
	<h4><?php echo __('Change your password'); ?></h4>
	<div style="text-align: center;"><?php echo __('Please enter your old password because of security reasons and then your new password twice.'); ?></div>
	<hr>
	<div class="users form">
		<fieldset>
			<?php
			$this->Form->setTemplates(['error' => '<div class="error-message alert alert-error">{{content}}</div>']);
			echo $this->Form->create($userEntity);
			echo $this->Form->control('old_password', array(
				'label' => __('Old Password'),
				'type' => 'password'
				));
			echo $this->Form->control('new_password', array(
				'label' => __('New Password'),
				'type' => 'password'
			));
			echo $this->Form->control('confirm_password', array(
				'label' => __('Confirm'),
				'type' => 'password'
			));
			echo $this->Form->submit('Change Your Password', array(
					'class' => 'btn btn-large btn-primary'));
			echo $this->Form->end();
			?>
		</fieldset>
	</div>
</div>