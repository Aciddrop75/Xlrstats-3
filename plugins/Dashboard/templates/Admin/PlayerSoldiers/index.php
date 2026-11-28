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

<?php
$this->assign('title', __('Player Soldiers • XLRstats'));
$paginator = $this->Paginator;
?>
<div class="playerSoldiers index">
	<h2><?php echo __('Player Soldiers'); ?></h2>
	<table class="table table-striped table-hover">
	<tr>
			<th><?php echo $paginator->sort('id'); ?></th>
			<th><?php echo $paginator->sort('user_id'); ?></th>
			<th><?php echo $paginator->sort('server_id'); ?></th>
			<th><?php echo $paginator->sort('playerstats_id'); ?></th>
			<th class="actions"><?php echo __('Actions'); ?></th>
	</tr>
	<?php foreach ($playerSoldiers as $playerSoldier): ?>
	<tr>
		<td><?php echo h($playerSoldier->id); ?>&nbsp;</td>
		<td><?php echo h($playerSoldier->app_user->username ?? $playerSoldier->user_id); ?>&nbsp;</td>
		<td><?php echo h($playerSoldier->server->servername ?? $playerSoldier->server_id); ?>&nbsp;</td>
		<td><?php echo h($playerSoldier->playerstats_id); ?>&nbsp;</td>
		<td class="actions">
			<?php echo $this->Html->link(__('View'), array('action' => 'view', $playerSoldier->id)); ?>
			<?php echo $this->Html->link(__('Edit'), array('action' => 'edit', $playerSoldier->id)); ?>
			<?php echo $this->Form->postLink(__('Delete'), array('action' => 'delete', $playerSoldier->id), array('confirm' => __('Are you sure you want to delete # {0}?', $playerSoldier->id))); ?>
		</td>
	</tr>
	<?php endforeach; ?>
	</table>
	<p><?php echo $paginator->counter(__('Page {{page}} of {{pages}}, showing {{current}} records out of {{count}} total')); ?></p>
	<div class="paging">
	<?php
		echo $paginator->prev('< ' . __('previous'));
		echo $paginator->numbers();
		echo $paginator->next(__('next') . ' >');
	?>
	</div>
</div>
<div class="actions">
	<h3><?php echo __('Actions'); ?></h3>
	<ul>
		<li><?php echo $this->Html->link(__('New Player Soldier'), array('action' => 'add')); ?></li>
	</ul>
</div>
