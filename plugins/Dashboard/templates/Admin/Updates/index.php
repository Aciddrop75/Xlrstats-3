<?php
/**
 * XLRstats : Real Time Player Stats (http://www.xlrstats.com)
 * (CC) BY-NC-SA 2005-2013, Mark Weirath, Özgür Uysal
 *
 * Licensed under the Creative Commons BY-NC-SA 3.0 License
 * Redistributions of files must retain the above copyright notice.
 *
 * @license       Creative Commons BY-NC-SA 3.0 License (https://creativecommons.org/licenses/by-nc-sa/3.0/)
 *
 * Dashboard > Updates: installed version, newest release on GitHub, update and repair buttons.
 *
 * @var \App\View\AppView $this
 * @var string $installed
 * @var array<string, mixed>|null $latest
 * @var bool $newer
 * @var string|null $checkError
 * @var array<int, string> $blockers
 * @var string $repo
 * @var string $backupDir
 * @var bool $autoUpdate
 * @var bool $updateCheck
 */
$this->assign('title', __('Updates • XLRstats'));
$log = (array)$this->getRequest()->getSession()->consume('XlrUpdate.log');
$url = fn(string $action): array => ['plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Updates', 'action' => $action];
?>

<div class="page-header">
	<h1><?php echo __('Updates'); ?></h1>
</div>

<table class="table table-bordered">
	<tbody>
		<tr>
			<th style="width: 30%;"><?php echo __('Installed version'); ?></th>
			<td><strong><?php echo h($installed !== '' ? $installed : __('unknown')); ?></strong></td>
		</tr>
		<tr>
			<th><?php echo __('Newest release'); ?></th>
			<td>
				<?php if ($latest) : ?>
					<strong><?php echo h($latest['version']); ?></strong>
					<?php if (!empty($latest['published'])) : ?>
						<span class="muted">(<?php echo h(substr((string)$latest['published'], 0, 10)); ?>)</span>
					<?php endif; ?>
					<?php if (!empty($latest['page']) && $this->XlrFunctions->safeUrl($latest['page'])) : ?>
						&nbsp;<?php echo $this->Html->link(__('release page'), $latest['page'], ['target' => '_blank', 'rel' => 'noopener noreferrer']); ?>
					<?php endif; ?>
					<br><small class="muted"><?php echo __('Checked {0}', h(date('Y-m-d H:i', (int)($latest['checked'] ?? time())))); ?></small>
				<?php else : ?>
					<span class="muted"><?php echo __('not checked yet'); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php echo __('Releases come from'); ?></th>
			<td><?php echo $this->Html->link('github.com/' . $repo . '/releases', 'https://github.com/' . $repo . '/releases', ['target' => '_blank', 'rel' => 'noopener noreferrer']); ?></td>
		</tr>
		<tr>
			<th><?php echo __('Backups are saved in'); ?></th>
			<td><code><?php echo h($backupDir !== '' ? $backupDir : __('no writable folder')); ?></code></td>
		</tr>
		<tr>
			<th><?php echo __('Automatic updates'); ?></th>
			<td>
				<?php echo $autoUpdate ? __('On: the scheduled job (bin/cake cron) installs new releases.') : __('Off'); ?>
				<?php if (!$updateCheck) : ?>
					<br><?php echo __('Looking for new releases when this page opens is switched off.'); ?>
				<?php endif; ?>
				<br><small class="muted"><?php echo __('Change these under {0} (Website Options).', $this->Html->link(__('Options'), ['plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Options', 'action' => 'index'])); ?></small>
			</td>
		</tr>
	</tbody>
</table>

<?php if ($checkError) : ?>
	<div class="alert alert-error"><?php echo h($checkError); ?></div>
<?php endif; ?>

<?php if ($blockers) : ?>
	<div class="alert alert-block">
		<h4><?php echo __('This site cannot update itself yet'); ?></h4>
		<ul><?php foreach ($blockers as $b) : ?><li><?php echo h($b); ?></li><?php endforeach; ?></ul>
	</div>
<?php endif; ?>

<?php if ($latest && $newer) : ?>
	<div class="alert alert-info">
		<h4><?php echo __('XLRstats {0} is available', h($latest['version'])); ?></h4>
		<?php if (trim((string)$latest['notes']) !== '') : ?>
			<div style="white-space: pre-wrap; max-height: 320px; overflow: auto; margin-top: 8px;"><?php echo h($latest['notes']); ?></div>
		<?php endif; ?>
	</div>
<?php elseif ($latest) : ?>
	<div class="alert alert-success"><?php echo __('You have the newest version.'); ?></div>
<?php endif; ?>

<p>
	<?php
	echo $this->Form->postLink(__('Check now'), $url('check'), ['class' => 'btn']);
	echo '&nbsp;';
	if ($latest && $newer && !$blockers) {
		echo $this->Form->postLink(
			__('Update to {0} now', h($latest['version'])),
			$url('install'),
			['class' => 'btn btn-primary', 'escape' => false, 'confirm' => __('Update XLRstats to {0} now? The installed version is saved first. The site may be slow for a minute.', $latest['version'])]
		);
	} elseif ($latest && !$blockers) {
		echo $this->Form->postLink(
			__('Repair: install {0} again', h($latest['version'])),
			$url('install'),
			['class' => 'btn', 'escape' => false, 'data' => ['repair' => 1], 'confirm' => __('Write every program file of {0} again? Use this when files are missing or were changed by hand.', $latest['version'])]
		);
	}
	?>
</p>

<?php if ($log) : ?>
	<h4><?php echo __('What the last update did'); ?></h4>
	<pre><?php echo h(implode("\n", $log)); ?></pre>
<?php endif; ?>

<blockquote>
	<p><?php echo __('An update replaces the program files with those of the new release and removes files that release no longer has. It keeps your settings (config/app_local.php and the other files listed in UPDATING.md), logs, your logos and your game pictures, and the database is not changed. The installed version is saved as a zip first. If writing fails half way, the old files are put back.'); ?></p>
	<p><?php echo __('From the command line: {0} looks, {1} installs.', '<code>bin/cake update --check</code>', '<code>bin/cake update</code>'); ?></p>
</blockquote>
