<?php
/**
 * Seeds synthetic B3 data (no real player data): php seed_b3.php <dbname> [players]
 */
declare(strict_types=1);

[$script, $db] = $argv + [null, 'b3_test'];
$players = (int)($argv[2] ?? 80);
mt_srand(42);
$pdo = new PDO("mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=$db;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(file_get_contents(__DIR__ . '/b3_schema.sql'));

$now = time();
$names = ['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot', 'Golf', 'Hotel', 'India', 'Juliet', 'Kilo', 'Lima', 'Mike', 'November', 'Oscar', 'Papa', 'Quebec', 'Romeo', 'Sierra', 'Tango', 'Uniform', 'Victor', 'Whiskey', 'Xray', 'Yankee', 'Zulu'];
$ips = ['8.8.8.8', '81.2.69.142', '1.1.1.1', '24.24.24.24', '62.4.4.4', '200.1.1.1', '133.1.1.1', '41.1.1.1'];
$insClient = $pdo->prepare('INSERT INTO clients (ip,connections,guid,name,group_bits,time_add,time_edit) VALUES (?,?,?,?,?,?,?)');
$insStat = $pdo->prepare('INSERT INTO xlr_playerstats (client_id,kills,deaths,teamkills,teamdeaths,suicides,ratio,skill,curstreak,winstreak,losestreak,rounds,hide) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
for ($i = 1; $i <= $players; $i++) {
    $kills = mt_rand(0, 6000);
    $deaths = mt_rand(1, 6000);
    $name = $names[$i % count($names)] . ($i > count($names) ? $i : '');
    if ($i === 5) {
        $name = "O'Brien <b>&\"quoted\"";
    }
    $age = $i % 7 === 0 ? 86400 * 200 : mt_rand(60, 86400 * 10);
    $insClient->execute([$ips[$i % count($ips)], mt_rand(1, 200), sprintf('GUID%05d', $i), $name, [0, 1, 2, 8, 16, 32, 64, 128][$i % 8], $now - 86400 * 300, $now - $age]);
    $insStat->execute([$i, $kills, $deaths, mt_rand(0, 30), mt_rand(0, 30), mt_rand(0, 40), round($kills / $deaths, 2), 1000 + mt_rand(-400, 900) + $kills / 100, mt_rand(-5, 15), mt_rand(0, 25), mt_rand(0, 25), mt_rand(5, 600), $i % 23 === 0 ? 1 : 0]);
}
foreach (['Head', 'Neck', 'Torso_Upper', 'Torso_Lower', 'Arm_Upper_L', 'Arm_Upper_R', 'Leg_Upper_L', 'Leg_Upper_R'] as $k => $bp) {
    $pdo->prepare('INSERT INTO xlr_bodyparts (name,kills,deaths) VALUES (?,?,?)')->execute([$bp, mt_rand(100, 900), mt_rand(100, 900)]);
}
foreach (['ak47', 'm4a1', 'awp', 'deagle', 'knife', 'grenade', 'mp5', 'usp'] as $w) {
    $pdo->prepare('INSERT INTO xlr_weaponstats (name,kills,suicides,teamkills) VALUES (?,?,?,?)')->execute([$w, mt_rand(500, 5000), mt_rand(0, 20), mt_rand(0, 30)]);
}
foreach (['de_dust2', 'de_nuke', 'cs_office', 'de_inferno', 'de_train'] as $m) {
    $pdo->prepare('INSERT INTO xlr_mapstats (name,kills,suicides,teamkills,rounds) VALUES (?,?,?,?,?)')->execute([$m, mt_rand(500, 9000), mt_rand(0, 90), mt_rand(0, 90), mt_rand(100, 900)]);
}
for ($p = 1; $p <= $players; $p++) {
    foreach (range(1, 8) as $b) {
        $pdo->prepare('INSERT INTO xlr_playerbody (player_id,bodypart_id,kills,deaths) VALUES (?,?,?,?)')->execute([$p, $b, mt_rand(0, 90), mt_rand(0, 90)]);
        $pdo->prepare('INSERT INTO xlr_weaponusage (player_id,weapon_id,kills,deaths,teamkills,teamdeaths,suicides) VALUES (?,?,?,?,?,?,?)')->execute([$p, $b, mt_rand(0, 300), mt_rand(0, 300), mt_rand(0, 5), mt_rand(0, 5), mt_rand(0, 3)]);
    }
    foreach (range(1, 5) as $m) {
        $pdo->prepare('INSERT INTO xlr_playermaps (player_id,map_id,kills,deaths,teamkills,teamdeaths,suicides,rounds) VALUES (?,?,?,?,?,?,?,?)')->execute([$p, $m, mt_rand(0, 400), mt_rand(0, 400), mt_rand(0, 5), mt_rand(0, 5), mt_rand(0, 3), mt_rand(1, 50)]);
    }
    foreach (range(1, 6) as $mth) {
        $d = date('Y-m-01', strtotime("-$mth months"));
        $pdo->prepare('INSERT INTO xlr_history_monthly (client_id,kills,deaths,teamkills,teamdeaths,suicides,ratio,skill,winstreak,losestreak,rounds,month) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$p, mt_rand(0, 900), mt_rand(1, 900), 1, 1, 1, 1.1, 1000 + mt_rand(-100, 100), 3, 2, 30, $d]);
        $d = date('Y-m-d', strtotime("-$mth weeks"));
        $pdo->prepare('INSERT INTO xlr_history_weekly (client_id,kills,deaths,teamkills,teamdeaths,suicides,ratio,skill,winstreak,losestreak,rounds,week) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$p, mt_rand(0, 300), mt_rand(1, 300), 1, 1, 1, 1.1, 1000 + mt_rand(-100, 100), 3, 2, 30, $d]);
    }
    foreach (range(1, 3) as $a) {
        $pdo->prepare('INSERT INTO aliases (num_used,alias,client_id,time_add,time_edit) VALUES (?,?,?,?,?)')->execute([mt_rand(1, 50), "alias$p-$a", $p, $now - 86400 * 20, $now - 86400 * $a]);
        $pdo->prepare('INSERT INTO ipaliases (num_used,ip,client_id,time_add,time_edit) VALUES (?,?,?,?,?)')->execute([mt_rand(1, 50), $ips[($p + $a) % count($ips)], $p, $now - 86400 * 20, $now - 86400 * $a]);
    }
    $pdo->prepare('INSERT INTO ctime (guid,came,gone,nick) VALUES (?,?,?,?)')->execute([sprintf('GUID%05d', $p), $now - 7200, $now - 3600, "nick$p"]);
    for ($o = 1; $o <= 6; $o++) {
        $t = (($p + $o * 3) % $players) + 1;
        if ($t !== $p) {
            $pdo->prepare('INSERT INTO xlr_opponents (killer_id,target_id,kills,retals) VALUES (?,?,?,?)')->execute([$p, $t, mt_rand(1, 60), mt_rand(0, 60)]);
        }
    }
}
$types = ['Ban', 'TempBan', 'Kick', 'Warning', 'Notice'];
for ($i = 1; $i <= 60; $i++) {
    $type = $types[$i % 5];
    $expire = $type === 'Ban' ? -1 : ($i % 2 ? $now + 86400 : $now - 86400);
    $pdo->prepare('INSERT INTO penalties (type,client_id,admin_id,duration,inactive,keyword,reason,data,time_add,time_edit,time_expire) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$type, ($i % $players) + 1, 1, 60, $i % 9 === 0 ? 1 : 0, ['cuss', 'spam', '', 'camp'][$i % 4], "reason $i", '', $now - 86400 * 3, $now - 86400, $expire]);
}
foreach (['game' => 'cod4', 'hostname' => '^1[XLR] ^7Test Server', 'mapname' => 'mp_crash', 'maxclients' => '24', 'gametype' => 'sd', 'ip' => '81.2.69.142', 'port' => '28960'] as $k => $v) {
    $pdo->prepare('INSERT INTO current_svars (name,value) VALUES (?,?)')->execute([$k, $v]);
}
for ($i = 1; $i <= 6; $i++) {
    $pdo->prepare('INSERT INTO current_clients (Name,Level,DBID,CID,Joined,Connections,State,Score,IP,GUID,Team,ColorName) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute(["Player$i", 1, $i, (string)$i, date('Y-m-d H:i:s'), 3, 1, mt_rand(0, 40), $ips[$i % count($ips)], sprintf('GUID%05d', $i), 1 + $i % 2, "^$i" . "Player$i"]);
}
echo "seeded $db with $players players\n";
