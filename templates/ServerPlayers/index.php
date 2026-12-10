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
 * @package       app.View.ServerPlayers
 * @since         XLRstats v3.0
 * @version       0.1
 */

//pr($serverPlayers);
//pr($playerPositions);
//pr($serverLocation);

$serverInfo = $this->Data->serverInfo();

/**
 * Map (Leaflet + OpenStreetMap data; settings: Xlr.map in config). Coordinates that equal the GeoIP "unknown"
 * default (middle of the Atlantic) are not drawn.
 */
$unknown = static fn ($lat, $lng): bool => (string)$lat === \App\Service\GeoIpService::DEFAULT_LATITUDE
	&& (string)$lng === \App\Service\GeoIpService::DEFAULT_LONGITUDE;
$mapOn = !empty($mapSettings['enabled']);
if ($mapOn) {
	$markers = [];
	$serverParts = array_pad(explode(',', (string)$serverLocation), 2, '');
	$serverLat = (float)$serverParts[0];
	$serverLng = (float)$serverParts[1];
	$serverKnown = $serverParts[0] !== '' && !$unknown($serverParts[0], $serverParts[1]);
	// $playerPositions has one entry per player in the same order as the team tables below; the position in that list
	// is the number that ties the pin symbol in a table row to its marker
	if (!empty($mapSettings['players'])) {
		foreach ($playerPositions as $number => $marker) {
			if ($unknown($marker['latitude'], $marker['longitude'])) {
				continue;
			}
			$markers[] = [(float)$marker['latitude'], (float)$marker['longitude'], strip_tags((string)$marker['client']), $number];
		}
	}
	$pinned = array_column($markers, 3);
	$mapData = [
		'tiles' => $mapSettings['tiles'],
		'attribution' => $mapSettings['attribution'],
		'dark' => $mapSettings['dark'],
		'maxZoom' => $mapSettings['maxZoom'],
		'subdomains' => $mapSettings['subdomains'],
		'recent' => $recentPlaces ?? [],
		'recentLabel' => (int)$mapSettings['recentDays'] > 0
			? __('{0} player(s) in the last {1} days', '%n', (int)$mapSettings['recentDays'])
			: __('{0} player(s)', '%n'),
		'zoom' => $mapSettings['zoom'],
		'server' => $serverKnown ? [$serverLat, $serverLng, __('Server location')] : null,
		'players' => $markers,
		'serverIcon' => $this->Url->build('/img/worldmap-icons/server.png'),
		'playerIcon' => $this->Url->build('/img/worldmap-icons/player.png'),
		'leafletImages' => $this->Url->build('/leaflet/images/'),
	];
	$this->Html->css('/leaflet/leaflet.css', ['block' => true]);
	$this->Html->script('/leaflet/leaflet.js', ['block' => true]);
}
?>
<?php if ($mapOn) : ?>
<style type="text/css">
	/* dark background from the standard map: the tiles are inverted in the browser, the pins stay as they are */
	#map_canvas.map-dark { background: #1b1d21; }
	#map_canvas.map-dark .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(0.92) contrast(0.9) saturate(0.55); }
