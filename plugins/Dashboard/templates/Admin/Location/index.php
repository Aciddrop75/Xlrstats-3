<?php
/**
 * @package       app.Plugin.Dashboard.View.Location
 * @since         XLRstats v3.1.5
 *
 * @var \Cake\View\View $this
 * @var array<string, mixed> $status
 * @var bool $running
 * @var array{status: string, message: string, at: int}|null $lastRun
 * @var array<string, mixed> $saved
 * @var string $mapStyle
 * @var array<string, array<string, mixed>> $styles
 * @var int $recentDays
 * @var list<int> $recentChoices
 * @var array{carto: string, stadia: string} $tileKeys
 * @var string $customUrl
 * @var string $customAttribution
 * @var bool $hasLicenseKey
 * @var bool $configWritable
 */

$this->assign('title', __('Map & location data • XLRstats'));
$this->Html->css('/leaflet/leaflet.css', ['block' => true]);
$this->Html->script('/leaflet/leaflet.js', ['block' => true]);
if ($running) {
	$this->Html->meta(['http-equiv' => 'refresh', 'content' => '5'], null, ['block' => true]);
}
$provider = (string)($saved['provider'] ?? 'dbip');
$state = $status['state'];
$when = static fn (int $t): string => $t > 0 ? gmdate('Y-m-d H:i', $t) . ' UTC' : '-';
?>

<div class="page-header">
	<h1><?php echo __('Map & location data'); ?>
		<small> - <?php echo __('where players are shown on the map'); ?></small>
	</h1>
</div>

<?php if (!$configWritable) : ?>
	<div class="alert alert-error"><?php echo __('The config folder is not writable for the web server user, so nothing can be saved here. See INSTALL.md (permissions).'); ?></div>
<?php endif; ?>

<h3><?php echo __('1. IP location data'); ?></h3>
<blockquote>
	<?php echo __('XLRstats looks up the country and city of every player in a free location database. The default, DB-IP, needs no account and no key and is downloaded by itself (once a month, by the cron job). MaxMind GeoLite2 is an alternative that needs a free account.'); ?>
</blockquote>

<table class="table table-condensed table-bordered" style="max-width:640px">
	<tr><th><?php echo __('Database in use'); ?></th>
		<td>
			<?php if (!$status['present']) : ?>
				<span class="label label-warning"><?php echo __('none downloaded yet'); ?></span>
				<?php echo __('(the very old files that come with the site are used)'); ?>
			<?php elseif (!$status['readable']) : ?>
				<span class="label label-important"><?php echo __('unreadable'); ?></span> <?php echo h((string)$status['error']); ?>
			<?php else : ?>
				<span class="label label-success"><?php echo __('current'); ?></span>
				<?php echo h((string)$status['type']); ?>, <?php echo __('built {0}', h((string)$status['build'])); ?>, <?php echo sprintf('%.1f MB', $status['size'] / 1048576); ?>
			<?php endif; ?>
		</td></tr>
	<tr><th><?php echo __('Downloaded from'); ?></th>
		<td><?php echo h((string)($state['provider'] ?? '-')); ?> <?php echo isset($state['downloaded_at']) ? '(' . $when((int)$state['downloaded_at']) . ')' : ''; ?></td></tr>
	<tr><th><?php echo __('Last attempt'); ?></th>
		<td>
			<?php if ($running) : ?>
				<span class="label label-info"><?php echo __('running now'); ?></span> <?php echo __('This page refreshes every few seconds.'); ?>
			<?php elseif ($lastRun) : ?>
				<span class="label <?php echo $lastRun['status'] === 'error' ? 'label-important' : 'label-success'; ?>"><?php echo h($lastRun['status']); ?></span>
				<?php echo h($lastRun['message']); ?> <small>(<?php echo $when((int)$lastRun['at']); ?>)</small>
			<?php else : ?>
				-
			<?php endif; ?>
		</td></tr>
</table>

