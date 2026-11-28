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
 * @package       app.View.Feeds
 * @since         XLRstats v3.0
 * @version       0.1
 */

?>

<?php if (empty($feedInfo) || empty($feedInfo['title'])) : ?>
<p><?php echo __('The news feed is currently not available.'); ?></p>
<?php return; endif; ?>
<?php
$allowed = '<p><br><a><b><i><strong><em><ul><ol><li><img>';
$clean = function ($html) use ($allowed) {
	$html = strip_tags((string)$html, $allowed);
	// drop inline event handlers and javascript: urls from the remaining tags
	$html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
	return preg_replace('/(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'>\s]*/i', '$1=$2#', $html);
};
$safeUrl = function ($url) {
	$url = is_array($url) ? '' : trim((string)$url);
	return preg_match('#^https?://#i', $url) ? $url : null;
};
?>
<h3><?php echo $this->Html->link((string)$feedInfo['title'], $safeUrl($feedInfo['link'] ?? '') ?? '#', array(
	'title'		=>	__('Click to visit website'),
	'target'	=>	'_blank',
	'rel'		=>	'noopener noreferrer',
))?></h3>
<div><?php echo $clean($feedInfo['description'] ?? '') ?></div>

<?php

foreach ($data as $feedItem) {
	echo '<p>';
	echo '<h5>' . h($feedItem['title'] ?? '') . '</h5>';
	echo '(Date: ' . h($feedItem['pubDate'] ?? '') . ')';
	echo '<div>' . $clean($feedItem['description'] ?? '') . '</div>';
	echo '<div> [' . $this->Html->link(__('Read more'), $safeUrl($feedItem['link'] ?? '') ?? '#', array(
		'title'		=>	__('Click to read more'),
		'target'	=>	'_blank',
		'rel'		=>	'noopener noreferrer',
		)
	) . ']';
	if ($safeUrl($feedItem['comments'] ?? '')) {
		echo ' [' . $this->Html->link(__('Comment'), $safeUrl($feedItem['comments']), array(
			'title'		=>	__('Click to comment'),
			'target'	=>	'_blank',
			'rel'		=>	'noopener noreferrer',
			)
		) . ' ]';
	}
	echo '</div>';
	echo '</p>';
}
