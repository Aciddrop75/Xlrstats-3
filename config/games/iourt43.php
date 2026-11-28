<?php
/**
 * XLRstats : Real Time Player Stats (http://www.xlrstats.com)
 * (CC) BY-NC-SA 2005-2013, Mark Weirath, Özgür Uysal
 *
 * Licensed under the Creative Commons BY-NC-SA 3.0 License
 * Redistributions of files must retain the above copyright notice.
 *
 * Urban Terror 4.3 / 4.3.4 game profile (gamename "iourt43" in the B3 / XLRstats database).
 *
 * Weapon keys are the numeric means-of-death (MOD) ids that the B3 iourt43 parser stores in xlr_weaponstats.name.
 * From id 42 up they differ from 4.2 (42 = FR-F1, 43 = Benelli M4, 44 = P90, 45 = Magnum, 46 = TOD-50, 47 = Flag,
 * 48 = Goomba Stomp), which is why 4.3 has its own profile.
 *
 * Images are LOCAL files below webroot/img/ (see WEAPON_IMAGES.md). Weapons: <id>.png in games/iourt43/weapons/,
 * maps: <mapname>.png in games/iourt43/maps/. A missing file falls back to default.png of its folder.
 *
 * @link          http://www.xlrstats.com
 * @license       Creative Commons BY-NC-SA 3.0 License (http://creativecommons.org/licenses/by-nc-sa/3.0/)
 * @package       app.Config.games
 * @since         XLRstats v3.0
 * @version       0.2
 */

