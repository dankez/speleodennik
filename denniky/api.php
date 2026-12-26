<?php
declare(strict_types=1);
require __DIR__.'/common.php';
require __DIR__.'/validation.php';
if(!is_https())err('Vyžaduje sa HTTPS.',403);
start_session();
if(!authenticated())err('Prihlásenie je potrebné.',401);
$method=$_SERVER['REQUEST_METHOD'];
if($method!=='GET'&&!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN']??null))err('Nepovolená požiadavka.',403);
session_write_close();
function row_record(array $r): array {return array_merge(jdec($r['data']),['id'=>$r['id'],'year'=>(int)$r['year'],'number'=>(int)$r['number'],'updated'=>$r['updated']]);}
function save_attachment(string $key,string $id,array $file): void {
 $s=db()->prepare('INSERT INTO st_attachments(attachment_key,diary_id,mime,contents) VALUES (?,?,?,?)');
 $s->bindValue(1,$key);$s->bindValue(2,$id);$s->bindValue(3,$file['mime']);
 $fp=fopen($file['tmp'],'rb');if(!$fp)throw new RuntimeException('upload');
 try{$s->bindParam(4,$fp,PDO::PARAM_LOB);$s->execute();}finally{fclose($fp);}
}
function attachment_keys(array $v): array {
 $keys=array_column($v['photos']??[],'key');
 foreach(['signLeaderImage','signClubImage'] as $k)if(!empty($v[$k]['key']))$keys[]=$v[$k]['key'];return $keys;
}
try{
 if($method==='GET'){
  $key=$_GET['signature']??$_GET['photo']??null;
  if($key!==null){
   if(!is_string($key)||!preg_match('#^(?:signature/)?[a-f0-9-]{36}/[a-f0-9-]{36}$#D',$key))err('Neplatná príloha.',404);
   $r=q('SELECT mime,contents FROM st_attachments WHERE attachment_key=?',[$key])->fetch();if(!$r)err('Príloha sa nenašla.',404);
   $mime=$r['mime'];if(!in_array($mime,['image/png','image/jpeg','image/webp','image/gif','image/avif'],true))err('Neplatný typ prílohy.',404);
   header('Content-Type: '.$mime);header('Content-Length: '.strlen($r['contents']));echo $r['contents'];exit;
  }
  $rows=q('SELECT id,year,number,data,updated FROM st_diaries ORDER BY year DESC,number DESC')->fetchAll();
  $records=[];$next=[];foreach($rows as $r){$year=(string)$r['year'];$next[$year]=max($next[$year]??1,(int)$r['number']+1);$record=row_record($r);if(empty($record['deleted']))$records[]=$record;}
  $reg=q("SELECT data FROM st_registry WHERE id='main'")->fetchColumn();
  json_out(['records'=>$records,'registry'=>$reg===false?null:jdec($reg),'nextNumbers'=>(object)$next]);
 }
 if($method==='POST'&&str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json')){
  $body=file_get_contents('php://input',false,null,0,1000001);if(strlen($body)>1000000)err('Požiadavka je príliš veľká.',413);
  $raw=jdec($body);$reg=validate_registry($raw['registry']??null);
  q("INSERT INTO st_registry(id,data) VALUES ('main',?) ON DUPLICATE KEY UPDATE data=VALUES(data)",[jenc($reg)]);
  json_out(['ok'=>true]);
 }
 if($method==='DELETE'){
  $id=$_GET['id']??'';if(!is_string($id)||!id_ok($id))err('Neplatný denník.');
  lock_db();
  try{
   db()->beginTransaction();
   $r=q('SELECT data FROM st_diaries WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r||!empty(jdec($r['data'])['deleted']))throw new OutOfBoundsException('Denník sa nenašiel.');
   q('DELETE FROM st_attachments WHERE diary_id=?',[$id]);
   q('UPDATE st_diaries SET data=?,updated=? WHERE id=?',[jenc(['deleted'=>true]),gmdate('Y-m-d\TH:i:s\Z'),$id]);
   db()->commit();
  }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{unlock_db();}
  json_out(['ok'=>true]);
 }
 if($method!=='POST')err('Nepovolená metóda.',405);
 if(empty($_POST)&&empty($_FILES))err('Požiadavka je prázdna alebo prekročila limit PHP.',413);
 $v=validate_record(jdec((string)($_POST['record']??'{}')));
 $yearRaw=$_POST['year']??date('Y');if(!is_string($yearRaw)||!preg_match('/^\d{4}$/D',$yearRaw)||(int)$yearRaw<1900||(int)$yearRaw>2100)bad('Zadajte platný štvormiestny evidenčný rok (1900 – 2100).');$year=(int)$yearRaw;
 $nr=$_POST['number']??'';if(!is_string($nr)||($nr!==''&&(!preg_match('/^\d{1,6}$/D',$nr)||(int)$nr<1)))bad('Číslo technického denníka musí byť kladné celé číslo (1 až 999999).');
 $existing=$_POST['id']??'';if(!is_string($existing)||($existing!==''&&!id_ok($existing)))bad('Neplatný denník.');
 $files=[];$total=0;
 if(isset($_FILES['files'])){
  $list=$_FILES['files'];if(!is_array($list['name']))bad('Neplatné fotografie.');
  foreach($list['name'] as $i=>$name){
   $f=[];foreach(['name','tmp_name','size','error'] as $k)$f[$k]=$list[$k][$i]??null;
   $f=upload_file($f);$total+=$f['size'];$files[]=$f;
  }
 }
 if(count($files)+count($v['photos'])>20||$total>40*1024*1024)bad('Najviac 20 fotografií a 40 MB na jedno uloženie.');
 $signs=[];foreach(['signLeaderImage','signClubImage'] as $field)if(isset($_FILES[$field])&&$_FILES[$field]['error']!==UPLOAD_ERR_NO_FILE)$signs[$field]=upload_file($_FILES[$field],true);
 lock_db();
 try{
  db()->beginTransaction();$old=null;$oldData=[];
  if($existing!==''){
   $old=q('SELECT * FROM st_diaries WHERE id=? FOR UPDATE',[$existing])->fetch();if(!$old)throw new OutOfBoundsException('Denník sa nenašiel.');
   $oldData=jdec($old['data']);if(!empty($oldData['deleted']))throw new OutOfBoundsException('Denník sa nenašiel.');
  }
  $id=$old?$old['id']:uuid();
  $number=$nr!==''?(int)$nr:($old?(int)$old['number']:(int)q('SELECT COALESCE(MAX(number),0)+1 FROM st_diaries WHERE year=?',[$year])->fetchColumn());
  if($number>999999)bad('Číslo prekročilo povolenú hodnotu.');
  $conf=q('SELECT id FROM st_diaries WHERE year=? AND number=?',[$year,$number])->fetchColumn();
  if($conf!==false&&$conf!==$id)throw new DomainException('Toto číslo technického denníka už bolo v danom roku použité. Vyberte iné číslo.');
  $oldPhotos=array_column($oldData['photos']??[],'key');$currentKeys=[];
  foreach($v['photos'] as $p){if(!in_array($p['key'],$oldPhotos,true)||isset($currentKeys[$p['key']]))bad('Neplatná príloha.');$currentKeys[$p['key']]=true;}
  foreach(['signLeaderImage','signClubImage'] as $field)if($v[$field]!==null&&$v[$field]['key']!==($oldData[$field]['key']??null))bad('Neplatný podpis.');
  $updated=gmdate('Y-m-d\TH:i:s\Z');
  if(!$old)q('INSERT INTO st_diaries(id,year,number,data,updated) VALUES (?,?,?,?,?)',[$id,$year,$number,jenc($v),$updated]);
  foreach($files as $i=>$f){$key=$id.'/'.uuid();save_attachment($key,$id,$f);$caption=$_POST['captions'][$i]??'';$v['photos'][]=['key'=>$key,'name'=>$f['name'],'caption'=>valstr($caption,300)];}
  foreach($signs as $field=>$f){$key='signature/'.$id.'/'.uuid();save_attachment($key,$id,$f);$v[$field]=['key'=>$key,'name'=>$f['name'],'caption'=>''];}
  q('UPDATE st_diaries SET year=?,number=?,data=?,updated=? WHERE id=?',[$year,$number,jenc($v),$updated,$id]);
  foreach(array_diff(attachment_keys($oldData),attachment_keys($v)) as $key)q('DELETE FROM st_attachments WHERE attachment_key=? AND diary_id=?',[$key,$id]);
  db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{unlock_db();}
 json_out(['record'=>array_merge($v,['id'=>$id,'year'=>$year,'number'=>$number,'updated'=>$updated])]);
}catch(InvalidArgumentException|JsonException $e){err($e instanceof JsonException?'Neplatný formát údajov.':$e->getMessage(),400);}
 catch(OutOfBoundsException $e){err($e->getMessage(),404);}
 catch(DomainException $e){err($e->getMessage(),409);}
 catch(Throwable $e){error_log('Speleo API: '.$e->getMessage());if($e instanceof PDOException&&$e->getCode()==='23000')err('Číslo denníka už existuje alebo nastal konflikt údajov.',409);err('Operácia sa nepodarila. Skontrolujte pripojenie a skúste znova.',503);}
