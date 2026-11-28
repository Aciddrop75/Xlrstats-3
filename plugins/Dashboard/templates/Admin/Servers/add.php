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
 * @package       app.Plugin.Dashboard.View.Servers
 * @since         XLRstats v3.0
 * @version       0.1
 */
?>

<div class="servers form">
<?php echo $this->Form->create($server); ?>
	<fieldset>
		<legend><?php echo __('Add a New Server'); ?></legend>
	<?php
		echo $this->Form->control('servername');
		echo $this->Form->control('active');
		echo '<hr>';
		echo $this->Form->control('gamename', array(
			'type' => 'select',
			'options' => $games,
			'empty' => __('Select Game')
		));
		echo $this->Form->control('dbhost');
		echo $this->Form->control('dbuser');
		echo $this->Form->control('dbpass', array('type' => 'password', 'value' => (string)$server->get('dbpass')));
		echo $this->Form->control('dbname');
		echo $this->Form->control('server_group_id', array('options' => $serverGroups));
		echo $this->Form->control('statusurl');
		echo $this->Form->control('slogan');
	?>
	</fieldset>
	<?php
	echo $this->Form->submit('Add Server', array(
			'class' => 'btn btn-primary'
		)
	);

	echo $this->Form->end();
	?>
</div>
<hr>
<div>
	<?php
	echo $this->Html->link(__('Back to Server List'), array(
			'action' => 'index'
		)
	);
	?>
</div>
