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
 * @package       app.View.Errors
 * @since         XLRstats v3.0
 * @version       0.1
 */

?>
<?php
$this->assign('title', __('XLRstats • {0}', h($message)));
?>
<div class="exception-error">
	<h2><?php echo __('Oops! Something went wrong...'); ?></h2>
	<div><i class="icon-warning-sign"></i></div>
	<h1><?php echo h($message); ?></h1>

	<p>
		<?php if ((int)$error->getCode() === 404) : ?>
			<?php echo __('The requested address {0} was not found on this server.', "<strong>'" . h($url) . "'</strong>"); ?>
		<?php else : ?>
			<?php echo __('The request to {0} could not be completed.', "<strong>'" . h($url) . "'</strong>"); ?>
		<?php endif; ?>
	</p>
</div>

<?php if (\Cake\Core\Configure::read('debug')): ?>
	<pre><?php echo h($error->getTraceAsString()); ?></pre>
<?php endif; ?>
