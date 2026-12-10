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
 * @package       app.View.Elements
 * @since         XLRstats v3.0
 * @version       0.1
 */

echo '<li class="nav-header">' . __('Available Servers') . '</li>';

$servers = \Cake\Core\Configure::read('servers');

foreach ($servers as $server) {

	$serverName = $this->Data->serverName($server['id']);
	$serverName = $this->XlrFunctions->serverLabel($serverName);

	//indication and css class for inactive servers
	$class = null;
	$inactive = null;
	if ($server['active'] == 0) {
		$class = 'inactive';
		$inactive = __('(inactive)');
	}

	$gameIcon = $this->Html->image('ico/icon_' . $server['gamename'] . '.gif', array('class' => $class));
	/*
	 * A detail page (/1/map_stats/view/7) cannot be shown for another server: ids are different in every
	 * server's database, so the link would open the wrong record or a 404. Go to the list of the same
	 * section where there is one, otherwise to the home page of that server.
	 */
	$listPages = array('map_stats', 'weapon_stats', 'player_stats', 'penalties');
	if ((($this->getRequest()->getParam('pass')[0] ?? null) !== null)) {
		$controller = \Cake\Utility\Inflector::underscore((string)$this->getRequest()->getParam('controller'));
		$target = in_array($controller, $listPages, true)
			? array('plugin' => null, 'controller' => $controller, 'action' => 'index', 'server' => $server['id'])
			: array('plugin' => null, 'controller' => 'Pages', 'action' => 'display', 'home', 'server' => $server['id']);
		echo '<li>' . $this->Html->link($gameIcon . $serverName . ' ' . $inactive, $target,
				array('class' => $class, 'escape' => false)) . '</li>';
	} else {
		echo '<li>' . $this->Html->link($gameIcon . $serverName,
				array(
					'plugin' => $this->getRequest()->getParam('plugin'),
					'controller' => $this->getRequest()->getParam('controller'),
					'action' => $this->getRequest()->getParam('action'),
					'server' => $server['id'],
				),
				array('escape' => false)) . '</li>';
	}
}