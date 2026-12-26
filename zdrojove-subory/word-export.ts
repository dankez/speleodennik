import {Diary,diaryNo,formatDate,fmt,hours,resultLabel,resultValue,nameKey,photoUrl,signatureUrl,Photo} from "./model";
const enc=new TextEncoder();
const esc=(x:unknown)=>String(x??"").replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g,"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;");
const r=(text:string,bold=false)=>"<w:r>"+(bold?"<w:rPr><w:b/></w:rPr>":"")+"<w:t xml:space=\"preserve\">"+esc(text)+"</w:t></w:r>";
const p=(text:string,bold=false,center=false,size?:number)=>"<w:p><w:pPr>"+(center?"<w:jc w:val=\"center\"/>":"")+(size?"<w:rPr><w:sz w:val=\""+size+"\"/></w:rPr>":"")+"</w:pPr>"+text.split("\n").map((s,i)=>(i?"<w:r><w:br/></w:r>":"")+r(s,bold)).join("")+"</w:p>";
const label=(k:string,v:string)=>"<w:p>"+r(k+" ",true)+r(v)+"</w:p>";
const cell=(inside:string,span=1)=>'<w:tc><w:tcPr><w:tcW w:w="'+(span===2?10000:5000)+'" w:type="dxa"/>'+(span===2?'<w:gridSpan w:val="2"/>':'')+'</w:tcPr>'+inside+'</w:tc>';
const row=(...cells:string[])=>'<w:tr>'+cells.join("")+'</w:tr>';
function zip(files:{name:string,data:Uint8Array}[]):Blob{
 const table=new Uint32Array(256);for(let n=0;n<256;n++){let c=n;for(let i=0;i<8;i++)c=(c&1)?0xedb88320^(c>>>1):c>>>1;table[n]=c>>>0}
 const crc=(a:Uint8Array)=>{let c=0xffffffff;for(let i=0;i<a.length;i++)c=table[(c^a[i])&255]^(c>>>8);return(c^0xffffffff)>>>0};
 const local:Uint8Array[]=[],central:Uint8Array[]=[];let offset=0,clen=0;
 for(const f of files){const name=enc.encode(f.name),c=crc(f.data);const h=new Uint8Array(30+name.length),v=new DataView(h.buffer);v.setUint32(0,0x04034b50,true);v.setUint16(4,20,true);v.setUint16(6,0x800,true);v.setUint32(14,c,true);v.setUint32(18,f.data.length,true);v.setUint32(22,f.data.length,true);v.setUint16(26,name.length,true);h.set(name,30);local.push(h,f.data);
 const ch=new Uint8Array(46+name.length),cv=new DataView(ch.buffer);cv.setUint32(0,0x02014b50,true);cv.setUint16(4,20,true);cv.setUint16(6,20,true);cv.setUint16(8,0x800,true);cv.setUint32(16,c,true);cv.setUint32(20,f.data.length,true);cv.setUint32(24,f.data.length,true);cv.setUint16(28,name.length,true);cv.setUint32(42,offset,true);ch.set(name,46);central.push(ch);offset+=h.length+f.data.length;clen+=ch.length}
 const end=new Uint8Array(22),ev=new DataView(end.buffer);ev.setUint32(0,0x06054b50,true);ev.setUint16(8,files.length,true);ev.setUint16(10,files.length,true);ev.setUint32(12,clen,true);ev.setUint32(16,offset,true);return new Blob([...local,...central,end] as BlobPart[],{type:"application/vnd.openxmlformats-officedocument.wordprocessingml.document"});
}
const ns='xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
const relNs='http://schemas.openxmlformats.org/package/2006/relationships';
const officeRel='http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
const xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
const pageBreak='<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
function imageParagraph(id:number,width:number,height:number,name:string,signature=false){const cx=Math.round(Math.min(signature?2.8:5.9,(signature?.7:5.3)*width/height)*914400), cy=Math.round(cx*height/width);return '<w:p><w:pPr>'+(signature?'<w:jc w:val="left"/>':'<w:jc w:val="center"/><w:keepNext/>')+'</w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'+cx+'" cy="'+cy+'"/><wp:docPr id="'+id+'" name="'+esc(name)+'"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="'+id+'" name="'+esc(name)+'"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rIdImage'+id+'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'+cx+'" cy="'+cy+'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>'}
export async function exportWord(d:Diary){
 const files:{name:string,data:Uint8Array}[]=[];const add=(name:string,data:string)=>files.push({name,data:enc.encode(data)});
 let rels='<Relationship Id="rIdStyles" Type="'+officeRel+'styles" Target="styles.xml"/>';
 let imageId=0;
 const embed=async(ph:Photo,signature=false)=>{
 const res=await fetch(signature?signatureUrl(ph):photoUrl(ph));if(!res.ok)throw Error("Obrázok sa nenačítal");const blob=await res.blob();
 const src=URL.createObjectURL(blob);let width:number,height:number,encoded:Blob,ext:string;
 try{
  const img=await new Promise<HTMLImageElement>((resolve,reject)=>{const el=new Image();el.onload=()=>resolve(el);el.onerror=()=>reject(Error("Obrázok sa nedá načítať"));el.src=src;});
  width=img.naturalWidth;height=img.naturalHeight;
  if(blob.type==="image/png"||blob.type==="image/jpeg"){encoded=blob;ext=blob.type==="image/png"?"png":"jpg";}
  else{const canvas=document.createElement("canvas");const ratio=Math.min(1,1800/Math.max(width,height));canvas.width=Math.max(1,Math.round(width*ratio));canvas.height=Math.max(1,Math.round(height*ratio));const ctx=canvas.getContext("2d")!;ctx.fillStyle="#fff";ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,0,0,canvas.width,canvas.height);encoded=await new Promise<Blob>((resolve,reject)=>canvas.toBlob(b=>b?resolve(b):reject(Error("Obrázok")),"image/jpeg",.9));ext="jpg";}
 }finally{URL.revokeObjectURL(src);}
 const id=++imageId;files.push({name:"word/media/image"+id+"."+ext,data:new Uint8Array(await encoded.arrayBuffer())});rels+='<Relationship Id="rIdImage'+id+'" Type="'+officeRel+'image" Target="media/image'+id+'.'+ext+'"/>';
 return imageParagraph(id,width,height,ph.name,signature);
 };
 let body=p("SLOVENSKÁ SPELEOLOGICKÁ SPOLOČNOSŤ",true,true)+p("SPELEOKLUB TRNAVA",true,true)+p("Technický denník č.: "+diaryNo(d),true,true,30);
 let tableRows=row(cell(label("Lokalita:",d.location),2))+row(cell(label("Poloha lokality:",d.position||"—"),2))+row(cell(label("Krasové územie:",d.karst||"—")),cell(label("Orografický celok:",d.range||"—")))+row(cell(label("Dátum:",d.sessions.map(s=>formatDate(s.date)).join(", "))),cell(label("Pracovná doba:",d.sessions.map(s=>s.start+" – "+s.end+(s.over?" (+1 deň)":"")+(s.pause?" (prestávka "+s.pause+" min)":"")).join("; ")+" ("+fmt(hours(d))+" h)")))+row(cell(label("Počasie počas akcie:",d.weather||"—"),2))+row(cell(label("Vedúci akcie:",d.leader)),cell(label("Ostatní členovia SSS:",d.people.filter(p=>p.kind==="Člen SSS"&&nameKey(p.name)!==nameKey(d.leader)).map(p=>p.name).join(", ")||"nikto")))+row(cell(label("Iní účastníci:",(d.people.filter(p=>p.kind==="Hosť"&&nameKey(p.name)!==nameKey(d.leader)).map(p=>p.name).join(", ")||(!d.extraPeople?"nikto":""))+(d.extraPeople?" · ďalší hostia: "+d.extraPeople:"")),2));
 let desc=p("Popis práce (prípadný nákres):",true)+p(d.description)+(d.next?label("Úlohy na nasledujúcu akciu:",d.next):"")+(d.notes?label("Poznámka:",d.notes):"")+label("Druh činnosti:",d.activity)+(d.people.some(p=>p.hours!==null)?label("Individuálny čas:",d.people.filter(p=>p.hours!==null).map(p=>p.name+" "+fmt(p.hours!)+" h").join("; ")):"");
 tableRows+=row(cell(desc,2));
 for(const [i,x] of d.results.entries())tableRows+=row(cell(label(resultLabel(x,i),resultValue(x,i)),2));
 tableRows+=row(cell(p("Dátum a podpis vedúceho akcie:",true)+p((d.signLeaderDate?formatDate(d.signLeaderDate):"................")+" "+(d.signLeader||".................................."))+(d.signLeaderImage?await embed(d.signLeaderImage,true):"")),cell(p("Dátum a podpis vedúceho klubu:",true)+p((d.signClubDate?formatDate(d.signClubDate):"................")+" "+(d.signClub||".................................."))+(d.signClubImage?await embed(d.signClubImage,true):"")));
 body+='<w:tbl><w:tblPr><w:tblW w:w="10000" w:type="dxa"/><w:tblBorders>'+["top","left","bottom","right","insideH","insideV"].map(x=>'<w:'+x+' w:val="single" w:sz="4" w:color="333333"/>').join("")+'</w:tblBorders><w:tblCellMar><w:top w:w="80" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="80" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid><w:gridCol w:w="5000"/><w:gridCol w:w="5000"/></w:tblGrid>'+tableRows+'</w:tbl>';
 if(d.photos.length){for(let i=0;i<d.photos.length;i++){
 const ph=d.photos[i];
 body+=pageBreak+p("Fotodokumentácia – TD "+diaryNo(d),true,true,26)+p(d.location,false,true)+await embed(ph)+p((i+1)+". "+(ph.caption||ph.name),false,true);
 }}
 add("word/document.xml",xml+'<w:document '+ns+'><w:body>'+body+'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="737" w:right="870" w:bottom="737" w:left="870" w:header="300" w:footer="300"/></w:sectPr></w:body></w:document>');
 add("word/styles.xml",xml+'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="22"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="80" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>');
 add("word/_rels/document.xml.rels",xml+'<Relationships xmlns="'+relNs+'">'+rels+'</Relationships>');
 add("_rels/.rels",xml+'<Relationships xmlns="'+relNs+'"><Relationship Id="rId1" Type="'+officeRel+'officeDocument" Target="word/document.xml"/></Relationships>');
 add("[Content_Types].xml",xml+'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpg" ContentType="image/jpeg"/><Default Extension="png" ContentType="image/png"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
 const out=zip(files),url=URL.createObjectURL(out),a=document.createElement("a");a.href=url;a.download="td"+String(d.number).padStart(3,"0")+"-"+d.year+".docx";a.click();setTimeout(()=>URL.revokeObjectURL(url),2000);
}
