-- XLRstats web front v3 - database schema (CakePHP 5 edition)
-- Creates the tables of the web front database. This is NOT a B3 database: B3 / XLRstats plugin tables
-- are only read, they live in the databases of your game servers (see Dashboard > Servers).
--
-- The installer runs this file; you can also import it manually into an empty database.

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `groups`;
CREATE TABLE `groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `level` tinyint(3) NOT NULL,
  `created` datetime DEFAULT NULL,
  `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `groups` (`id`, `name`, `level`, `created`, `modified`) VALUES
(1, 'Super Admin', 100, NOW(), NOW()),
(2, 'Admin', 40, NOW(), NOW()),
(3, 'User', 1, NOW(), NOW());

DROP TABLE IF EXISTS `options`;
CREATE TABLE `options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group` varchar(10) NOT NULL,
  `name` varchar(50) NOT NULL,
  `value` text NOT NULL,
  `locked` tinyint(1) DEFAULT NULL,
  `description` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `options` (`id`, `group`, `name`, `value`, `locked`, `description`) VALUES
(2, 'server', 'disqus_shortname', '', 0, '<b>[Empty]</b> Your <b>www.disqus.com shortname</b> to allow comments on several places'),
(3, 'server', 'theme', 'default', 0, '<b>[default]</b> Theme'),
(4, 'server', 'min_connections', '10', 0, '<b>[10]</b> Minimum number of connections before showing up in a league'),
(5, 'server', 'min_kills', '100', 0, '<b>[100]</b> Minimum number of kills before showing up in a league'),
(6, 'server', 'max_days', '60', 0, '<b>[60]</b> Maximum number of days before a player is considered M.I.A.'),
(7, 'server', 'hide_banned', '1', 0, '<b>[Yes]</b> Hide banned players from the leagues?'),
(8, 'website', 'show_banlist', '1', 0, '<b>[Yes]</b> Show Bans or Penalties '),
(9, 'website', 'show_bans_only', '0', 0, '<b>[No]</b> Show bans only (or also penalties and kicks)'),
(10, 'server', 'ban_dispute_link', '', 0, '<b>[Empty]</b> Link to your ban-appeal forum - leave empty to use disqus comments'),
(11, 'server', 'ban_disputable', '1', 0, '<b>[Yes]</b> Allow banned players to dispute a ban'),
(12, 'server', 'showMIA', '1', 0, '<b>[Yes]</b> Show M.I.A. playerblock'),
(13, 'server', 'opponents_count', '15', 0, '<b>[15]</b> How many opponents to show in the opponents tab on the playerstats pages'),
(14, 'website', 'homelink', '/', 0, '<b>[/]</b> Address of the HOME link in the menu, e.g. your community site (https://example.com); / is the home page of these statistics'),
(15, 'website', 'tos_organisation', 'xlrstats.com', 0, '<b>[xlrstats.com]</b> Terms Of Service: your clan-, community- or organisation name'),
(16, 'website', 'tos_country', 'The Netherlands', 0, '<b>[The Netherlands]</b> Terms Of Service: your country'),
(17, 'website', 'must_accept_cookies', '1', 0, '<b>[Yes]</b> To satisfy the European Cookie Law'),
(18, 'website', 'google_analytics_account', '', 1, '<b>[Empty]</b> Your Google Ananlytics account'),
(19, 'website', 'show_donate_button', '1', 1, '<b>[No]</b> Show XLRstats donation button'),
(20, 'tables', 'table_playerstats', 'xlr_playerstats', 0, '<b>[xlr_playerstats]</b> Table name for playerstats'),
(21, 'tables', 'table_opponents', 'xlr_opponents', 0, '<b>[xlr_opponents]</b> Table name for opponents'),
(22, 'tables', 'table_bodyparts', 'xlr_bodyparts', 0, '<b>[xlr_bodyparts]</b> Table name for bodyparts'),
(23, 'tables', 'table_playerbody', 'xlr_playerbody', 0, '<b>[xlr_playerbody]</b> Table name for playerbody'),
(24, 'tables', 'table_mapstats', 'xlr_mapstats', 0, '<b>[xlr_mapstats]</b> Table name for mapstats'),
(25, 'tables', 'table_playermaps', 'xlr_playermaps', 0, '<b>[xlr_playermaps]</b> Table name for playermaps'),
(26, 'tables', 'table_weaponstats', 'xlr_weaponstats', 0, '<b>[xlr_weaponstats]</b> Table name for weaponstats'),
(27, 'tables', 'table_weaponusage', 'xlr_weaponusage', 0, '<b>[xlr_weaponusage]</b> Table name for weaponusage'),
(28, 'tables', 'table_actionstats', 'xlr_actionstats', 0, '<b>[xlr_actionstats]</b> Table name for actionstats'),
(29, 'tables', 'table_playeractions', 'xlr_playeractions', 0, '<b>[xlr_playeractions]</b> Table name for playeractions'),
(30, 'tables', 'table_history_monthly', 'xlr_history_monthly', 0, '<b>[xlr_history_monthly]</b> Table name for history_monthly'),
(31, 'tables', 'table_history_weekly', 'xlr_history_weekly', 0, '<b>[xlr_history_weekly]</b> Table name for history_weekly'),
(32, 'tables', 'table_ctime', 'ctime', 0, '<b>[ctime]</b> Table name for ctime'),
(33, 'tables', 'table_current_svars', 'current_svars', 0, '<b>[current_svars]</b> Table name for status plugin: server variables'),
(34, 'tables', 'table_current_clients', 'current_clients', 0, '<b>[current_clients]</b> Table name for status plugin: current clients'),
(35, 'website', 'show_map', '1', 0, '<b>[Yes]</b> Show the map on the Online Players page'),
(36, 'website', 'show_players_on_map', '1', 0, '<b>[Yes]</b> Show a pin on the map for every player that is online (place found from the IP address, approximate)'),
(37, 'website', 'show_recent_on_map', '1', 0, '<b>[Yes]</b> Also show where the players of the last days came from on the map (places and numbers only, no names), so the map is not empty when nobody is online'),
(38, 'website', 'allow_registration', '1', 0, '<b>[Yes]</b> Allow visitors to register an account themselves. Set to No to close the Register page (you can still add users in the Dashboard)'),
(39, 'website', 'community_name', '', 0, '<b>[Empty]</b> Footer: name of your community, used as the text of the community site link (empty: "Our community site")'),
(40, 'website', 'community_url', '', 0, '<b>[Empty]</b> Footer: address of your community web site, e.g. https://example.com (empty: not shown)'),
(41, 'website', 'forum_url', '', 0, '<b>[Empty]</b> Footer: address of your forums (empty: not shown)'),
(42, 'website', 'discord_url', '', 0, '<b>[Empty]</b> Footer: invite link of your Discord server, e.g. https://discord.gg/abc123 (empty: not shown)'),
(43, 'website', 'custom_link_name', '', 0, '<b>[Empty]</b> Footer: text of one extra link of your own, e.g. "TeamSpeak" or "Server rules"'),
(44, 'website', 'custom_link_url', '', 0, '<b>[Empty]</b> Footer: address of that extra link (empty: not shown)'),
(45, 'website', 'update_check', '1', 0, '<b>[Yes]</b> Look for new XLRstats releases on GitHub and show a notice in the Dashboard when one is available (Dashboard > Updates)'),
(46, 'website', 'auto_update', '0', 0, '<b>[No]</b> Install new releases automatically with the scheduled job (bin/cake cron). A backup is made first; see Dashboard > Updates');

