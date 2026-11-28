Your own additions to a game profile go here and survive upgrades.

Create a file named like the game, for example iourt43.php, that returns an array with the same layout as
config/games/iourt43.php, but only with what you want to add or change:

<?php
return array(
	'maps' => array(
		'ut4_mymap' => array('My Map', 'description', 'ut4_mymap.png'),
	),
	'weapons' => array(
		'49' => array('New Weapon', 'description', '49.png'),
	),
);

Entries replace the shipped entry with the same key. Everything in this folder is kept by bin/upgrade.sh and
bin/upgrade.ps1. (A map picture needs no entry: put <mapname>.png in the maps folder, or use Dashboard > Game pictures.)
