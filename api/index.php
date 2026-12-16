
<?php
declare(strict_types=1);
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function respond(array $data, int $status=200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function body(): array { $raw=file_get_contents('php://input'); $v=json_decode($raw ?: '{}', true); return is_array($v)?$v:[]; }
function db(): PDO {
 static $pdo=null; if($pdo) return $pdo;
 $cfg=$GLOBALS['RAB_DB_CONFIG'] ?? [];
 $host=$cfg['host'] ?? (getenv('RAB_DB_HOST') ?: '127.0.0.1'); $name=$cfg['name'] ?? (getenv('RAB_DB_NAME') ?: 'rab_management');
 $user=$cfg['user'] ?? (getenv('RAB_DB_USER') ?: 'rab_app'); $pass=$cfg['pass'] ?? (getenv('RAB_DB_PASS') ?: '');
 $pdo=new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); return $pdo;
}
function requireUser(): array { if(empty($_SESSION['user'])) respond(['ok'=>false,'message'=>'Sesi login berakhir. Silakan login kembali.'],401); return $_SESSION['user']; }
function safeUser(array $u): array { unset($u['password_hash']); return $u; }
function getState(PDO $pdo, bool $lock=false): array {
 $revRow=$pdo->query('SELECT revision FROM app_state WHERE id=1'.($lock?' FOR UPDATE':''))->fetch();
 $revision=$revRow?(int)$revRow['revision']:0;
 $rabRows=$pdo->query('SELECT * FROM rab ORDER BY created_at DESC')->fetchAll(); $rabList=[];
 $itemQ=$pdo->prepare('SELECT detail,qty,uom,price,subtotal FROM rab_items WHERE rab_id=? ORDER BY sort_order,id');
 $approvalQ=$pdo->prepare('SELECT position_name AS position,person_name AS name,approval_type AS type FROM rab_approvals WHERE rab_id=? ORDER BY sort_order,id');
 foreach($rabRows as $r){ $itemQ->execute([$r['id']]); $approvalQ->execute([$r['id']]); $rabList[]=[
  'id'=>$r['id'],'no'=>$r['no'],'hal'=>$r['hal'],'tanggal'=>$r['tanggal'],'items'=>$itemQ->fetchAll(),
  'total'=>(float)$r['total'],'ppn'=>(float)$r['ppn'],'grandTotal'=>(float)$r['grand_total'],
  'approvals'=>$approvalQ->fetchAll(),'status'=>$r['status'],'createdBy'=>$r['created_by'],
  'createdAt'=>$r['created_at'],'updatedAt'=>$r['updated_at']
 ]; }
 $positions=$pdo->query('SELECT position_name AS position,person_name AS name FROM positions ORDER BY sort_order,id')->fetchAll();
 $loginLogs=$pdo->query('SELECT id,username,name,role,login_at AS loginAt FROM login_logs ORDER BY login_at DESC LIMIT 500')->fetchAll();
 $activityLogs=$pdo->query('SELECT id,username,name,role,action,description,entity_type AS entityType,entity_id AS entityId,ip_address AS ipAddress,created_at AS createdAt FROM audit_logs ORDER BY created_at DESC,id DESC LIMIT 1000')->fetchAll();
 return ['rabList'=>$rabList,'positions'=>$positions,'loginLogs'=>$loginLogs,'activityLogs'=>$activityLogs,'revision'=>$revision];
}
function replaceState(PDO $pdo, array $next): void {
 $pdo->exec('DELETE FROM rab_items'); $pdo->exec('DELETE FROM rab_approvals'); $pdo->exec('DELETE FROM rab');
 $rabIns=$pdo->prepare('INSERT INTO rab(id,no,hal,tanggal,total,ppn,grand_total,status,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
 $itemIns=$pdo->prepare('INSERT INTO rab_items(rab_id,detail,qty,uom,price,subtotal,sort_order) VALUES(?,?,?,?,?,?,?)');
 $appIns=$pdo->prepare('INSERT INTO rab_approvals(rab_id,position_name,person_name,approval_type,sort_order) VALUES(?,?,?,?,?)');
 foreach(($next['rabList']??[]) as $r){
  $rabIns->execute([(string)($r['id']??bin2hex(random_bytes(8))),(string)($r['no']??''),(string)($r['hal']??''),(string)($r['tanggal']??date('Y-m-d')),(float)($r['total']??0),(float)($r['ppn']??0),(float)($r['grandTotal']??0),(string)($r['status']??'done'),(string)($r['createdBy']??''),date('Y-m-d H:i:s',strtotime((string)($r['createdAt']??'now'))),date('Y-m-d H:i:s',strtotime((string)($r['updatedAt']??'now')))]);
  foreach(($r['items']??[]) as $i=>$it){ $qty=(float)($it['qty']??0); $price=(float)($it['price']??0); $itemIns->execute([$r['id'],$it['detail']??'', $qty,$it['uom']??'unit',$price,(float)($it['subtotal']??($qty*$price)),$i]); }
  foreach(($r['approvals']??[]) as $i=>$a){ $appIns->execute([$r['id'],$a['position']??'',$a['name']??'',$a['type']??'auto',$i]); }
 }
 $pdo->exec('DELETE FROM positions'); $posIns=$pdo->prepare('INSERT INTO positions(position_name,person_name,sort_order) VALUES(?,?,?)');
 foreach(($next['positions']??[]) as $i=>$p){$posIns->execute([$p['position']??'',$p['name']??'',$i]);}
}
function saveLoginLog(PDO $pdo, array $log): void { $q=$pdo->prepare('INSERT INTO login_logs(id,username,name,role,login_at) VALUES(?,?,?,?,?)'); $q->execute([$log['id'],$log['username'],$log['name'],$log['role'],date('Y-m-d H:i:s',strtotime($log['loginAt']))]); }
function audit(PDO $pdo, array $actor, string $action, string $description, string $entityType='', string $entityId=''): void {
 $q=$pdo->prepare('INSERT INTO audit_logs(id,user_id,username,name,role,action,description,entity_type,entity_id,ip_address,user_agent,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW())');
 $id='act-'.bin2hex(random_bytes(10));
 $userId=(string)($actor['id'] ?? '');
 $username=(string)($actor['username'] ?? '');
 $name=(string)($actor['name'] ?? 'Unknown');
 $role=(string)($actor['role'] ?? 'user');
 $ip=substr((string)($_SERVER['REMOTE_ADDR'] ?? ''),0,45);
 $agent=substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,500);
 $q->execute([$id,$userId,$username,$name,$role,$action,$description,$entityType,$entityId,$ip,$agent]);
}
function userList(PDO $pdo): array { return array_map('safeUser',$pdo->query('SELECT id,username,name,role,created_at AS createdAt FROM users ORDER BY created_at')->fetchAll()); }
function ensureAuditTable(PDO $pdo): void {
 // Upgrade-safe: older installations may not yet have the activity audit table.
 // CREATE TABLE IF NOT EXISTS preserves all existing RAB/user/login data.
 $pdo->exec("CREATE TABLE IF NOT EXISTS audit_logs (
  id VARCHAR(100) PRIMARY KEY,
  user_id VARCHAR(80) NOT NULL DEFAULT '',
  username VARCHAR(80) NOT NULL,
  name VARCHAR(160) NOT NULL,
  role VARCHAR(30) NOT NULL,
  action VARCHAR(80) NOT NULL,
  description TEXT NOT NULL,
  entity_type VARCHAR(60) NOT NULL DEFAULT '',
  entity_id VARCHAR(120) NOT NULL DEFAULT '',
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_created(created_at),
  INDEX idx_audit_user(user_id),
  INDEX idx_audit_action(action)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
try {
 $pdo=db(); ensureAuditTable($pdo); $action=$_GET['action'] ?? '';
 if($action==='login') {
  $b=body(); $username=trim((string)($b['username']??'')); $password=(string)($b['password']??'');
  $q=$pdo->prepare('SELECT * FROM users WHERE username=? LIMIT 1'); $q->execute([$username]); $u=$q->fetch();
  if(!$u || !password_verify($password,$u['password_hash'])) respond(['ok'=>false,'message'=>'Username atau password salah.'],401);
  session_regenerate_id(true); $_SESSION['user']=['id'=>$u['id'],'username'=>$u['username'],'name'=>$u['name'],'role'=>$u['role'],'createdAt'=>$u['created_at']];
  $log=['id'=>'log-'.bin2hex(random_bytes(6)),'username'=>$u['username'],'name'=>$u['name'],'role'=>$u['role'],'loginAt'=>date(DATE_ATOM)];
  $pdo->beginTransaction(); $state=getState($pdo,true); saveLoginLog($pdo,$log); audit($pdo,$_SESSION['user'],'Login','User berhasil login ke sistem.','session',(string)$u['id']); $rev=(int)$state['revision']+1;
  $st=$pdo->prepare('UPDATE app_state SET revision=?,updated_at=NOW() WHERE id=1'); $st->execute([$rev]); $pdo->commit(); $state=getState($pdo);
  respond(['ok'=>true,'user'=>$_SESSION['user'],'users'=>userList($pdo),'rabList'=>$state['rabList'],'positions'=>$state['positions'],'loginLogs'=>$state['loginLogs'],'activityLogs'=>$state['activityLogs'],'revision'=>$rev]);
 }
 if($action==='bootstrap') {
  $state=getState($pdo); $u=$_SESSION['user']??null;
  respond(['ok'=>true,'user'=>$u,'users'=>$u && $u['role']==='administrator'?userList($pdo):[],'rabList'=>$state['rabList']??[],'positions'=>$state['positions']??[],'loginLogs'=>$u && $u['role']==='administrator'?($state['loginLogs']??[]):[],'activityLogs'=>$u && $u['role']==='administrator'?($state['activityLogs']??[]):[],'revision'=>$state['revision']]);
 }
 if($action==='logout') { if(!empty($_SESSION['user'])) { $pdo->beginTransaction(); audit($pdo,$_SESSION['user'],'Logout','User keluar dari sistem.','session',(string)($_SESSION['user']['id']??'')); $pdo->commit(); } $_SESSION=[]; if(ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']); } session_destroy(); respond(['ok'=>true]); }
 $actor=requireUser();
 if($action==='change-password') {
  $b=body(); $old=(string)($b['oldPassword']??''); $new=(string)($b['newPassword']??''); if(strlen($new)<8) respond(['ok'=>false,'message'=>'Password baru minimal 8 karakter.'],422);
  $q=$pdo->prepare('SELECT password_hash FROM users WHERE id=?'); $q->execute([$actor['id']]); $row=$q->fetch();
  if(!$row || !password_verify($old,$row['password_hash'])) respond(['ok'=>false,'message'=>'Password lama tidak sesuai.'],403);
  $pdo->beginTransaction(); $q=$pdo->prepare('UPDATE users SET password_hash=? WHERE id=?'); $q->execute([password_hash($new,PASSWORD_DEFAULT),$actor['id']]); audit($pdo,$actor,'Ubah Password','User mengubah password akun sendiri.','user',(string)$actor['id']); $pdo->commit(); respond(['ok'=>true]);
 }
 if($action==='activity') {
  $b=body(); $event=trim((string)($b['action']??'Aktivitas')); $description=trim((string)($b['description']??''));
  if($event==='') $event='Aktivitas'; if($description==='') $description='Aktivitas pengguna di sistem RAB.';
  $event=substr($event,0,80); $description=substr($description,0,1000);
  $entityType=substr((string)($b['entityType']??''),0,60); $entityId=substr((string)($b['entityId']??''),0,120);
  $pdo->beginTransaction(); audit($pdo,$actor,$event,$description,$entityType,$entityId); $pdo->commit();
  $fresh=getState($pdo); respond(['ok'=>true,'activityLogs'=>$actor['role']==='administrator'?$fresh['activityLogs']:[],'revision'=>(int)$fresh['revision']]);
 }
 if($action==='save') {
  $b=body(); $pdo->beginTransaction(); $state=getState($pdo,true); $usersBefore=userList($pdo); $expected=(int)($b['revision']??-1); $current=(int)$state['revision'];
  if($expected!==$current) { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Versi data sudah berubah di server. Refresh data terlebih dahulu.','revision'=>$current],409); }
  $next=['rabList'=>is_array($b['rabList']??null)?$b['rabList']:($state['rabList']??[]),'positions'=>is_array($b['positions']??null)?$b['positions']:($state['positions']??[])];
  if(array_key_exists('users',$b)) {
   if($actor['role']!=='administrator') { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Hanya administrator yang dapat mengelola user.'],403); }
   if(!is_array($b['users'])) { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Format data user tidak valid.'],422); }
   $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
   $incoming=$b['users']; $seen=[];
   foreach($incoming as $u) {
    $id=(string)($u['id']??''); $username=trim((string)($u['username']??'')); $name=trim((string)($u['name']??'')); $role=(string)($u['role']??'user'); $pw=(string)($u['password']??'');
    if(!$id || !$username || !$name || !in_array($role,['administrator','user'],true) || isset($seen[$id])) { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Data user tidak valid atau duplikat.'],422); } $seen[$id]=true;
    $find=$pdo->prepare('SELECT password_hash FROM users WHERE id=?'); $find->execute([$id]); $old=$find->fetch();
    if($old) { $hash=$pw!==''?password_hash($pw,PASSWORD_DEFAULT):$old['password_hash']; $up=$pdo->prepare('UPDATE users SET username=?,name=?,role=?,password_hash=? WHERE id=?'); $up->execute([$username,$name,$role,$hash,$id]); }
    else { if(strlen($pw)<8) { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Password user baru minimal 8 karakter.'],422); } $ins=$pdo->prepare('INSERT INTO users(id,username,name,role,password_hash,created_at) VALUES(?,?,?,?,?,NOW())'); $ins->execute([$id,$username,$name,$role,password_hash($pw,PASSWORD_DEFAULT)]); }
   }
   if(count($incoming)>0) { $ids=array_keys($seen); $marks=implode(',',array_fill(0,count($ids),'?')); $del=$pdo->prepare("DELETE FROM users WHERE id NOT IN ($marks)"); $del->execute($ids); }
   $adminCount=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='administrator'")->fetchColumn();
   if($adminCount<1) { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Database harus memiliki minimal satu administrator.'],422); }
   $selfQ=$pdo->prepare('SELECT id,username,name,role,created_at AS createdAt FROM users WHERE id=?'); $selfQ->execute([$actor['id']]); $self=$selfQ->fetch();
   if(!$self) { $pdo->rollBack(); respond(['ok'=>false,'message'=>'Akun yang sedang login tidak boleh dihapus.'],422); }
   $_SESSION['user']=$self; $actor=$self;
  }
  // Catat perubahan data berdasarkan snapshot server sebelum ditimpa.
  $oldRab=[]; foreach(($state['rabList']??[]) as $r) $oldRab[(string)$r['id']]=$r;
  $newRab=[]; foreach(($next['rabList']??[]) as $r) $newRab[(string)($r['id']??'')]=$r;
  foreach($newRab as $id=>$r) {
   if($id==='') continue;
   if(!isset($oldRab[$id])) audit($pdo,$actor,'Input RAB','Membuat RAB: '.(string)($r['no']??$id).' — '.(string)($r['hal']??''),'rab',$id);
   elseif(json_encode($oldRab[$id],JSON_UNESCAPED_UNICODE)!==json_encode($r,JSON_UNESCAPED_UNICODE)) audit($pdo,$actor,'Edit RAB','Mengubah RAB: '.(string)($r['no']??$id).' — '.(string)($r['hal']??''),'rab',$id);
  }
  foreach($oldRab as $id=>$r) if(!isset($newRab[$id])) audit($pdo,$actor,'Hapus RAB','Menghapus RAB: '.(string)($r['no']??$id).' — '.(string)($r['hal']??''),'rab',$id);
  if(array_key_exists('users',$b) && $actor['role']==='administrator') {
   $oldUsers=[]; foreach($usersBefore as $u) $oldUsers[(string)$u['id']]=$u;
   $newUsers=[]; foreach(($b['users']??[]) as $u) $newUsers[(string)($u['id']??'')]=$u;
   foreach($newUsers as $id=>$u) if($id!=='' && !isset($oldUsers[$id])) audit($pdo,$actor,'Tambah User','Menambahkan user @'.(string)($u['username']??''),'user',$id);
   elseif($id!=='' && isset($oldUsers[$id]) && ((string)$oldUsers[$id]['username']!==(string)($u['username']??'') || (string)$oldUsers[$id]['name']!==(string)($u['name']??'') || (string)$oldUsers[$id]['role']!==(string)($u['role']??''))) audit($pdo,$actor,'Edit User','Mengubah data user @'.(string)($u['username']??''),'user',$id);
   foreach($oldUsers as $id=>$u) if(!isset($newUsers[$id])) audit($pdo,$actor,'Hapus User','Menghapus user @'.(string)$u['username'],'user',$id);
  }
  if(json_encode($state['positions']??[],JSON_UNESCAPED_UNICODE)!==json_encode($next['positions']??[],JSON_UNESCAPED_UNICODE)) audit($pdo,$actor,'Pengaturan','Memperbarui daftar jabatan dan pengesahan.','settings','positions');
  replaceState($pdo,$next);
  if($actor['role']==='administrator' && is_array($b['loginLogs']??null)) { $pdo->exec('DELETE FROM login_logs'); foreach($b['loginLogs'] as $log){ if(isset($log['id'],$log['username'],$log['name'],$log['role'],$log['loginAt'])) saveLoginLog($pdo,$log); } }
  $rev=$current+1; $st=$pdo->prepare('UPDATE app_state SET revision=?,updated_at=NOW() WHERE id=1'); $st->execute([$rev]); $pdo->commit(); $fresh=getState($pdo);
  respond(['ok'=>true,'rabList'=>$fresh['rabList'],'positions'=>$fresh['positions'],'loginLogs'=>$actor['role']==='administrator'?$fresh['loginLogs']:[],'activityLogs'=>$actor['role']==='administrator'?$fresh['activityLogs']:[],'users'=>$actor['role']==='administrator'?userList($pdo):[],'user'=>$actor,'revision'=>$rev]);
 }
 if($action==='clear-logs') {
  if($actor['role']!=='administrator') respond(['ok'=>false,'message'=>'Hanya administrator yang dapat menghapus log.'],403);
  $pdo->beginTransaction(); $pdo->exec('DELETE FROM login_logs'); $pdo->exec('DELETE FROM audit_logs'); audit($pdo,$actor,'Clear Log','Administrator menghapus riwayat aktivitas sebelumnya.','audit','');
  $pdo->exec('UPDATE app_state SET revision=revision+1,updated_at=NOW() WHERE id=1'); $pdo->commit(); $fresh=getState($pdo);
  respond(['ok'=>true,'loginLogs'=>$fresh['loginLogs'],'activityLogs'=>$fresh['activityLogs'],'revision'=>(int)$fresh['revision']]);
 }
 respond(['ok'=>false,'message'=>'Endpoint tidak dikenal.'],404);
} catch(Throwable $e) { if(isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack(); error_log('RAB API: '.$e->getMessage()); respond(['ok'=>false,'message'=>'Kesalahan server. Periksa log Apache/PHP.'],500); }
