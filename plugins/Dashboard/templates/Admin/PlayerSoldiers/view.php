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

<?php $this->assign('title', __('Player Soldier • XLRstats')); ?>
<div class="playerSoldiers view">
<h2><?php echo __('Player Soldier'); ?></h2>
	<dl>
		<dt><?php echo __('Id'); ?></dt>
		<dd><?php echo h($playerSoldier->id); ?>&nbsp;</dd>
		<dt><?php echo __('User'); ?></dt>
		<dd><?php echo h($playerSoldier->app_user->username ?? $playerSoldier->user_id); ?>&nbsp;</dd>
		<dt><?php echo __('Server'); ?></dt>
		<dd><?php echo h($playerSoldier->server->servername ?? $playerSoldier->server_id); ?>&nbsp;</dd>
		<dt><?php echo __('Playerstats Id'); ?></dt>
		<dd><?php echo h($playerSoldier->playerstats_id); ?>&nbsp;</dd>
	</dl>
</div>
<div class="actions">
	<h3><?php echo __('Actions'); ?></h3>
	<ul>
		<li><?php echo $this->Html->link(__('Edit Player Soldier'), array('action' => 'edit', $playerSoldier->id)); ?> </li>
		<li><?php echo $this->Form->postLink(__('Delete Player Soldier'), array('action' => 'delete', $playerSoldier->id), array('confirm' => __('Are you sure you want to delete # {0}?', $playerSoldier->id))); ?> </li>
		<li><?php echo $this->Html->link(__('List Player Soldiers'), array('action' => 'index')); ?> </li>
		<li><?php echo $this->Html->link(__('New Player Soldier'), array('action' => 'add')); ?> </li>
	</ul>
</div>
