<?php
declare(strict_types=1);
function bad(string $m='Skontrolujte povinné polia a formát údajov.'): never {throw new InvalidArgumentException($m);}
function valstr(mixed $v,int $max=300,bool $required=false): string {
 if(!is_string($v)||!preg_match('//u',$v))bad();
 $v=trim($v); if(mb_strlen($v,'UTF-8')>$max||($required&&$v===''))bad();return $v;
}
function valnum(mixed $v,float $max,bool $integer=false): int|float {
 if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>$max||($integer&&floor($v)!=(float)$v))bad();
 return $integer?(int)$v:$v;
}
function vallist(mixed $v,int $min,int $max): array {if(!is_array($v)||!array_is_list($v)||count($v)<$min||count($v)>$max)bad();return $v;}
function name_key(string $s): string {return mb_strtolower(preg_replace('/\s+/u',' ',trim($s))??$s,'UTF-8');}
function valid_day(string $s): bool {return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$s,$m)===1&&(int)$m[1]>=1900&&(int)$m[1]<=2100&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);}
function valphoto(mixed $v): array {
 if(!is_array($v))bad();return ['key'=>valstr($v['key']??null,200,true),'name'=>valstr($v['name']??null,250),'caption'=>valstr($v['caption']??null,300)];
}
function validate_record(mixed $raw): array {
 if(!is_array($raw))bad();
 $v=[];
 foreach(['location','leader','activity'] as $k)$v[$k]=valstr($raw[$k]??null,300,true);
 foreach(['position','karst','range','weather','signLeader','signClub','signLeaderDate','signClubDate'] as $k)$v[$k]=valstr($raw[$k]??null);
 foreach(['signLeaderDate','signClubDate'] as $k)if($v[$k]!==''&&!valid_day($v[$k]))bad('Neplatný dátum podpisu.');
 $v['description']=valstr($raw['description']??null,30000,true);
 foreach(['next','notes'] as $k)$v[$k]=valstr($raw[$k]??null,10000);
 $v['extraPeople']=valnum($raw['extraPeople']??null,1000,true);
 $v['sessions']=[];$total=0;
 foreach(vallist($raw['sessions']??null,1,40) as $s){
   if(!is_array($s))bad();
   $date=valstr($s['date']??null,10,true);$start=valstr($s['start']??null,5,true);$end=valstr($s['end']??null,5,true);
   if(!valid_day($date)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$start)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$end)||!is_bool($s['over']??null))bad('Skontrolujte dátum a čas.');
   $pause=valnum($s['pause']??null,1440);
   $m=fn(string $t)=>(int)substr($t,0,2)*60+(int)substr($t,3,2);
   $mins=$m($end)-$m($start)+($s['over']?1440:0)-$pause;
   if($mins<=0||$mins>1440)bad('Skontrolujte pracovný čas a prestávky.');
   $total+=$mins/60;$v['sessions'][]=['date'=>$date,'start'=>$start,'end'=>$end,'over'=>$s['over'],'pause'=>$pause];
 }
 $v['people']=[];$names=[];
 foreach(vallist($raw['people']??null,1,200) as $p){
   if(!is_array($p))bad();
   $name=valstr($p['name']??null,300,true);$kind=$p['kind']??null;
   if(!in_array($kind,['Člen SSS','Hosť'],true))bad();
   $h=$p['hours']??null;if($h!==null){$h=valnum($h,960);if($h>$total+.001)bad('Individuálny čas nesmie prekročiť celkový čas akcie.');}
   $key=name_key($name);if(isset($names[$key]))bad('Účastníci sa nesmú opakovať.');$names[$key]=true;
   $v['people'][]=['name'=>$name,'kind'=>$kind,'hours'=>$h];
 }
 if(!isset($names[name_key($v['leader'])]))bad('Vedúci musí byť medzi účastníkmi.');
 $v['results']=[];
 foreach(vallist($raw['results']??null,3,3) as $i=>$r){
   if(!is_array($r))bad();
   $entry=['name'=>['Vyhĺbené','Objavené','Zamerané'][$i],'length'=>valnum($r['length']??null,100000),'depth'=>valnum($r['depth']??null,100000)];
   if($i===0&&array_key_exists('volume',$r))$entry['volume']=valnum($r['volume'],1000000);
   $v['results'][]=$entry;
 }
 $v['photos']=array_map('valphoto',vallist($raw['photos']??null,0,20));
 foreach(['signLeaderImage','signClubImage'] as $k)$v[$k]=isset($raw[$k])?valphoto($raw[$k]):null;
 return $v;
}
function validate_registry(mixed $v): array {
 if(!is_array($v))bad('Neplatný register.');
 $members=array_map(fn($x)=>valstr($x,300,true),vallist($v['members']??null,0,500));
 $locations=[];foreach(vallist($v['locations']??null,0,500) as $l){
  if(!is_array($l))bad('Neplatný register.');
  $locations[]=['name'=>valstr($l['name']??null,300,true),'position'=>valstr($l['position']??null),'karst'=>valstr($l['karst']??null),'range'=>valstr($l['range']??null)];
 }
 return ['members'=>$members,'locations'=>$locations,'rosterVersion'=>2];
}
function upload_file(array $f,bool $signature=false): array {
  if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))bad('Nahrávanie súboru zlyhalo. Skontrolujte limit PHP.');
  $size=(int)$f['size'];if($size<1||$size>($signature?5:10)*1024*1024)bad('Príloha prekročila povolenú veľkosť.');
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
  $allowed=$signature?['image/jpeg','image/png']:['image/jpeg','image/png','image/webp','image/gif','image/avif'];
  if(!in_array($mime,$allowed,true)||@getimagesize($f['tmp_name'])===false)bad('Použite platný obrázok v povolenom formáte.');
  return ['mime'=>$mime,'tmp'=>$f['tmp_name'],'size'=>$size,'name'=>mb_substr(basename((string)$f['name']),0,250,'UTF-8')];
}
