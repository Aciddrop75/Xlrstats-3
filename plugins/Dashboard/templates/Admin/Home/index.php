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
 * @package       app.Plugin.Dashboard.View.Home
 * @since         XLRstats v3.0
 * @version       0.1
 */

$serverInfo = $this->Data->serverInfo();
$serverName = $this->XlrFunctions->stripColors($serverInfo['sv_hostname']);
$this->assign('title', __('{0} • XLRstats', $serverName));
?>

<div>
	<h2><?php echo $serverName; ?></h2>
	<blockquote><?php
		echo __('This information is retrieved from the status of the server.<br />Use the menu on the left to modify the server connection settings and XLRstats options.');
		?>
	</blockquote>
	<?php
	//pr($serverInfo);
	$dataLength = count($serverInfo);
	$half = $dataLength / 2;
	$counter = 0;
	?>
</div>

<div class="row">
	<div class="span5 pull-left">
		<?php
		ksort($serverInfo);
		foreach ($serverInfo as $k => $v) {
			$counter++;
			if ($counter == round($half)) {
				echo '</div>';
				echo '<div class="span5 pull-right">';
			}
			echo $counter . ': <strong>' . h($k) . '</strong>: ' . h(is_scalar($v) ? (string)$v : json_encode($v)) . '<br />';
		}
		?>
	</div>
</div>