<?php
echo $this->Form->create(null, ['url' => ['action' => 'saveGeoip'], 'class' => 'form-horizontal']);
echo $this->Form->control('downloads', [
	'type' => 'checkbox',
	'checked' => $provider !== 'off',
	'label' => __('Download and update the location database (DB-IP, free, no key)'),
]);
echo $this->Form->control('useMaxmind', [
	'type' => 'checkbox',
	'checked' => $provider === 'maxmind',
	'label' => __('Use MaxMind GeoLite2 instead of DB-IP (needs a free MaxMind account and license key)'),
	'id' => 'use-maxmind',
]);
?>
<div class="well" id="maxmind-box" style="max-width:640px">
	<p><strong><?php echo __('MaxMind GeoLite2:'); ?></strong>
		<?php echo __('1) create a free account at'); ?> <a href="https://www.maxmind.com/en/geolite2/signup" target="_blank" rel="noopener noreferrer">maxmind.com/en/geolite2/signup</a>;
		<?php echo __('2) after logging in, open "Manage license keys" and press "Generate new license key" (answer "No" to the question about geoipupdate);'); ?>
		<?php echo __('3) copy the account ID (the number at the top) and the key into these boxes. MaxMind shows the key only once.'); ?></p>
	<?php
	echo $this->Form->control('accountId', ['type' => 'text', 'value' => (string)($saved['accountId'] ?? ''), 'label' => __('Account ID'), 'class' => 'input-medium', 'autocomplete' => 'off']);
	echo $this->Form->control('licenseKey', [
		'type' => 'password',
		'value' => '',
		'label' => __('License key'),
		'placeholder' => $hasLicenseKey ? __('saved - leave empty to keep it') : '',
		'class' => 'input-xlarge',
		'autocomplete' => 'new-password',
	]);
	?>
</div>
<?php
echo $this->Form->control('auto', [
	'type' => 'checkbox',
	'checked' => (bool)($saved['auto'] ?? true),
	'label' => __('Keep the database up to date automatically (hourly cron job)'),
]);
echo $this->Form->button(__('Save and download now'), ['class' => 'btn btn-primary', 'disabled' => $running]);
echo $this->Form->end();
echo $this->Form->create(null, ['url' => ['action' => 'update'], 'style' => 'margin-top:8px']);
echo $this->Form->button(__('Download again now'), ['class' => 'btn', 'disabled' => $running]);
echo $this->Form->end();
?>
<script type="text/javascript">
	$(function () {
		var box = $('#maxmind-box'), sw = $('#use-maxmind');
		var sync = function () { box.toggle(sw.is(':checked')); };
		sw.on('change', sync); sync();
	});
</script>

<h3><?php echo __('2. Map background'); ?></h3>
<blockquote>
	<?php echo __('Leaflet, the map library, has no looks of its own: the background comes from a "tile server". Pick one below; the preview shows it. The ones without a key work at once. CARTO and Stadia Maps ask for a free key (CARTO shows an "API KEY REQUIRED" watermark without one). Every provider has usage terms (link in the list) and the credit line is always shown on the map. The OpenStreetMap, OpenTopoMap and CyclOSM servers are meant for moderate traffic; for a very busy site use a provider with your own account.'); ?>
</blockquote>
<?php
echo $this->Form->create(null, ['url' => ['action' => 'saveMap'], 'class' => 'form-horizontal']);
$groups = ['nokey' => __('No key needed'), 'key' => __('Free key needed'), 'custom' => __('Your own')];
foreach ($groups as $group => $title) :
	echo '<h5>' . h($title) . '</h5>';
	foreach ($styles as $id => $style) {
		if ($style['group'] !== $group) {
			continue;
		}
		$label = h($style['label']);
		if ($style['terms'] !== '') {
			$label .= ' <small><a href="' . h($style['terms']) . '" target="_blank" rel="noopener noreferrer">' . __('terms') . '</a></small>';
		}
		echo '<label class="radio"><input type="radio" name="mapStyle" value="' . h($id) . '"' . ($mapStyle === $id ? ' checked' : '') . '> ' . $label . '</label>';
	}
endforeach;
?>
<div id="map-preview" style="height:260px;max-width:640px;margin:12px 0;border:1px solid #444"></div>
<p class="help-block" id="map-preview-note" style="max-width:640px"></p>

<div class="well" style="max-width:640px">
	<p><strong><?php echo __('Keys'); ?></strong></p>
	<p><a href="https://carto.com/basemaps/apikey/" target="_blank" rel="noopener noreferrer">carto.com/basemaps/apikey</a> -
		<?php echo __('a short form, no approval queue; free for non-commercial sites.'); ?></p>
	<?php
	echo $this->Form->control('cartoKey', ['type' => 'text', 'value' => '', 'label' => __('CARTO key'), 'placeholder' => $tileKeys['carto'] !== '' ? __('saved - leave empty to keep it') : '', 'class' => 'input-xlarge', 'autocomplete' => 'off']);
	if ($tileKeys['carto'] !== '') {
		echo $this->Form->control('removeCartoKey', ['type' => 'checkbox', 'label' => __('Remove the saved CARTO key')]);
	}
	?>
	<p><a href="https://stadiamaps.com/" target="_blank" rel="noopener noreferrer">stadiamaps.com</a> -
		<?php echo __('create a free account, add a property (your site) and copy its API key.'); ?></p>
	<?php
	echo $this->Form->control('stadiaKey', ['type' => 'text', 'value' => '', 'label' => __('Stadia Maps key'), 'placeholder' => $tileKeys['stadia'] !== '' ? __('saved - leave empty to keep it') : '', 'class' => 'input-xlarge', 'autocomplete' => 'off']);
	if ($tileKeys['stadia'] !== '') {
		echo $this->Form->control('removeStadiaKey', ['type' => 'checkbox', 'label' => __('Remove the saved Stadia Maps key')]);
	}
	?>
	<p><strong><?php echo __('Your own tile server (style "My own")'); ?></strong></p>
	<?php
	echo $this->Form->control('customUrl', ['type' => 'text', 'value' => $customUrl, 'label' => __('Tile address'), 'placeholder' => 'https://tiles.example.com/{z}/{x}/{y}.png', 'class' => 'input-xxlarge']);
	echo $this->Form->control('customAttribution', ['type' => 'text', 'value' => $customAttribution, 'label' => __('Credit line shown on the map'), 'placeholder' => '© OpenStreetMap contributors, © Example', 'class' => 'input-xxlarge']);
	?>