return array(
	'gameName' => 'Urban Terror 4.3',

	/**
	 * Team names, by the number B3 stores for the player's team (TEAM_UNKNOWN -1, TEAM_FREE 0, TEAM_SPEC 1,
	 * TEAM_RED 2, TEAM_BLUE 3). B3's Urban Terror parser cannot map the team "free", so in free-for-all style games
	 * (and for a player whose team B3 has not seen yet) the team is -1: it is shown as "Players", not as a number.
	 */
	'teams' => array(
		'-1' => 'Players',
		'0' => 'Free for all',
		'1' => 'Spectators',
		'2' => 'Red team',
		'3' => 'Blue team',
	),

	'maps' => array(
		//Map image path: a folder below webroot/img/ (or a full http(s):// address)
		'image_path' => 'games/iourt43/maps/',

		//*********************
		// Map names (add your own custom maps here: 'ut4_mymap' => array('My Map', 'description', 'ut4_mymap.png'))
		//*********************
		'ut4_abbey' => array('Abbey', 'description', 'ut4_abbey.png'),
		'ut4_algiers' => array('Algiers', 'description', 'ut4_algiers.png'),
		'ut4_ambush' => array('Ambush', 'description', 'ut4_ambush.png'),
		'ut4_austria' => array('Austria', 'description', 'ut4_austria.png'),
		'ut4_bohemia' => array('Bohemia', 'description', 'ut4_bohemia.png'),
		'ut4_casa' => array('Casa', 'description', 'ut4_casa.png'),
		'ut4_cascade' => array('Cascade', 'description', 'ut4_cascade.png'),
		'ut4_commune' => array('Commune', 'description', 'ut4_commune.png'),
		'ut4_crossing' => array('Crossing', 'description', 'ut4_crossing.png'),
		'ut4_docks' => array('Docks', 'description', 'ut4_docks.png'),
		'ut4_dressingroom' => array('Dressing Room', 'description', 'ut4_dressingroom.png'),
		'ut4_eagle' => array('Eagle', 'description', 'ut4_eagle.png'),
		'ut4_elgin' => array('Elgin', 'description', 'ut4_elgin.png'),
		'ut4_firingrange' => array('Firing Range', 'description', 'ut4_firingrange.png'),
		'ut4_ghosttown' => array('Ghost Town', 'description', 'ut4_ghosttown.png'),
		'ut4_harbortown' => array('Harbortown', 'description', 'ut4_harbortown.png'),
		'ut4_herring' => array('Herring', 'description', 'ut4_herring.png'),
		'ut4_kingdom' => array('Kingdom', 'description', 'ut4_kingdom.png'),
		'ut4_kingpin' => array('Kingpin', 'description', 'ut4_kingpin.png'),
		'ut4_mandolin' => array('Mandolin', 'description', 'ut4_mandolin.png'),
		'ut4_mykonos_a17' => array('Mykonos', 'description', 'ut4_mykonos_a17.png'),
		'ut4_oildepot' => array('Oil Depot', 'description', 'ut4_oildepot.png'),
		'ut4_orbital_sl' => array('Orbital', 'description', 'ut4_orbital_sl.png'),
		'ut4_paris' => array('Paris', 'description', 'ut4_paris.png'),
		'ut4_prague' => array('Prague', 'description', 'ut4_prague.png'),
		'ut4_raiders' => array('Raiders', 'description', 'ut4_raiders.png'),
		'ut4_ramelle' => array('Ramelle', 'description', 'ut4_ramelle.png'),
		'ut4_ricochet' => array('Ricochet', 'description', 'ut4_ricochet.png'),
		'ut4_riyadh' => array('Riyadh', 'description', 'ut4_riyadh.png'),
		'ut4_sanc' => array('Sanctuary', 'description', 'ut4_sanc.png'),
		'ut4_snoppis' => array('Snoppis', 'description', 'ut4_snoppis.png'),
		'ut4_suburbs' => array('Suburbs', 'description', 'ut4_suburbs.png'),
		'ut4_subway' => array('Subway', 'description', 'ut4_subway.png'),
		'ut4_swim' => array('Swim', 'description', 'ut4_swim.png'),
		'ut4_thingley' => array('Thingley', 'description', 'ut4_thingley.png'),
		'ut4_tohunga_b8' => array('Tohunga', 'description', 'ut4_tohunga_b8.png'),
		'ut4_tombs' => array('Tombs', 'description', 'ut4_tombs.png'),
		'ut4_toxic' => array('Toxic', 'description', 'ut4_toxic.png'),
		'ut4_turnpike' => array('Turnpike', 'description', 'ut4_turnpike.png'),
		'ut4_uptown' => array('Uptown', 'description', 'ut4_uptown.png'),
		'ut4_village' => array('Village', 'description', 'ut4_village.png'),

		'unknown' => array('Custom Map', 'description', 'default.png'),
		'None' => array('-Unknown-', 'description', 'default.png'),
	),

	'weapons' => array(
		//Weapon image path: a folder below webroot/img/ (or a full http(s):// address)
		'image_path' => 'games/iourt43/weapons/',

		//*********************
		// Weapon names - keys are the Urban Terror 4.3 MOD ids
		//*********************
		'0' => array('Unknown', 'description', '0.png'),
		'1' => array('Drowning', 'description', '1.png'),
		'3' => array('Meltdown', 'description', '3.png'),
		'5' => array('Telefragged', 'description', '5.png'),
		'6' => array('Doing the Lemming thing', 'description', '6.png'),
		'7' => array('Suicide', 'description', '7.png'),
		'9' => array('Damage by triggers', 'description', '9.png'),
		'10' => array('Changing Team', 'description', '10.png'),
		'12' => array('Cut by Knife', 'description', '12.png'),
		'13' => array('Thrown Knife', 'description', '13.png'),
		'14' => array('Beretta 92G', 'description', '14.png'),
		'15' => array('Desert Eagle', 'description', '15.png'),
		'16' => array('Spas 12', 'description', '16.png'),
		'17' => array('UMP 45', 'description', '17.png'),
		'18' => array('MP5K', 'description', '18.png'),
		'19' => array('LR300', 'description', '19.png'),
		'20' => array('G36', 'description', '20.png'),
		'21' => array('PSG1', 'description', '21.png'),
		'22' => array('HK 69', 'description', '22.png'),
		'23' => array('Excessive Bloodloss', 'description', '23.png'),
		'24' => array('Got kicked', 'description', '24.png'),
		'25' => array('High Explosive Grenade', 'description', '25.png'),
		'28' => array('SR8', 'description', '28.png'),
		'30' => array('AK 103', 'description', '30.png'),
		'31' => array('Exploded', 'description', '31.png'),
		'32' => array('Bitchslapped', 'description', '32.png'),
		'33' => array('Smited', 'description', '33.png'),
		'34' => array('Bombed', 'description', '34.png'),
		'35' => array('Nuked', 'description', '35.png'),
		'36' => array('Negev', 'description', '36.png'),
		'37' => array('HK 69 hit', 'description', '37.png'),
		'38' => array('M4A1', 'description', '38.png'),
		'39' => array('Glock 18', 'description', '39.png'),
		'40' => array('Colt 1911', 'description', '40.png'),
		'41' => array('Mac 11', 'description', '41.png'),
		'42' => array('FR-F1', 'description', '42.png'),
		'43' => array('Benelli M4', 'description', '43.png'),
		'44' => array('P90', 'description', '44.png'),
		'45' => array('Magnum', 'description', '45.png'),
		'46' => array('TOD-50', 'description', '46.png'),
		'47' => array('Flag', 'description', '47.png'),
		'48' => array('Goomba Stomp', 'description', '48.png'),
		'Team_Switch_Penalty' => array('Unfair Teamswitch Suicide Penalty', 'description', 'Team_Switch_Penalty.png'),
		'mod_falling' => array('Doing the Lemming thing', 'description', 'mod_falling.png'),
		//No weapon?
		'' => array('Bad luck...', 'description', 'default.png'),
	),

	//*********************
	// Automatic picture extraction (bin/cake images, Dashboard > Game pictures, see WEAPON_IMAGES.md)
	// 'weapon_keywords': weapon id => words that appear in the path of that weapon's picture inside the game's
	// .pk3 files. The best match wins (paths with 'icon', 'hud', 'gfx' rank higher, 'skin', 'shader', 'flash' lower).
	// Map pictures need no list: every levelshots/<map>.jpg of a .pk3 is used.
	//*********************
	'extract' => array(
		'weapon_keywords' => array(
			12 => array('knife'), 13 => array('knife', 'throw'), 14 => array('beretta', '92'),
			15 => array('deagle', 'eagle', 'desert'), 16 => array('spas'), 17 => array('ump'), 18 => array('mp5'),
			19 => array('lr300', 'lr-300', 'lr_300'), 20 => array('g36'), 21 => array('psg'),
			22 => array('hk69', 'hk_69', 'launcher'), 25 => array('he_gren', 'hegren', 'grenade', 'he-'),
			28 => array('sr8', 'sr-8'), 30 => array('ak103', 'ak-103', 'ak_103'), 36 => array('negev'), 38 => array('m4'),
			39 => array('glock'), 40 => array('colt', '1911'), 41 => array('mac11', 'mac-11', 'mac_11'),
			42 => array('frf1', 'fr-f1', 'fr_f1'), 43 => array('benelli'), 44 => array('p90'), 45 => array('magnum'),
			46 => array('tod50', 'tod-50', 'tod_50', 'tod'),
		),
	),

	'events' => array(

		//*********************
		// Event names
		//*********************
		'bomb_plant' => array('Bomb Plant'),
		'bomb_defuse' => array('Bomb Defuse'),
		're_pickup' => array('Pickup'),
		're_capture' => array('Capture'),
		're_drop' => array('Drop'),
	),


	/**
	 * Bodypart names
	 */
	'body_parts' => array(
		/**
		 * fixed_name => array ('console_name' => 'Easy Name')
		 * DO NOT CHANGE 'fixed_name's
		 */
		'head' => array('1' => 'Head'),
		'helmet' => array('2' => 'Helmet'),
		'torso_upper' => array('3' => 'Unprotected Torso'),
		'torso_lower' => array('4' => 'Kevlar'),
		'left_arm_upper' => array('5' => 'Left Arm'),
		'right_arm_upper' => array('6' => 'Right Arm'),
		'groin' => array('7' => 'Groin'),
		'butt' => array('8' => 'Butt'),
		'left_leg_upper' => array('9' => 'Upper Left Leg'),
		'right_leg_upper' => array('10' => 'Upper Right Leg'),
		'left_leg_lower' => array('11' => 'Lower Left Leg'),
		'right_leg_lower' => array('12' => 'Lower Right Leg'),
		'left_foot' => array('13' => 'Left Foot'),
		'right_foot' => array('14' => 'Right Foot'),
		'none' => array('body' => 'Total disruption'),
	),


	/**
	 * Personal Achievements, pins, ribbons, medals
	 * Group name => weapon ids whose kills are added up for the group.
	 */
	'achievements' => array(
		'Assault' => array('19', '20', '30', '38'),
		'SMG' => array('17', '18', '41', '44'),
		'LMG' => array('36'),
		'Sniper' => array('21', '28', '46'),
		'Shotgun' => array('16', '43'),
		'Explosives' => array('22', '25', '37'),
		'Pistol' => array('14', '15', '39', '40', '42', '45'),
		'Melee' => array('12', '13', '24'),
	),
);
