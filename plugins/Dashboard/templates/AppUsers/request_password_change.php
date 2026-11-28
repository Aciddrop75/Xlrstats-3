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

$this->assign('title', __('Request Password Change • XLRstats'));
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
		<div><?php echo __('Please enter the email you used for registration and you\'ll get an email with further instructions.'); ?></div>
		<hr>
		<?php
		$this->Form->setTemplates(['error' => '<div class="error-message alert alert-error">{{content}}</div>']);
		echo $this->Form->create(null);

		echo $this->Form->control('email', array(
			'label' => __('Your Email')));

		echo $this->Form->submit('Reset Password', array(
				'class' => 'btn btn-large btn-primary'
			)
		);

		echo $this->Form->end();
		?>
	</div>
	<hr>
	<div class="login-footer">
		<div><?php echo $this->Html->link(__('Back to Login'), '/login'); ?></div>
	</div>
</div>