<?php
/**
 * Credit line the licence of the IP location data asks for (DB-IP: a link; MaxMind GeoLite2: a sentence with a link).
 * Shown only when the downloaded database is in use (bin/cake geoip).
 */
$credit = \App\Service\GeoIpService::credit();
if ($credit) : ?>
<div class="container">
	<p class="text-center muted"><small><?php
		echo h($credit['text']);
		echo $this->Html->link($credit['label'], $credit['url'], ['target' => '_blank', 'rel' => 'noopener noreferrer']);
	?></small></p>
</div>
<?php endif; ?>
