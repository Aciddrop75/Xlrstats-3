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
 * @package       app.Plugin.Dashboard.View.GameImages
 * @since         XLRstats v3.0
 * @version       0.1
 *
 * @var \Cake\View\View $this
 * @var array{game_dirs: list<string>, fastdl: string, auto: bool} $settings
 * @var array<string, array<string, mixed>> $games
 * @var list<string> $problems
 * @var array<string, string> $dirProblems
 * @var list<string> $mapErrors
 * @var bool $hasCurl
 */

$this->assign('title', __('Game pictures • XLRstats'));
$labels = ['real' => ['label-success', __('picture')], 'placeholder' => ['label-warning', __('placeholder')], 'missing' => ['label-important', __('missing')], 'remote' => ['label-info', __('remote')]];
?>

<div class="page-header">
	<h1><?php echo __('Game pictures'); ?>
		<small> - <?php echo __('weapon icons and map pictures'); ?></small>
	</h1>
</div>

<blockquote>
	<?php echo __('XLRstats can take the weapon icons and map pictures out of your own game files. The pictures belong to the makers of the game, so they are not shipped with XLRstats: point this page at the game folder on the machine where XLRstats runs (for Urban Terror the "q3ut4" folder with the .pk3 files) and click "Extract now".'); ?>
</blockquote>

<?php foreach ($problems as $problem) : ?>
	<div class="alert alert-error"><?php echo h($problem); ?> <?php echo __('See INSTALL.md (Requirements).'); ?></div>
<?php endforeach; ?>
<?php foreach ($mapErrors as $problem) : ?>
	<div class="alert alert-warning"><?php echo h($problem); ?></div>
<?php endforeach; ?>

<h3><?php echo __('1. Where are the game files?'); ?></h3>
<?php
echo $this->Form->create(null, ['url' => ['action' => 'settings'], 'class' => 'form-horizontal']);
echo $this->Form->control('game_dirs', [
	'type' => 'textarea',
	'rows' => 3,
	'value' => implode("\n", $settings['game_dirs']),
	'label' => __('Game folder(s), one per line'),
	'placeholder' => "/home/urt/UrbanTerror43/q3ut4\nC:\\Games\\UrbanTerror43\\q3ut4",
	'class' => 'input-xxlarge',
]);
echo $this->Form->control('fastdl', [
	'type' => 'text',
	'value' => $settings['fastdl'],
	'label' => __('FastDL address (optional)'),
	'placeholder' => 'https://example.com/q3ut4',
	'class' => 'input-xxlarge',
]);
?>
<p class="help-block"><?php echo __('FastDL: the web address where your game server offers its map files. Maps your servers played that are not in the game folder are fetched from there as <code>&lt;address&gt;/&lt;map&gt;.pk3</code>; only the small picture is kept, the download is deleted again.'); ?>
	<?php if (!$hasCurl) : ?><strong><?php echo __('The PHP curl extension is not installed; a slower fallback is used.'); ?></strong><?php endif; ?></p>
<?php
echo $this->Form->control('auto', [
	'type' => 'checkbox',
	'checked' => $settings['auto'],
	'label' => __('Also extract new pictures automatically in the hourly cron job (new maps, new game files)'),
]);
echo $this->Form->button(__('Save'), ['class' => 'btn btn-primary']);
echo $this->Form->end();
foreach ($dirProblems as $dir => $problem) : ?>
	<div class="alert alert-warning"><code><?php echo h($dir); ?></code>: <?php echo h($problem); ?></div>
<?php endforeach; ?>

<h3><?php echo __('2. Extract'); ?></h3>
<?php
echo $this->Form->create(null, ['url' => ['action' => 'extract']]);
echo $this->Form->control('force', [
	'type' => 'checkbox',
	'label' => __('Also replace pictures I placed by hand'),
]);
echo $this->Form->button(__('Extract now'), ['class' => 'btn btn-success', 'disabled' => (bool)$problems]);
echo $this->Form->end();
?>
<p class="help-block"><?php echo __('Pictures that already come from the game or that you placed by hand are kept. Only missing pictures and the grey generated placeholders are replaced.'); ?></p>

<h3><?php echo __('3. Pictures you copied in yourself (TGA)'); ?></h3>
<?php
echo $this->Form->create(null, ['url' => ['action' => 'convert']]);
echo $this->Form->control('force', [
	'type' => 'checkbox',
	'label' => __('Convert again even when the picture is up to date'),
]);
echo $this->Form->button(__('Convert TGA files now'), ['class' => 'btn', 'disabled' => !extension_loaded('gd')]);
echo $this->Form->end();
?>
<p class="help-block"><?php echo __('Browsers cannot show .tga files, the format of the game\'s own pictures. Copy a .tga into the maps or weapons picture folder of the game under its name (for example <code>ut4_turnpike.tga</code> for a map or <code>42.tga</code> for a weapon) and it is turned into a .png the first time it is needed; this button and the scheduled cron job convert them too, and replace a grey placeholder. Your .tga file stays where it is.'); ?></p>

<?php foreach ($games as $game => $info) : ?>
	<h3><?php echo h($info['title']); ?></h3>
	<div class="row-fluid">
		<div class="span6">
			<h4><?php echo __('Weapons'); ?></h4>
			<table class="table table-condensed table-striped">
				<?php foreach ($info['status']['weapons'] as $id => $state) : ?>
					<tr>
						<td><?php echo h((string)$id); ?></td>
						<td><?php echo h($info['weaponNames'][(string)$id] ?? ''); ?></td>
						<td><span class="label <?php echo $labels[$state][0]; ?>"><?php echo $labels[$state][1]; ?></span></td>
					</tr>
				<?php endforeach; ?>
			</table>
		</div>
		<div class="span6">
			<h4><?php echo __('Maps your servers played'); ?></h4>
			<?php if (!$info['status']['maps']) : ?>
				<p><em><?php echo __('No maps found in the statistics of your servers yet.'); ?></em></p>
			<?php else : ?>
				<table class="table table-condensed table-striped">
					<?php foreach ($info['status']['maps'] as $name => $state) : ?>
						<tr>
							<td><?php echo h((string)$name); ?></td>
							<td><span class="label <?php echo $labels[$state][0]; ?>"><?php echo $labels[$state][1]; ?></span></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		</div>
	</div>

	<h4><?php echo __('Use your own picture for one weapon or map'); ?></h4>
	<?php
	echo $this->Form->create(null, ['url' => ['action' => 'upload'], 'type' => 'file', 'class' => 'form-inline']);
	echo $this->Form->hidden('game', ['value' => $game]);
	echo $this->Form->select('kind', ['maps' => __('Map'), 'weapons' => __('Weapon')], ['empty' => false, 'class' => 'input-small']);
	echo ' ';
	echo $this->Form->text('name', ['placeholder' => __('map name (ut4_turnpike) or weapon id (15)'), 'class' => 'input-xlarge']);
	echo ' ';
	echo $this->Form->file('picture', ['accept' => '.jpg,.jpeg,.png,.tga']);
	echo ' ';
	echo $this->Form->button(__('Upload'), ['class' => 'btn']);
	echo $this->Form->end();
	?>
<?php endforeach; ?>