</style>
<script type="text/javascript">
	$(function() {
		var d = <?php echo json_encode($mapData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;
		if (typeof L === 'undefined') { $('#map_canvas').hide(); return; }
		L.Icon.Default.imagePath = d.leafletImages;
		var map = L.map('map_canvas', {worldCopyJump: true, minZoom: 1, scrollWheelZoom: false});
		L.tileLayer(d.tiles, {attribution: d.attribution, maxZoom: d.maxZoom, subdomains: d.subdomains}).addTo(map);
		if (d.dark) { $('#map_canvas').addClass('map-dark'); }
		var icon = function (url) {
			return L.icon({iconUrl: url, iconSize: [32, 37], iconAnchor: [16, 37], popupAnchor: [0, -34]});
		};
		var points = [];
		var pins = {};
		// where the players of the last days came from (places and numbers only): the map is never empty
		$.each(d.recent, function (i, r) {
			points.push([r[0], r[1]]);
			L.circleMarker([r[0], r[1]], {radius: Math.min(22, 5 + 3 * Math.sqrt(r[2])), weight: 1, color: '#f89406', fillColor: '#f89406', fillOpacity: 0.4})
				.addTo(map).bindPopup($('<div>').text((r[3] ? r[3] + ': ' : '') + d.recentLabel.replace('%n', r[2]))[0]);
		});
		if (d.server) {
			points.push([d.server[0], d.server[1]]);
			L.marker([d.server[0], d.server[1]], {icon: icon(d.serverIcon), zIndexOffset: 1000})
				.addTo(map).bindPopup($('<div>').text(d.server[2])[0]);
		}
		$.each(d.players, function (i, p) {
			points.push([p[0], p[1]]);
			pins[p[3]] = L.marker([p[0], p[1]], {icon: icon(d.playerIcon), zIndexOffset: 500}).addTo(map).bindPopup($('<div>').text(p[2])[0]);
		});
		// the pin symbol in the player tables: bring the map into view, centre it on that player and open the pop-up
		$(document).on('click', '.show-pin', function (e) {
			e.preventDefault();
			var m = pins[$(this).data('pin')];
			if (!m) { return; }
			$('html, body').animate({scrollTop: Math.max(0, $('#map_canvas').offset().top - 60)}, 250);
			map.invalidateSize();
			map.setView(m.getLatLng(), Math.max(map.getZoom(), 6), {animate: true});
			m.openPopup();
		});
		if (points.length > 1) {
			map.fitBounds(points, {padding: [40, 40], maxZoom: d.zoom + 3});
		} else if (points.length === 1) {
			map.setView(points[0], d.zoom);
		} else {
			map.setView([25, 10], 2);
		}
		map.once('focus', function () { map.scrollWheelZoom.enable(); });
	});
</script>

<div class="row">
	<div class="span12">
		<div id="map_canvas" class="center stretch" style="height: 340px; margin-bottom:5px;"></div>
		<p class="muted" style="margin-bottom:15px;"><small>
			<?php if (!empty($recentPlaces)) : ?>
				<?php echo (int)$mapSettings['recentDays'] > 0
					? __('Orange circles: where the players of the last {0} days came from (places found from IP addresses, approximate; no names).', (int)$mapSettings['recentDays'])
					: __('Orange circles: where our players came from (places found from IP addresses, approximate; no names).'); ?>
			<?php endif; ?>
		</small></p>
	</div>
</div>
<?php endif; ?>

<div class="row">
	<div class="span12">
		<?php echo $this->element('server_info', array(
		'serverName' => false,
		'serverNameCompact' => false,
		'serverStats' => true,
		));
		?>
	</div>
</div>

<div class="row">
	<div class="span12">
		<div class="pull-right muted">
			<?php
			if (isset($serverInfo['lastupdate'])) {
				echo __('Status last updated:') . ' ' . $this->Time->format($serverInfo['lastupdate'], 'F jS, Y h:i A') . ', ';
			}
			echo count($serverPlayers) . ' teams active.'?>
		</div>
	</div>
</div>


<?php
if (empty($serverPlayers)) { ?>
	<div class="row">
		<div class="span12">
			<h2><?php echo __('No players online!') ?></h2>
		</div>
	</div>

	<?php
} else {
	?>
	<div class="row">
	<?php
	$pinNumber = -1; // position of the player in $playerPositions
	foreach ($serverPlayers as $teamnr => $team) { ?>
		<div class="span4 league">
			<div class="league-title"><h4>
				<a href="#""><?php echo $this->XlrFunctions->getTeamName($teamnr); ?></a>
			</h4></div>
			<table class="table table-hover">
	<?php
		$position = 0;
		$registeredCount = 0;

		echo $this->Html->tableHeaders(array(
			__(''),
			__('Name'),
			__('Rank'),
			__('From'),
			__('Score <small>(skill)</small>'),
		));
		foreach ($team as $k => $v) {
			$position++;
			$pinNumber++;

			if (isset($v['ServerPlayer']['Score'])) {
				$score = '<strong>' . $v['ServerPlayer']['Score'] . '</strong>';
			} else {
				$score = 'n.a.';
			};
			if (isset($v['ServerPlayer']['skill'])) {
				$registeredCount++;
				$score .= ' <small>(' . $this->Number->format($v['ServerPlayer']['skill'], array(
						'places' => 0,
						'before' => null,
						'thousands' => '.'
					)) . ')</small>';
			}
			if (isset($v['ServerPlayer']['rank'])) {
				$positionBadge = '<span class="badge badge-success">' . $position . '</span>';
				$rank = $this->Html->image('ranks/' . \Cake\Core\Configure::read('rank.' . $v['ServerPlayer']['rank'] . '.2'), array(
					'rel' => 'tooltip',
					'data-original-title' => \Cake\Core\Configure::read('rank.' . $v['ServerPlayer']['rank'] . '.0'),
					'style' => 'cursor:pointer; width:20px; height:20px;',
				));
			} else {
				$rank = '<span class="icon-stack" rel="tooltip" title="' . __('Unregistered player') . '"><i class="icon-circle icon-stack-base icon-muted"></i><i class="icon-user"></i></span>';
				$positionBadge = '<span class="badge">' . $position . '</span>';
			}
			if (isset($v['ServerPlayer']['flag'])) {
				$flag = $this->Html->image('flags/' . $v['ServerPlayer']['flag'][0] . '.gif', array(
					'rel' => 'tooltip',
					'data-original-title' => $v['ServerPlayer']['flag'][1],
					'style' => 'cursor:pointer',
				));
			} else {
				$flag = $this->Html->image('flags/-.gif');
			}
			// symbol next to the flag: show the pin of this player on the map
			if ($mapOn && in_array($pinNumber, $pinned, true)) {
				$flag .= ' <a href="#map_canvas" class="show-pin" data-pin="' . $pinNumber . '" rel="tooltip" data-original-title="' . h(__('Show this player on the map')) . '"><i class="icon-map-marker"></i></a>';
			}

			$trunkedName = $this->Text->truncate($v['ServerPlayer']['Name'],
				12,
				array(
					'ending'	=> '...',
					'exact'		=> true,
				));
			if ($trunkedName != $v['ServerPlayer']['Name']) {
				$trunkedName = '<span rel="tooltip" data-original-title="' . $this->XlrFunctions->fixName($v['ServerPlayer']['Name']) . '">' . $this->XlrFunctions->fixName($trunkedName) . '</span>';
			} else {
				$trunkedName = $this->XlrFunctions->fixName($trunkedName);
			}
			if (isset($v['ServerPlayer']['playerstats_id'])) {
				$name = $this->Html->link($trunkedName, array(
					'plugin' => null,
					'controller' => 'player_stats',
					'action' => 'view',
					'server' => \Cake\Core\Configure::read('server_id'),
					$v['ServerPlayer']['playerstats_id']
				), array(
					'escape' => false
				));
			} else {
				$name = $trunkedName;
			}
			/* If the team name is 'Spectators', remove the positional badge */
			if ($this->XlrFunctions->getTeamName($teamnr) == 'Spectators') {
				$positionBadge = '';
			}

			echo $this->Html->tableCells(array(
				$positionBadge,
				$name,
				$rank,
				$flag,
				$score
			));
		} ?>

			<tr><td colspan="5" style="text-align: right" class="muted"><small><?php echo $this->Number->toPercentage($registeredCount / $position * 100, 0) . ' ' . __('of this team is competing in XLRstats.') ?></small></td></tr>
			</table></div>

	<?php
	}
	?>
	</div>
<?php
}

