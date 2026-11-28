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
 * @package       app.Plugin.Dashboard.View.ServerGroups
 * @since         XLRstats v3.0
 * @version       0.1
 */

$this->assign('title', __('Add Server Group • XLRstats'));
?>

<div class="serverGroups form" style="width: 200px;">
	<?php echo $this->Form->create($serverGroup); ?>
	<fieldset>
		<legend><?php echo __('Add Server Group'); ?></legend>
		<?php
		$this->Form->setTemplates(['error' => '<div class="error-message alert alert-error">{{content}}</div>']);
		echo $this->Form->control('name');
		echo $this->Form->control('description');
		?>
	</fieldset>
	<?php
	echo $this->Form->submit('Add Server Group', array(
			'class' => 'btn btn-primary'
		)
	);

	echo $this->Form->end();
	?>
</div>
<hr>
<div>
	<?php
	echo $this->Html->link(__('Back to Server Groups'), array(
			'action' => 'index'
		)
	);
	?>
</div>
