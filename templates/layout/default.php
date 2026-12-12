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
 * @package       app.Layouts
 * @since         XLRstats v3.0
 * @version       0.1
 */
?>
<!DOCTYPE html>
<!--[if lt IE 7]>      <html class="no-js lt-ie9 lt-ie8 lt-ie7"> <![endif]-->
<!--[if IE 7]>         <html class="no-js lt-ie9 lt-ie8"> <![endif]-->
<!--[if IE 8]>         <html class="no-js lt-ie9"> <![endif]-->
<!--[if gt IE 8]><!--> <html class="no-js"> <!--<![endif]-->
	<head>
		<?php
		echo $this->Html->charset();
		?>
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="color-scheme" content="light dark">
		<title><?php echo $this->fetch('title'); ?></title>
		<?php
		// Sets the Light / Dark / System theme before the page is drawn: keep it first and without async/defer.
		echo $this->Html->script('xlrstats.theme');
		echo $this->Html->meta('icon');

		echo $this->Html->css('xlrstats.generic');
		echo $this->Html->css('xlrstats.responsive');
		echo $this->Html->css('xlrstats.theme');
		echo $this->Html->css('https://fonts.googleapis.com/css?family=Lato:400,700');
		echo $this->Html->css('https://fonts.googleapis.com/css?family=Cuprum:400,400italic,700,700italic');

		echo $this->fetch('meta');
		echo $this->fetch('css');

		echo $this->Html->script('modernizr-2.6.2-respond-1.1.0.min'); //Modernizr
		echo $this->Html->script('jquery-1.8.2.min'); //jQuery library
		echo $this->Html->script('jquery.dataTables.min'); //dataTables jQuery plugin
		echo $this->Html->script('paging'); // bootstrap pagination plugin for dataTables
		echo $this->Html->script('bootstrap.min'); //twitter bootstrap scripts
		/* If we use cookies we must ask user permission by European law */
		if (\Cake\Core\Configure::read('options.must_accept_cookies')) {
			echo $this->Html->script('jquery.cookie.js');
			echo $this->Html->script('jquery.cookiecuttr.js');
		};

		//To work with less files, uncomment two lines below and comment out the xlrstats.generic.css line above (echo $this->Html->css('xlrstats.generic');)
		//echo $this->Html->css('less/xlrstats.generic.less?', 'stylesheet/less');
		//echo $this->Html->script('less-1.5.0.min'); //Just for development

		echo $this->fetch('script');

		?>
		<script type='text/javascript'>
			$(document).ready(function() {
				$('[rel=tooltip]').tooltip();
				$('[rel=popover]').popover();
			});
		</script>
	</head>

	<body>
		<?php
		if (\Cake\Core\Configure::read('options.must_accept_cookies') == true) {
		$cookiePolicyLink = $this->Html->link('read our cookie policy here', array('plugin' => null, 'controller' => 'pages', 'action' => 'display', 'server' => \Cake\Core\Configure::read('server_id'), 'cookiepolicy'));
		echo $this->Html->scriptBlock("
			$(document).ready(function () {
				$.cookieCuttr({
					cookieAnalytics: false,
					cookieDeclineButton: true,
					cookieCutter: true,
					cookieDisable: '.uses-cookie',
					cookieMessage: 'We use cookies to make this website work and to track visits. You can {{cookiePolicyLink}}. ',
					cookiePolicyLink: '$cookiePolicyLink'
					});
				});
		");
		} ?>

		<?php echo $this->element('google-analytics'); ?>

		<!--[if lt IE 7]>
		<p class="chromeframe">You are using an outdated browser. <a href="http://browsehappy.com/">Upgrade your browser today</a> or <a href="http://www.google.com/chromeframe/?redirect=true">install Google Chrome Frame</a> to better experience this site.</p>
		<![endif]-->

		<!-- Main Container -->
		<div class="container boxed">

			<header class="row site-header">
				<div class="span4">
					<span class="logo">
						<?php
						$logo = $this->Branding->logo(array('alt' => 'XLRstats', 'class' => 'logo-light'));
						if (\App\Service\BrandingService::webPath('logo') === null) {
							// Stock logo: a light-lettered copy for the dark theme. A custom logo is used as it is.
							$logo .= $this->Html->image('logo-dark.png', array('alt' => 'XLRstats', 'class' => 'logo-dark'));
						}
						echo $this->Html->link($logo, '/', array('escape' => false));
						?>
					</span>
				</div>
				<div class="span8 header-tools">
					<?php echo $this->element('theme_switcher'); ?>
					<?php echo $this->element('login'); ?>
				</div>
			</header>

			<!-- Navigation -->
			<?php echo $this->element('menu'); ?>
			<!-- /Navigation End -->

			<!-- Carousel -->
			<?php
			/**
			 * Display carousel if current page is home page
			 */
			if ($this->XlrFunctions->isHome()) {
				echo $this->element('carousel');
			}
			?>
			<!-- /Carousel End -->

			<!-- ServerInfoBlock -->
			<?php
			/**
			 * Display compact server name if current page is not home page
			 */
			if (!$this->XlrFunctions->isHome()) {
				echo $this->element('server_info', array(
					'serverNameBig' => false,
					'serverNameCompact' => true,
					'serverStats' => false,
				));
			}
			?>
			<!-- /ServerInfoBlock End -->

			<?php
			/**
			 * Show all available flash messages
			 */
			echo $this->TwitterBootstrap->flashes(array('closable' => true));
			?>

			<?php echo $this->fetch('content'); ?>

			<!-- Footer -->
			<footer class="footer stretch">
				<div class="container">
					<?php echo $this->element('footer_links'); ?>
				</div>
				<?php echo $this->element('geoip_credit'); ?>
			</footer>
			<!-- /Footer End -->

		<?php
		//echo $this->element('sql_dump');
		?>

		</div>
		<!-- /Main Container End -->
	</body>
</html>
