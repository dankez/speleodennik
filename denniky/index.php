<?php
declare(strict_types=1);
require __DIR__.'/common.php';
function page(string $title,string $intro,string $form='',string $error='',int $status=200): never {
    http_response_code($status);
    echo '<!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="description" content="Elektronický technický denník Speleoklubu Trnava."><meta name="theme-color" content="#163b38"><meta name="robots" content="noindex,nofollow"><title>'.esc($title).' | Speleoklub Trnava</title><link rel="icon" href="'.esc(asset_url('assets/favicon.svg')).'"><link rel="stylesheet" href="'.esc(asset_url('assets/login.css')).'"></head><body><main class="card"><div class="logo" aria-hidden="true"><img src="'.esc(asset_url('assets/favicon.svg')).'" alt=""></div><div class="club">SPELEOKLUB TRNAVA</div><h1>'.esc($title).'</h1><p>'.esc($intro).'</p>'.($error!==''?'<div role="alert" class="error">'.esc($error).'</div>':'').$form.'<p class="footer">Speleoklub Trnava · Slovenská speleologická spoločnosť</p></main></body></html>';exit;
}
function token_input(): string {return '<input type="hidden" name="csrf" value="'.esc($_SESSION['csrf']).'">';}
function login_form(): string {return '<form method="post" action="index.php?login=1">'.token_input().'<label for="password">Klubové heslo</label><input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" placeholder="Zadajte heslo" required autofocus><button type="submit">Prihlásiť sa</button><p class="info">Prístup je určený pre členov klubu.</p></form>';}
function setup_form(): string {return '<form method="post" action="index.php?setup=1">'.token_input().'<label for="key">Inštalačný kľúč z config.php</label><input id="key" name="key" type="password" required autocomplete="off"><label for="password">Nové spoločné klubové heslo</label><input id="password" name="password" type="password" required minlength="12" maxlength="64" autocomplete="new-password"><label for="repeat">Zopakujte nové heslo</label><input id="repeat" name="repeat" type="password" required minlength="12" maxlength="64" autocomplete="new-password"><button type="submit">Dokončiť inštaláciu</button></form>';}
if(!is_https())page('Vyžaduje sa HTTPS','Otvorte aplikáciu cez zabezpečenú adresu HTTPS.','', '',403);
if(!config_ready())page('Aplikácia ešte nie je nastavená','Správca musí doplniť údaje databázy a inštalačný kľúč podľa návodu.','','',503);
start_session();
try{
    $hash=setting('password_hash');
    if($hash===null){
        if(strlen((string)$config['setup_key'])<24)page('Aplikácia ešte nie je nastavená','Správca musí v config.php nastaviť náhodný inštalačný kľúč s aspoň 24 znakmi.','','',503);
        if($_SERVER['REQUEST_METHOD']==='POST'){
            $valid=isset($_GET['setup'])&&csrf_ok($_POST['csrf']??null)&&is_string($_POST['key']??null)&&hash_equals($config['setup_key'],$_POST['key']);
            if(!$valid){usleep(300000);page('Prvotná inštalácia','Zadajte inštalačný kľúč a zvoľte nové klubové heslo.',setup_form(),'Neplatný inštalačný kľúč alebo požiadavka.',403);}
            $pw=$_POST['password']??null; $repeat=$_POST['repeat']??null;
            if(!is_string($pw)||strlen($pw)<12||strlen($pw)>72||$pw!==$repeat)page('Prvotná inštalácia','Zadajte inštalačný kľúč a zvoľte nové klubové heslo.',setup_form(),'Heslá sa musia zhodovať a obsahovať 12 až 72 bajtov.',400);
            lock_db();
            try{
                init_tables();
                if(setting('password_hash')!==null)redirect('index.php?login=1');
                $seed=require __DIR__.'/seed.php';
                db()->beginTransaction();
                q('INSERT INTO st_registry(id,data) VALUES (?,?)',['main',jenc($seed['registry'])]);
                foreach($seed['diaries'] as $r)q('INSERT INTO st_diaries(id,year,number,data,updated) VALUES (?,?,?,?,?)',[$r['id'],$r['year'],$r['number'],$r['data'],$r['updated']]);
                q('INSERT INTO st_settings(name,value) VALUES (?,?),(?,?)',['password_hash',password_hash($pw,PASSWORD_DEFAULT),'rate_secret',bin2hex(random_bytes(32))]);
                db()->commit();
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{unlock_db();}
            session_regenerate_id(true);$_SESSION['auth_until']=time()+43200;$_SESSION['csrf']=bin2hex(random_bytes(32));redirect('index.php');
        }
        page('Prvotná inštalácia','Zadajte inštalačný kľúč a zvoľte nové klubové heslo.',setup_form());
    }
    if(isset($_GET['logout'])){
        if($_SERVER['REQUEST_METHOD']!=='POST'||!csrf_ok($_POST['csrf']??null))page('Nepovolená požiadavka','Vráťte sa do aplikácie.','','',403);
        $_SESSION=[];$c=session_get_cookie_params();setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$c['path'],'secure'=>true,'httponly'=>true,'samesite'=>'Strict']);session_destroy();redirect('index.php?login=1');
    }
    if(!authenticated()){
        if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_GET['login'])){
            if(!csrf_ok($_POST['csrf']??null))page('Technický denník','Zadajte spoločné klubové heslo.',login_form(),'Platnosť formulára skončila.',403);
            $pw=$_POST['password']??'';
            if(!login_rate())page('Technický denník','Zadajte spoločné klubové heslo.',login_form(),'Príliš veľa pokusov. Skúste opäť o 15 minút.',429);
            if(!is_string($pw)||strlen($pw)>72||!password_verify($pw,$hash))page('Technický denník','Zadajte spoločné klubové heslo.',login_form(),'Nesprávne heslo. Skúste znova.',401);
            login_success();session_regenerate_id(true);$_SESSION['auth_until']=time()+43200;$_SESSION['csrf']=bin2hex(random_bytes(32));redirect('index.php');
        }
        page('Technický denník','Zadajte spoločné klubové heslo.',login_form());
    }
    if(isset($_GET['login'])||isset($_GET['setup']))redirect('index.php');
    $csrf=esc($_SESSION['csrf']);session_write_close();
    echo '<!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="description" content="Elektronický technický denník Speleoklubu Trnava."><meta name="theme-color" content="#163b38"><meta name="robots" content="noindex,nofollow"><meta name="csrf-token" content="'.$csrf.'"><title>Elektronický technický denník · Speleoklub Trnava</title><link rel="icon" href="'.esc(asset_url('assets/favicon.svg')).'"><link rel="stylesheet" href="'.esc(asset_url('assets/style.css')).'"><script defer src="'.esc(asset_url('assets/app.js')).'"></script></head><body><div id="root"></div><noscript>Na používanie technického denníka povoľte JavaScript.</noscript></body></html>';
}catch(Throwable $e){error_log('Speleo dennik: '.$e->getMessage());page('Databáza nie je dostupná','Skontrolujte nastavenia MySQL, PHP a databázové oprávnenia.','','',503);}
