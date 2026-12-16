<?php
// Run: sudo -u www-data php create-admin.php admin "Nama Administrator"
if ($argc < 3) { fwrite(STDERR,"Usage: php create-admin.php USERNAME 'FULL NAME'\n"); exit(1); }
$user=$argv[1]; $name=$argv[2]; fwrite(STDOUT,"Password administrator baru: "); system('stty -echo'); $pw=trim(fgets(STDIN)); system('stty echo'); echo "\n";
if(strlen($pw)<12) { fwrite(STDERR,"Password minimal 12 karakter.\n"); exit(1); }
require __DIR__ . '/../api/config.local.php'; $cfg=$GLOBALS['RAB_DB_CONFIG'];
$pdo=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['name'].';charset=utf8mb4',$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$id='user-admin-'.bin2hex(random_bytes(4)); $q=$pdo->prepare("INSERT INTO users(id,username,name,role,password_hash) VALUES(?,?,?,'administrator',?) ON DUPLICATE KEY UPDATE
name=VALUES(name),role='administrator',password_hash=VALUES(password_hash)"); $q->execute([$id,$user,$name,password_hash($pw,PASSWORD_DEFAULT)]); echo "Administrator tersimpan.\n";
