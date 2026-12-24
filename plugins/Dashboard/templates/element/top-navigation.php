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
 * @package       app.Plugin.Dashboard.View.Elements
 * @since         XLRstats v3.0
 * @version       0.1
 */
?>
<div class="navbar navbar-inverse navbar-static-top">

	<div class="navbar-inner">

		<div class="container-fluid">

			<a class="btn btn-navbar" data-toggle="collapse" data-target=".nav-collapse">
				<span class="icon-bar"></span>
				<span class="icon-bar"></span>
				<span class="icon-bar"></span>
			</a>

			<?php
			echo $this->Html->link($this->Branding->adminLogo(array(
					'alt' => 'XLRstats', )),
				'/dashboard',
				array(
					'class' => 'logo pull-left' . (\App\Service\BrandingService::has('admin') ? ' logo-custom' : ''),
					'escape' => false
				));
			?>

			<div class="clearfix">

				<ul class="global-links nav hidden-phone">

					<li class="<?php echo $this->getName() == 'Servers' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Servers'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Servers', 'action' => 'index')); ?>
					</li>

					<li class="<?php echo $this->getName() == 'AppUsers' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Users'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'AppUsers', 'action' => 'index')); ?>
					</li>

					<?php if ($user['Group']['level'] == 100): ?>

					<li class="<?php echo $this->getName() == 'ServerGroups' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Server Groups'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'ServerGroups', 'action' => 'index'));	?>
					</li>

					<li class="<?php echo $this->getName() == 'Options' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Options'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Options', 'action' => 'index')); ?>
					</li>

					<li class="<?php echo $this->getName() == 'GameImages' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Game pictures'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'GameImages', 'action' => 'index')); ?>
					</li>

					<li class="<?php echo $this->getName() == 'Location' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Map & location'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Location', 'action' => 'index')); ?>
					</li>

					<li class="<?php echo $this->getName() == 'Maintenance' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Maintenance'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Maintenance', 'action' => 'index')); ?>
					</li>

					<li class="<?php echo $this->getName() == 'Updates' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('Updates'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Updates', 'action' => 'index')); ?>
					</li>

					<?php endif ?>

					<li class="<?php echo $this->getName() == 'Visit Site' ? 'active' : ''; ?>">
						<?php echo $this->Html->link(__('<i class="icon-home"></i> Visit Site'), array('plugin' => null, 'prefix' => false, 'controller' => 'Pages', 'action' => 'display', 'home', 'server' => \Cake\Core\Configure::read('server_id')), array('escape' => false)); ?>
					</li>

				</ul>

				<!-- Global Links in Phones -->

				<ul class="nav pull-right global-links-mini visible-phone">

					<li class="dropdown">

						<a class="dropdown-toggle" data-toggle="dropdown" href="#">
							<i class="icon-2x icon-cog icon-white"></i>
							<b class="caret"></b>
						</a>

						<ul class="dropdown-menu">
							<li class="<?php echo $this->getName() == 'Servers' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Servers'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Servers', 'action' => 'index')); ?>
							</li>

							<?php if ($user['Group']['level'] == 100): ?>

							<li class="<?php echo $this->getName() == 'ServerGroups' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Server Groups'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'ServerGroups', 'action' => 'index')); ?>
							</li>

							<li class="<?php echo $this->getName() == 'AppUsers' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Users'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'AppUsers', 'action' => 'index')); ?>
							</li>

							<li class="<?php echo $this->getName() == 'Options' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Options'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Options', 'action' => 'index')); ?>
							</li>

							<li class="<?php echo $this->getName() == 'GameImages' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Game pictures'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'GameImages', 'action' => 'index')); ?>
							</li>

							<li class="<?php echo $this->getName() == 'Location' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Map & location'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Location', 'action' => 'index')); ?>
							</li>

							<li class="<?php echo $this->getName() == 'Maintenance' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Maintenance'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Maintenance', 'action' => 'index')); ?>
							</li>

							<li class="<?php echo $this->getName() == 'Updates' ? 'active' : ''; ?>">
								<?php echo $this->Html->link(__('Updates'), array('plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Updates', 'action' => 'index')); ?>
							</li>

							<?php endif ?>

						</ul>

					</li>

				</ul>

				<!-- /Global Links in Phones Ends -->

			</div><!--/.nav-collapse -->

		</div>

	</div>

</div>