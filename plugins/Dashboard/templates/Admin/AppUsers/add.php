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

$this->assign('title', __('Add New User • XLRstats'));
$this->Form->setTemplates(['error' => '<div class="error-message alert alert-error">{{content}}</div>']);
?>
<div class="users form" style="width: 200px">
	<?php echo $this->Form->create($userEntity); ?>
	<fieldset>
		<legend><?php echo __('Add a New User'); ?></legend>
		<?php
		echo $this->Form->control('username', array('label' => __('Username')));
		echo $this->Form->control('email', array('label' => __('E-mail (used as login)')));
		echo $this->Form->control('password', array(
				'label' => __('Password'),
				'type' => 'password',
			)
		);
		echo $this->Form->control('temppassword', array(
				'label' => __('Password (confirm)'),
				'type' => 'password',
			)
		);
		echo $this->Form->control('group_id', array(
			'options' => $groups,
			'default' => 3
		));
		if (isset($serverGroups)) {
			echo $this->Form->control('server_groups._ids', array(
					'label' => __('Server Groups'),
					'type' => 'select',
					'multiple' => true,
					'options' => $serverGroups,
					'val' => [(int)$this->getRequest()->getSession()->read('server_group_id')],
				)
			);
		}
		echo $this->Form->control('active', array(
				'label' => __('Active'),
				'type' => 'checkbox',
			)
		);
		?>
	</fieldset>
	<?php
	echo $this->Form->submit('Add User', array(
			'class' => 'btn btn-primary'
		)
	);

	echo $this->Form->end();
	?>
</div>
<hr>
<div>
	<?php
	echo $this->Html->link(__('Back to XLRstats Users'), array(
			'action' => 'index'
		)
	);
	?>
</div>
