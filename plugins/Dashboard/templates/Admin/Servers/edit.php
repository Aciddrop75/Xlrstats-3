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

$serverName = (string)($server->get('servername_a') ?: $server->get('servername'));
$serverName = $this->XlrFunctions->serverLabel($serverName);
$this->assign('title', __('Server Settings • {0} • XLRstats', $serverName));
?>

<div class="servers form">
	<h2><?php echo $serverName; ?></h2>
	<blockquote><?php
		echo __('Change the connection settings for this server.<br />Used to connect to the B3 database where the stats are stored.');
		?>
	</blockquote>
	<?php echo $this->Form->create($server); ?>
	<fieldset>
	<?php
		echo $this->Form->control('servername');
		echo $this->Form->control('active');
		echo $this->Form->control('gamename', array('type' => 'select', 'options' => $games));
		echo $this->Form->control('dbhost');
		echo $this->Form->control('dbuser');
		// The stored password is never sent to the browser: an empty field keeps it.
		echo $this->Form->control('dbpass', array('type' => 'password', 'value' => '', 'autocomplete' => 'new-password', 'required' => false, 'placeholder' => __('Leave empty to keep the current password')));
		echo $this->Form->control('dbname');
		echo $this->Form->control('server_group_id', array('options' => $serverGroups));
		echo $this->Form->control('statusurl');
		echo $this->Form->control('slogan');
	?>
	</fieldset>
	<?php
	echo $this->Form->submit('Save Changes', array(
			'class' => 'btn btn-primary'
		)
	);

	echo $this->Form->end();
	?>
</div>
<hr>
<div>
	<div>
		<?php
		echo $this->Form->postLink(__('Delete'), array(
				'action' => 'delete',
				$server->id
			),
			array('confirm' => __('Are you sure you want to delete # {0}?', $server->id))
		);
		?>
	</div>
	<div><?php echo $this->Html->link(__('Back to Server List'), array('action' => 'index')); ?></div>
</div>
