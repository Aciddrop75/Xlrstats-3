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
 * @package       app.Plugin.Dashboard.View.PlayerSoldiers
 * @since         XLRstats v3.0
 * @version       0.1
 */
?>

<?php $this->assign('title', __('Edit Player Soldier • XLRstats')); ?>
<div class="playerSoldiers form">
<?php echo $this->Form->create($playerSoldier); ?>
	<fieldset>
		<legend><?php echo __('Admin Edit Player Soldier'); ?></legend>
	<?php
		echo $this->Form->control('user_id', array('options' => $users));
		echo $this->Form->control('server_id', array('options' => $servers));
		echo $this->Form->control('playerstats_id');
	?>
	</fieldset>
<?php echo $this->Form->submit(__('Submit')); echo $this->Form->end(); ?>
</div>
<div class="actions">
	<h3><?php echo __('Actions'); ?></h3>
	<ul>
		<li><?php echo $this->Form->postLink(__('Delete'), array('action' => 'delete', $playerSoldier->id), array('confirm' => __('Are you sure you want to delete # {0}?', $playerSoldier->id))); ?></li>
		<li><?php echo $this->Html->link(__('List Player Soldiers'), array('action' => 'index')); ?></li>
	</ul>
</div>
