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
 * Contents of the page footer, shared by all layouts (GitHub issue #2).
 *
 * The community links come from the options in Dashboard > Options > Website Options (community_url, forum_url,
 * discord_url and one link of your own: custom_link_name + custom_link_url). A link whose address is empty is not
 * shown, and a column without links is left out. The links of the original package (xlrstats.com, bigbrotherbot.net,
 * Echelon, the B3 news feed, PhpStorm) are gone: those sites are no longer maintained.
 *
 * Variables:
 *  - $variant  'columns' (default layout: one column per group) or 'inline' (dark themes: one line of links)
 */
use Cake\Core\Configure;

$variant = $variant ?? 'columns';
$serverId = Configure::read('server_id');
$option = fn(string $name): string => trim((string)Configure::read('options.' . $name));

// Community links typed in the Dashboard (only http(s) addresses or paths on this site are used)
$community = [];
foreach ([
	['community_url', $option('community_name') !== '' ? $option('community_name') : __('Our community site'), 'icon-globe'],
	['forum_url', __('Forums'), 'icon-comments'],
	['discord_url', __('Discord'), 'icon-comment'],
	['custom_link_url', $option('custom_link_name') !== '' ? $option('custom_link_name') : __('More'), 'icon-external-link'],
] as [$name, $label, $icon]) {
	$url = $this->XlrFunctions->safeUrl($option($name));
	if ($url !== null) {
		$community[] = [$label, $url, $icon, true];
	}
}

$page = fn(string ...$pass): array => ['plugin' => null, 'prefix' => false, 'controller' => 'pages', 'action' => 'display', 'server' => $serverId, ...$pass];
$about = [
	[__('About XLRstats'), $page('about', 'index'), 'icon-info-sign', false],
	[__('Terms of Service'), $page('tos'), 'icon-info-sign', false],
	[__('Cookie Policy'), $page('cookiepolicy'), 'icon-info-sign', false],
];

$link = function (array $item): string {
	[$label, $url, , $external] = $item;
	$options = $external ? ['target' => '_blank', 'rel' => 'noopener noreferrer'] : [];

	return $this->Html->link($label, $url, $options);
};

// Credit line: the licence asks that the original authors are named
$credits = __('Based on XLRstats by Mark Weirath and Özgür Uysal')
	. ' &middot; '
	. $this->Html->link('CC BY-NC-SA 3.0', 'https://creativecommons.org/licenses/by-nc-sa/3.0/', ['rel' => 'license noopener noreferrer', 'target' => '_blank'])
	. ' &middot; '
	. h((string)Configure::read('Xlr.version'))
	. ' &middot; '
	. $this->Html->link(__('Charts by Highcharts'), 'https://www.highcharts.com', ['target' => '_blank', 'rel' => 'noopener noreferrer']);

if ($variant === 'inline') : ?>
	<div class="footer-links">
		<?php echo implode(' | ', array_map($link, array_merge($community, $about))); ?>
	</div>
	<p><small><?php echo $credits; ?></small></p>
<?php
	return;
endif;

$columns = [];
if ($community) {
	$columns[] = [__('Community'), $community];
}
$columns[] = [__('About'), $about];
$span = 'span' . intdiv(12, count($columns));
?>
	<div class="row">
		<?php foreach ($columns as [$title, $items]) : ?>
		<div class="<?php echo $span; ?>">
			<h4><?php echo h($title); ?></h4>
			<ul class="icons-ul">
				<?php foreach ($items as $item) : ?>
				<li><i class="icon-li <?php echo $item[2]; ?>"></i><?php echo $link($item); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php endforeach; ?>
	</div>
	<div class="row">
		<div class="span12">
			<p class="text-center"><small><?php echo $credits; ?></small></p>
		</div>
	</div>
