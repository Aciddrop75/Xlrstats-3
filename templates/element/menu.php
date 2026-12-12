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
?>
<div class="navigation">
	<div class="navbar navbar-inverse stretch">
		<div class="navbar-inner">
			<div>
				<!-- .btn-navbar is used as the toggle for collapsed navbar content -->
				<a class="btn btn-navbar" data-toggle="collapse" data-target=".nav-collapse">
					<span class="icon-bar"></span>
					<span class="icon-bar"></span>
					<span class="icon-bar"></span>
				</a>
				<div class="nav-collapse collapse">
					<ul class="nav">
						<li>
							<?php
							// Option "homelink"; the old default (www.xlrstats.com, no longer maintained) means the home page here
							$homeLink = $this->XlrFunctions->safeUrl(\Cake\Core\Configure::read('options.homelink'));
							if ($homeLink === null || preg_match('#^https?://(www\.)?xlrstats\.com/?$#i', $homeLink)) {
								$homeLink = $this->Url->build('/');
							}
							?>
							<a href="<?php echo h($homeLink) ?>">HOME</a>
						</li>
						<li <?php if($this->getName() == 'Pages') echo 'class="active"'; ?>> 
							<?php echo $this->Html->link(__('XLRSTATS'), array('plugin' => null, 'prefix' => false, 'controller' => 'pages', 'action' => 'display', 'server' => \Cake\Core\Configure::read('server_id'), 'home')); ?>
						</li>
						<li class="dropdown <?php if($this->getName() == 'Leagues') echo 'active'; ?>">
							<a href="#" class="dropdown-toggle" data-toggle="dropdown"><?php echo __('LEAGUES') ?> <b class="caret"></b></a>
							<ul class="dropdown-menu">
								<?php echo $this->element('menu_leagues');  ?>
							</ul>
						</li>
						<li <?php if($this->getName() == 'WeaponStats') echo 'class="active"'; ?>>
							<?php echo $this->Html->link(__('WEAPONS'), array('plugin' => null, 'prefix' => false, 'controller' => 'weapon_stats', 'action' => 'index', 'server' => \Cake\Core\Configure::read('server_id'))); ?>
						</li>
						<li <?php if($this->getName() == 'MapStats') echo 'class="active"'; ?>>
							<?php echo $this->Html->link(__('MAPS'), array('plugin' => null, 'prefix' => false, 'controller'	=> 'map_stats', 'action' => 'index', 'server' => \Cake\Core\Configure::read('server_id'))); ?>
						</li>
						<?php if (\Cake\Core\Configure::read('options.show_banlist')): ?>
							<li <?php if($this->getName() == 'Penalties') echo 'class="active"'; ?>>
								<?php
								if (\Cake\Core\Configure::read('options.show_bans_only')) $penName = __('BANLIST');
								else $penName = __('PENALTIES');
								echo $this->Html->link($penName, array('plugin' => null, 'prefix' => false, 'controller'	=> 'penalties', 'action' => 'index', 'server' => \Cake\Core\Configure::read('server_id'))); ?>
							</li>
						<?php endif; ?>
						<?php if (\Cake\Core\Configure::read('globals.feed')): ?>
							<li <?php if($this->getName() == 'Feeds') echo 'class="active"'; ?>>
								<?php echo $this->Html->link(__('NEWS'), array('plugin' => null, 'prefix' => false, 'controller' => 'feeds', 'action' => 'index', 'server' => \Cake\Core\Configure::read('server_id'))); ?>
							</li>
						<?php endif; ?>
					</ul>
					<?php
					if ($this->getRequest()->getParam('plugin') != 'dashboard'):
						$serverCount = count(\Cake\Core\Configure::read('servers'));
						if($serverCount > 1):
							?>
							<ul class="nav pull-right">
								<li class="divider-vertical"></li>
								<li class="dropdown">
									<a href="#" class="dropdown-toggle" data-toggle="dropdown"><?php echo __('SERVERS') ?> <b class="caret"></b></a>
									<ul class="dropdown-menu uses-cookie">
										<?php echo $this->element('menu_servers'); ?>
									</ul>
								</li>
							</ul>
						<?php
						endif;
					endif;
						echo $this->Form->create(null, array('url' => '/' . \Cake\Core\Configure::read('server_id') . '/player_stats/search', 'class' => 'navbar-search pull-right'));
						echo $this->Form->control("q", array('label' => false, 'class' => 'search-query span2', 'placeholder' => 'Player Search'));
						echo $this->Form->end();
					?>
				</div><!--/.nav-collapse -->
			</div>
		</div>
	</div>
</div>