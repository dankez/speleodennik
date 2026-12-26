<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Bratislava');
ini_set('display_errors', '0');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data:; connect-src 'self' https://api.open-meteo.com https://archive-api.open-meteo.com; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
$config = require __DIR__.'/config.php';
function esc(string $s): string {return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');}
function is_https(): bool {return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off') || (string)($_SERVER['SERVER_PORT']??'')==='443';}
if(is_https())header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
function asset_url(string $rel): string {$v=@filemtime(__DIR__.'/'.$rel);return $rel.($v!==false?'?v='.$v:'');}
function config_ready(): bool {global $config; return $config['db_name']!=='' && $config['db_user']!=='';}
function db(): PDO {
    global $config;
    static $db;
    if(!$db) {
        $dsn='mysql:host='.$config['db_host'].';port='.(int)$config['db_port'].';dbname='.$config['db_name'].';charset=utf8mb4';
        $db=new PDO($dsn,$config['db_user'],$config['db_password'],[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
        ]);
    }
    return $db;
}
function q(string $sql,array $args=[]): PDOStatement { $s=db()->prepare($sql);$s->execute($args);return $s; }
function json_out(array $data,int $status=200): never { http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);exit; }
function err(string $msg,int $status=400): never {json_out(['error'=>$msg],$status);}
function jenc(mixed $value): string {return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);}
function jdec(string $value): mixed {return json_decode($value,true,512,JSON_THROW_ON_ERROR);}
function setting(string $key): ?string {try {$v=q('SELECT value FROM st_settings WHERE name=?',[$key])->fetchColumn();return $v===false?null:(string)$v;}catch(PDOException $e){if($e->getCode()==='42S02')return null;throw $e;}}
function uuid(): string {$b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);$h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
function id_ok(string $id): bool {return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id)===1;}
function start_session(): void {
    if(session_status()===PHP_SESSION_ACTIVE)return;
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    $path=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php')),'/').'/';
    session_name('speleo_'.substr(hash('sha256',$path),0,12));
    session_set_cookie_params(['lifetime'=>0,'path'=>$path,'secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
    if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
}
function authenticated(): bool {return isset($_SESSION['auth_until']) && $_SESSION['auth_until']>=time();}
function csrf_ok(?string $token): bool {return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'],$token);}
function redirect(string $path): never {header('Location: '.$path,true,303);exit;}
function rate_key(): string {return hash_hmac('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'),setting('rate_secret')??'');}
function login_rate(): bool {
    $window=intdiv(time(),900);$keys=[rate_key(),'global'];
    $d=db();$d->beginTransaction();
    try {
        $ok=true;
        foreach($keys as $i=>$key){
            q('INSERT INTO st_login_limits (rate_key,period,attempts) VALUES (?,?,1) ON DUPLICATE KEY UPDATE attempts=IF(period=VALUES(period),attempts+1,1),period=VALUES(period)',[$key,$window]);
            $n=(int)q('SELECT attempts FROM st_login_limits WHERE rate_key=?',[$key])->fetchColumn();
            if($n>($i===0?10:120))$ok=false;
        }
        q('DELETE FROM st_login_limits WHERE period<?',[$window-1]);
        $d->commit();return $ok;
    } catch(Throwable $e){$d->rollBack();throw $e;}
}
function login_success(): void { $w=intdiv(time(),900);q('UPDATE st_login_limits SET attempts=GREATEST(attempts-1,0) WHERE rate_key IN (?,?) AND period=?',[rate_key(),'global',$w]);}
function init_tables(): void {
    $sql=[
      "CREATE TABLE IF NOT EXISTS st_settings (name VARCHAR(64) CHARACTER SET ascii PRIMARY KEY, value LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS st_diaries (id CHAR(36) CHARACTER SET ascii PRIMARY KEY, year SMALLINT UNSIGNED NOT NULL, number INT UNSIGNED NOT NULL, data LONGTEXT NOT NULL, updated VARCHAR(32) NOT NULL, UNIQUE KEY st_year_no(year,number)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS st_registry (id VARCHAR(16) CHARACTER SET ascii PRIMARY KEY, data LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS st_attachments (attachment_key VARCHAR(120) CHARACTER SET ascii PRIMARY KEY, diary_id CHAR(36) CHARACTER SET ascii NOT NULL, mime VARCHAR(32) CHARACTER SET ascii NOT NULL, contents LONGBLOB NOT NULL, KEY st_attachment_diary(diary_id), CONSTRAINT st_attachment_parent FOREIGN KEY(diary_id) REFERENCES st_diaries(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS st_login_limits (rate_key VARCHAR(64) CHARACTER SET ascii PRIMARY KEY, period INT NOT NULL, attempts INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];foreach($sql as $s)db()->exec($s);
}
function lock_db(): void {global $config; $key='speleo_'.substr(hash('sha256',$config['db_name']),0,40);if((int)q('SELECT GET_LOCK(?,10)',[$key])->fetchColumn()!==1)throw new RuntimeException('lock');}
function unlock_db(): void {global $config; $key='speleo_'.substr(hash('sha256',$config['db_name']),0,40);q('SELECT RELEASE_LOCK(?)',[$key]);}
