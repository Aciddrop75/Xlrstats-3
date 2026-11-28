<?php
/**
 * Branding of the site: upload your own logos, or go back to the XLRstats logos.
 *
 * @package       app.Plugin.Dashboard.View.Elements
 * @since         XLRstats v3.1.13
 *
 * @var \Cake\View\View $this
 */

use App\Service\BrandingService;

$writable = is_dir(BrandingService::dir()) ? is_writable(BrandingService::dir()) : is_writable(dirname(BrandingService::dir()));
$defaults = [
	'logo' => ['/img/logo.png', '#f4f4f4', '308 x 62', '1232 x 248'],
	'admin' => ['/dashboard-assets/img/admin-logo.png', '#2b2b2b', '149 x 23', '772 x 160'],
];
$mb = static fn (int $bytes): string => $bytes >= 1024 ? sprintf('%.0f KB', $bytes / 1024) : $bytes . ' B';
?>
<h3 style="margin-top:30px"><?php echo __('Branding'); ?></h3>
<blockquote>
	<?php echo __('Show your own logo instead of the XLRstats logo. Choose a PNG, JPG, GIF or WebP picture (at most 2 MB; a PNG with a transparent background looks best). The picture is checked, scaled down when it is huge and saved on the server. Your logos are kept when you upgrade. "Use the standard logo" brings the XLRstats logo back.'); ?>
</blockquote>
<?php if (!$writable) : ?>
	<div class="alert alert-error"><?php echo __('The folder webroot/img is not writable for the web server user, so no logo can be saved. See INSTALL.md (permissions).'); ?></div>
<?php endif; ?>
<?php if (!extension_loaded('gd')) : ?>
	<div class="alert alert-error"><?php echo __('The PHP extension "gd" is not installed, so logos cannot be prepared. See INSTALL.md.'); ?></div>
<?php endif; ?>

<?php foreach (BrandingService::KINDS as $kind => $meta) :
	[$defaultImage, $plate, $defaultSize, $bestSize] = $defaults[$kind];
	$custom = BrandingService::webPath($kind);
	$info = BrandingService::info($kind);
	?>
	<div class="well" style="max-width:720px" id="branding-<?php echo h($kind); ?>">
		<h4 style="margin-top:0"><?php echo h(__($meta['label'])); ?>
			<small>
				<?php echo $kind === 'logo'
					? __('public pages, installer and login pages')
					: __('bar at the top of the Dashboard'); ?>
			</small>
		</h4>
		<?php // the Dashboard logo fills its box in the bar (193 x 40 px) with no frame: the preview shows that ?>
		<div style="background:<?php echo h($plate); ?>;padding:<?php echo $kind === 'admin' && $custom !== null ? '0' : '10px'; ?>;display:inline-block;border-radius:3px;margin-bottom:8px;max-width:100%">
			<?php
			echo $custom !== null
				? $this->Html->image($custom, ['alt' => '', 'style' => $kind === 'logo'
					? 'display:block;max-width:100%;max-height:62px'
					: 'display:block;width:193px;height:40px;object-fit:contain'])
				: $this->Html->image($defaultImage, ['alt' => '', 'style' => 'display:block;max-width:100%']);
			?>
		</div>
		<p>
			<?php if ($custom !== null && $info !== null) : ?>
				<span class="label label-success"><?php echo __('your logo'); ?></span>
				<?php echo (int)$info['width']; ?> x <?php echo (int)$info['height']; ?> px, <?php echo h($mb($info['bytes'])); ?>
			<?php else : ?>
				<span class="label"><?php echo __('standard XLRstats logo'); ?></span>
			<?php endif; ?>
			<br><small class="muted">
				<?php echo __('Shown at up to {0} px. A picture of about {1} px (4 times as large) stays sharp on high resolution screens.', $kind === 'logo' ? '308 x 62' : '193 x 40', $kind === 'logo' ? '1232 x 248' : '772 x 160'); ?>
			</small>
		</p>
		<?php
		echo $this->Form->create(null, [
			'url' => ['plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Branding', 'action' => 'save'],
			'type' => 'file',
			'class' => 'form-inline',
			'style' => 'margin:0 0 6px 0',
		]);
		echo $this->Form->hidden('kind', ['value' => $kind]);
		echo $this->Form->file('logo', ['accept' => 'image/png,image/jpeg,image/gif,image/webp', 'required' => true, 'id' => 'branding-file-' . $kind]);
		echo ' ' . $this->Form->button(__('Upload'), ['class' => 'btn btn-primary', 'disabled' => !$writable]);
		echo $this->Form->end();
		if ($custom !== null) {
			echo $this->Form->create(null, [
				'url' => ['plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Branding', 'action' => 'reset'],
				'style' => 'margin:0',
			]);
			echo $this->Form->hidden('kind', ['value' => $kind]);
			echo $this->Form->button(__('Use the standard logo'), ['class' => 'btn btn-small']);
			echo $this->Form->end();
		}
		?>
	</div>
<?php endforeach; ?>
