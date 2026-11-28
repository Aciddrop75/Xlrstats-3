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

<?php
$gaAccount = trim((string)\Cake\Core\Configure::read('options.google_analytics_account'));
if ($gaAccount !== '') :
	$gaJson = json_encode($gaAccount, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	if (str_starts_with($gaAccount, 'G-')) : ?>
	<script type="text/javascript">
		if (!(window.jQuery && jQuery.cookie && jQuery.cookie('cc_cookie_decline') == "cc_cookie_decline")) {
			// Google Analytics 4 (tracking is skipped when cookies are declined)
			var gaScript = document.createElement('script');
			gaScript.async = true;
			gaScript.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(<?php echo $gaJson; ?>);
			document.head.appendChild(gaScript);
			window.dataLayer = window.dataLayer || [];
			function gtag() { dataLayer.push(arguments); }
			gtag('js', new Date());
			gtag('config', <?php echo $gaJson; ?>);
		}
	</script>
	<?php else : ?>
	<script type="text/javascript">
		if (jQuery.cookie('cc_cookie_decline') == "cc_cookie_decline") {
			// Track visits unless cookies are declined
		} else {
			var _gaq = _gaq || [];
			_gaq.push(['_setAccount', <?php echo $gaJson; ?>]);
			_gaq.push(['_trackPageview']);

			(function () {
				var ga = document.createElement('script');
				ga.type = 'text/javascript';
				ga.async = true;
				ga.src = ('https:' == document.location.protocol ? 'https://ssl' : 'http://www') + '.google-analytics.com/ga.js';
				var s = document.getElementsByTagName('script')[0];
				s.parentNode.insertBefore(ga, s);
			})();
		}
	</script>
	<?php endif;
endif;