DROP TABLE IF EXISTS `server_groups`;
CREATE TABLE `server_groups` (
  `id` int(6) NOT NULL AUTO_INCREMENT,
  `name` varchar(16) NOT NULL,
  `description` varchar(255) NOT NULL,
  `active_group` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `server_groups` (`id`, `name`, `description`, `active_group`) VALUES
(1, 'default', 'This is the default server group', 0);

DROP TABLE IF EXISTS `servers`;
CREATE TABLE `servers` (
  `id` smallint(6) NOT NULL AUTO_INCREMENT,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `gamename` varchar(15) NOT NULL,
  `servername` varchar(100) NOT NULL,
  `servername_a` varchar(255) NOT NULL DEFAULT '',
  `dbhost` varchar(255) NOT NULL,
  `dbuser` varchar(50) NOT NULL,
  `dbpass` varchar(50) NOT NULL DEFAULT '',
  `dbname` varchar(50) NOT NULL,
  `server_group_id` smallint(6) DEFAULT NULL,
  `statusurl` varchar(255) NOT NULL DEFAULT 'none',
  `slogan` varchar(255) NOT NULL DEFAULT 'www.xlrstats.com',
  `time_add` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `server_groups_users`;
CREATE TABLE `server_groups_users` (
  `id` int(6) NOT NULL AUTO_INCREMENT,
  `server_group_id` int(10) NOT NULL,
  `user_id` int(10) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `server_options`;
CREATE TABLE `server_options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `server_id` int(10) NOT NULL,
  `name` varchar(50) NOT NULL,
  `value` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `name` (`name`),
  KEY `server_id` (`server_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `password` varchar(128) DEFAULT NULL,
  `password_token` varchar(128) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `email_verified` tinyint(1) DEFAULT '0',
  `email_token` varchar(255) DEFAULT NULL,
  `email_token_expires` datetime DEFAULT NULL,
  `tos` tinyint(1) DEFAULT '0',
  `active` tinyint(1) DEFAULT '0',
  `last_login` datetime DEFAULT NULL,
  `last_action` datetime DEFAULT NULL,
  `is_admin` tinyint(1) DEFAULT '0',
  `group_id` int(11) NOT NULL DEFAULT '3',
  `role` varchar(255) DEFAULT NULL,
  `created` datetime DEFAULT NULL,
  `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `BY_USERNAME` (`username`),
  KEY `BY_EMAIL` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `user_details`;
CREATE TABLE `user_details` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` varchar(36) NOT NULL,
  `position` float NOT NULL DEFAULT '1',
  `field` varchar(255) NOT NULL,
  `value` text,
  `input` varchar(16) NOT NULL,
  `data_type` varchar(16) NOT NULL,
  `label` varchar(128) NOT NULL,
  `created` datetime DEFAULT NULL,
  `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQUE_PROFILE_PROPERTY` (`field`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `user_soldiers`;
CREATE TABLE `user_soldiers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` varchar(36) NOT NULL,
  `server_id` int(5) NOT NULL,
  `playerstats_id` int(5) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
