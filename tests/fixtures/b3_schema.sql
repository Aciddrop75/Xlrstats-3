-- Minimal B3 + XLRstats plugin schema, used for the smoke tests (synthetic data only).
SET NAMES utf8mb4;
DROP TABLE IF EXISTS clients, penalties, aliases, ipaliases, ctime, current_svars, current_clients,
  xlr_playerstats, xlr_opponents, xlr_bodyparts, xlr_playerbody, xlr_mapstats, xlr_playermaps,
  xlr_weaponstats, xlr_weaponusage, xlr_history_monthly, xlr_history_weekly, xlr_actionstats, xlr_playeractions;

CREATE TABLE clients (
  id int unsigned NOT NULL AUTO_INCREMENT, ip varchar(16) NOT NULL DEFAULT '', connections int unsigned NOT NULL DEFAULT 0,
  guid varchar(36) NOT NULL DEFAULT '', pbid varchar(32) NOT NULL DEFAULT '', name varchar(32) NOT NULL DEFAULT '',
  auto_login tinyint NOT NULL DEFAULT 0, mask_level tinyint NOT NULL DEFAULT 0, group_bits mediumint NOT NULL DEFAULT 0,
  greeting varchar(128) NOT NULL DEFAULT '', time_add int unsigned NOT NULL DEFAULT 0, time_edit int unsigned NOT NULL DEFAULT 0,
  password varchar(32) DEFAULT NULL, login varchar(16) NOT NULL DEFAULT '', PRIMARY KEY (id), UNIQUE KEY guid (guid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE penalties (
  id int unsigned NOT NULL AUTO_INCREMENT, type enum('Ban','TempBan','Kick','Warning','Notice') NOT NULL DEFAULT 'Ban',
  client_id int unsigned NOT NULL DEFAULT 0, admin_id int unsigned NOT NULL DEFAULT 0, duration int unsigned NOT NULL DEFAULT 0,
  inactive tinyint NOT NULL DEFAULT 0, keyword varchar(16) NOT NULL DEFAULT '', reason varchar(255) NOT NULL DEFAULT '',
  data varchar(255) NOT NULL DEFAULT '', time_add int unsigned NOT NULL DEFAULT 0, time_edit int unsigned NOT NULL DEFAULT 0,
  time_expire int NOT NULL DEFAULT -1, PRIMARY KEY (id), KEY client_id (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE aliases (
  id int unsigned NOT NULL AUTO_INCREMENT, num_used int unsigned NOT NULL DEFAULT 0, alias varchar(32) NOT NULL DEFAULT '',
  client_id int unsigned NOT NULL DEFAULT 0, time_add int unsigned NOT NULL DEFAULT 0, time_edit int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE ipaliases (
  id int unsigned NOT NULL AUTO_INCREMENT, num_used int unsigned NOT NULL DEFAULT 0, ip varchar(16) NOT NULL DEFAULT '',
  client_id int unsigned NOT NULL DEFAULT 0, time_add int unsigned NOT NULL DEFAULT 0, time_edit int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE ctime (
  guid varchar(32) NOT NULL DEFAULT '', came int unsigned NOT NULL DEFAULT 0, gone int unsigned NOT NULL DEFAULT 0,
  nick varchar(32) NOT NULL DEFAULT '', KEY guid (guid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE current_svars (name varchar(32) NOT NULL, value varchar(255) NOT NULL DEFAULT '', PRIMARY KEY (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE current_clients (
  Name varchar(32) NOT NULL DEFAULT '', Level int NOT NULL DEFAULT 0, DBID int unsigned NOT NULL DEFAULT 0, CID varchar(16) NOT NULL DEFAULT '',
  Joined varchar(32) NOT NULL DEFAULT '', Connections int NOT NULL DEFAULT 0, State int NOT NULL DEFAULT 0, Score int NOT NULL DEFAULT 0,
  IP varchar(16) NOT NULL DEFAULT '', GUID varchar(36) NOT NULL DEFAULT '', PBID varchar(32) NOT NULL DEFAULT '', Team int NOT NULL DEFAULT 0,
  ColorName varchar(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_playerstats (
  id int unsigned NOT NULL AUTO_INCREMENT, client_id int unsigned NOT NULL DEFAULT 0, kills int unsigned NOT NULL DEFAULT 0,
  deaths int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0, teamdeaths int unsigned NOT NULL DEFAULT 0,
  suicides int unsigned NOT NULL DEFAULT 0, ratio float NOT NULL DEFAULT 0, skill float NOT NULL DEFAULT 0,
  curstreak int NOT NULL DEFAULT 0, winstreak int unsigned NOT NULL DEFAULT 0, losestreak int unsigned NOT NULL DEFAULT 0,
  rounds int unsigned NOT NULL DEFAULT 0, hide tinyint NOT NULL DEFAULT 0, fixed_name varchar(32) NOT NULL DEFAULT '',
  PRIMARY KEY (id), UNIQUE KEY client_id (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_opponents (
  id int unsigned NOT NULL AUTO_INCREMENT, killer_id int unsigned NOT NULL DEFAULT 0, target_id int unsigned NOT NULL DEFAULT 0,
  kills int unsigned NOT NULL DEFAULT 0, retals int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY killer_id (killer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_bodyparts (
  id tinyint unsigned NOT NULL AUTO_INCREMENT, name varchar(25) NOT NULL DEFAULT '', kills int unsigned NOT NULL DEFAULT 0,
  teamkills int unsigned NOT NULL DEFAULT 0, deaths int unsigned NOT NULL DEFAULT 0, teamdeaths int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_playerbody (
  id int unsigned NOT NULL AUTO_INCREMENT, player_id int unsigned NOT NULL DEFAULT 0, bodypart_id tinyint unsigned NOT NULL DEFAULT 0,
  kills int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0, deaths int unsigned NOT NULL DEFAULT 0,
  teamdeaths int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY player_id (player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_mapstats (
  id int unsigned NOT NULL AUTO_INCREMENT, name varchar(32) NOT NULL DEFAULT '', kills int unsigned NOT NULL DEFAULT 0,
  suicides int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0, rounds int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_playermaps (
  id int unsigned NOT NULL AUTO_INCREMENT, player_id int unsigned NOT NULL DEFAULT 0, map_id int unsigned NOT NULL DEFAULT 0,
  kills int unsigned NOT NULL DEFAULT 0, deaths int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0,
  teamdeaths int unsigned NOT NULL DEFAULT 0, suicides int unsigned NOT NULL DEFAULT 0, rounds int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id), KEY player_id (player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_weaponstats (
  id int unsigned NOT NULL AUTO_INCREMENT, name varchar(64) NOT NULL DEFAULT '', kills int unsigned NOT NULL DEFAULT 0,
  suicides int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_weaponusage (
  id int unsigned NOT NULL AUTO_INCREMENT, player_id int unsigned NOT NULL DEFAULT 0, weapon_id int unsigned NOT NULL DEFAULT 0,
  kills int unsigned NOT NULL DEFAULT 0, deaths int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0,
  teamdeaths int unsigned NOT NULL DEFAULT 0, suicides int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY player_id (player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_history_monthly (
  id int unsigned NOT NULL AUTO_INCREMENT, client_id int unsigned NOT NULL DEFAULT 0, kills int unsigned NOT NULL DEFAULT 0,
  deaths int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0, teamdeaths int unsigned NOT NULL DEFAULT 0,
  suicides int unsigned NOT NULL DEFAULT 0, ratio float NOT NULL DEFAULT 0, skill float NOT NULL DEFAULT 0, winstreak int unsigned NOT NULL DEFAULT 0,
  losestreak int unsigned NOT NULL DEFAULT 0, rounds int unsigned NOT NULL DEFAULT 0, month date NOT NULL, PRIMARY KEY (id), KEY client_id (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE xlr_history_weekly (
  id int unsigned NOT NULL AUTO_INCREMENT, client_id int unsigned NOT NULL DEFAULT 0, kills int unsigned NOT NULL DEFAULT 0,
  deaths int unsigned NOT NULL DEFAULT 0, teamkills int unsigned NOT NULL DEFAULT 0, teamdeaths int unsigned NOT NULL DEFAULT 0,
  suicides int unsigned NOT NULL DEFAULT 0, ratio float NOT NULL DEFAULT 0, skill float NOT NULL DEFAULT 0, winstreak int unsigned NOT NULL DEFAULT 0,
  losestreak int unsigned NOT NULL DEFAULT 0, rounds int unsigned NOT NULL DEFAULT 0, week date NOT NULL, PRIMARY KEY (id), KEY client_id (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
