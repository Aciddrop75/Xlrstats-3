<?php
/**
 * XLRstats : Real Time Player Stats (http://www.xlrstats.com)
 * (CC) BY-NC-SA 2005-2013, Mark Weirath, Özgür Uysal
 *
 * Licensed under the Creative Commons BY-NC-SA 3.0 License
 * Redistributions of files must retain the above copyright notice.
 *
 * Light / Dark / System colour picker. webroot/js/xlrstats.theme.js does the work; the choice stays in the browser.
 *
 * @link          http://www.xlrstats.com
 * @license       Creative Commons BY-NC-SA 3.0 License (https://creativecommons.org/licenses/by-nc-sa/3.0/)
 * @package       app.View.Elements
 */
$icons = [
	'light' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4.5"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8"/></svg>',
	'dark' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11z"/></svg>',
	'system' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>',
];
$choices = [
	'light' => __('Light'),
	'dark' => __('Dark'),
	'system' => __('System (follow my device)'),
];
?>
<div class="btn-group theme-switcher">
	<button type="button" class="btn btn-small dropdown-toggle" data-toggle="dropdown"
		aria-haspopup="true" title="<?php echo h(__('Colour theme')); ?>">
		<span class="theme-switcher-icon" data-theme-current="system" aria-hidden="true"><?php
			foreach ($icons as $value => $icon) {
				echo '<span class="theme-icon theme-icon-' . $value . '">' . $icon . '</span>';
			}
		?></span>
		<span class="theme-switcher-label"><?php echo h(__('Theme')); ?></span>
		<span class="caret"></span>
	</button>
	<ul class="dropdown-menu pull-right" role="menu">
		<?php foreach ($choices as $value => $label): ?>
		<li>
			<a href="#" role="menuitemradio" aria-checked="false" data-theme-set="<?php echo $value; ?>">
				<span class="theme-icon" aria-hidden="true"><?php echo $icons[$value]; ?></span>
				<?php echo h($label); ?>
				<i class="icon-ok theme-choice-check" aria-hidden="true"></i>
			</a>
		</li>
		<?php endforeach; ?>
	</ul>
</div>
