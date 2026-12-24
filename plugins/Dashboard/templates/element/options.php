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
 * @package       app.Plugin.Dashboard.View.Elements
 * @since         XLRstats v3.0
 * @version       0.1
 */

$booleanValues = array(
	'hide_banned',
	'must_accept_cookies',
	'showMIA',
	'show_donate_button',
	'show_banlist',
	'show_bans_only',
	'ban_disputable',
	'show_map',
	'show_players_on_map',
	'show_recent_on_map',
	'allow_registration',
	'update_check',
	'auto_update',
);

?>

<table id="options" class="table table-bordered table-striped table-hover">
	<thead>
		<tr>
			<th><?php echo __('Description'); ?></th>
			<th><?php echo __('Value'); ?></th>
			<th><?php echo __('Locked'); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php
	foreach($options as $option):
		if($option['group'] == $group):
			if($option['locked'] == 1):
				$class = 'warning';
			else:
				$class = '';
			endif;
			?>
			<tr class="<?php echo $class; ?>">
				<td style="width: 40%;"><?php echo $option['description']; ?></td>
				<td style="width: 30%;">
					<?php
					$type = 'text';
					if(in_array($option['name'], $booleanValues)):
						$type = 'select';
					endif;

					// Print 'Yes' or 'No' instead of 1 or 0
					$link = $option['value'];
					if(in_array($option['name'], $booleanValues)):
						if($link == 1):
							$link = 'Yes';
						else:
							$link = 'No';
						endif;
					endif;

					echo $this->Html->link($link, '#', array(
							'id' => $option['name'],
							'data-type' => $type,					//type of input (text, textarea, select, etc)
							'data-url' => $this->Url->build(array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Options', 'action' => 'edit', 'server' => \Cake\Core\Configure::read('server_id'))),			//url to server-side script to process submitted value
							'data-pk' => $option['id'],	//primary key of record to be updated (ID in db)
							'data-name' => 'value',					//name of field to be updated (column in db)
						)
					);
					?>
				</td>
				<td style="width: 30%;">
					<?php
					// Print 'Yes' or 'No' instead of 1 or 0
					$link = $option['locked'];
					if($link == 1):
						$link = 'Yes';
					else:
						$link = 'No';
					endif;
					echo $this->Html->link($link, '#', array(
							'id' => $option['name'] . '_locked',
							'data-type' => 'select',				//type of input (text, textarea, select, etc)
							'data-url' => $this->Url->build(array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Options', 'action' => 'edit', 'server' => \Cake\Core\Configure::read('server_id'))),			//url to server-side script to process submitted value
							'data-pk' => $option['id'],	//primary key of record to be updated (ID in db)
							'data-name' => 'locked',				//name of field to be updated (column in db)
						)
					);
					?>
				</td>
			</tr>
		<?php
		endif;
	endforeach;
	?>
	</tbody>
</table>