</div>

<h4><?php echo __('Players on the map'); ?></h4>
<p><strong><?php echo __('What the map shows'); ?></strong></p>
<label class="radio">
	<input type="radio" name="mapShows" value="online"<?php echo $showRecent ? '' : ' checked'; ?>>
	<?php echo __('Only the players who are on the server right now (a pin for each, nothing else; the map and the server pin stay visible when nobody is online)'); ?>
</label>
<label class="radio">
	<input type="radio" name="mapShows" value="online_recent"<?php echo $showRecent ? ' checked' : ''; ?>>
	<?php echo __('Online players, plus where the players of the last days came from (orange circles, so the map is never empty)'); ?>
</label>
<?php
echo $this->Form->control('recentDays', [
	'type' => 'select',
	'options' => array_combine($recentChoices, array_map(static fn (int $d): string => $d === 0 ? __('all players ever') : __('seen in the last {0} days', $d), $recentChoices)),
	'value' => $recentDays,
	'label' => __('Circles show players (only used with the second choice)'),
	'class' => 'input-xlarge',
]);
?>
<p class="help-block" style="max-width:640px"><?php echo __('The circles are built from the IP addresses B3 stored for the players, grouped by town, so the map is not empty when nobody is online. Only places and numbers are shown, no names. The map as a whole and the live pins can also be switched in Options → Website Options (per server in Server Options). Visitors can click the pin symbol next to an online player on the Online Players page to see the pin of that player.'); ?></p>
<?php
echo $this->Form->button(__('Save map settings'), ['class' => 'btn btn-primary']);
echo $this->Form->end();

$previewData = [];
foreach ($styles as $id => $style) {
	$previewData[$id] = [
		'url' => $style['url'], 'attribution' => $style['attribution'], 'maxZoom' => $style['maxZoom'],
		'dark' => $style['dark'], 'key' => $style['key'], 'subdomains' => $style['subdomains'],
	];
}
?>
<style type="text/css">
	#map-preview.map-dark { background: #1b1d21; }
	#map-preview.map-dark .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(0.92) contrast(0.9) saturate(0.55); }
</style>
<script type="text/javascript">
	$(function () {
		if (typeof L === 'undefined') { $('#map-preview').hide(); return; }
		var styles = <?php echo json_encode($previewData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES); ?>;
		var saved = <?php echo json_encode(['carto' => $tileKeys['carto'], 'stadia' => $tileKeys['stadia']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
		var map = L.map('map-preview', {worldCopyJump: true, minZoom: 1, scrollWheelZoom: false}).setView([30, 10], 2);
		var layer = null;
		var show = function () {
			var id = $('input[name=mapStyle]:checked').val(), s = styles[id], note = $('#map-preview-note');
			if (layer) { map.removeLayer(layer); layer = null; }
			note.text('');
			if (!s) { return; }
			var url = s.url;
			if (s.key === 'carto' || s.key === 'stadia') {
				var key = $.trim($('input[name=' + s.key + 'Key]').val()) || saved[s.key];
				if (!key) { note.text(<?php echo json_encode(__('Enter the key below to see this style.')); ?>); return; }
				url = url.replace('{key}', encodeURIComponent(key));
			} else if (s.key === 'custom') {
				url = $.trim($('input[name=customUrl]').val());
				if (url.indexOf('https://') !== 0 || url.indexOf('{z}') < 0) { note.text(<?php echo json_encode(__('Enter the tile address below to see this style.')); ?>); return; }
			}
			$('#map-preview').toggleClass('map-dark', !!s.dark);
			layer = L.tileLayer(url, {attribution: s.attribution, maxZoom: s.maxZoom, subdomains: s.subdomains}).addTo(map);
		};
		$('input[name=mapStyle]').on('change', show);
		$('input[name=cartoKey], input[name=stadiaKey], input[name=customUrl]').on('change', show);
		show();
	});
</script>
