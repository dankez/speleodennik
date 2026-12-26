export type Session={date:string,start:string,end:string,over:boolean,pause:number};
export type Person={name:string,kind:"Člen SSS"|"Hosť",hours:number|null};
export type Photo={key:string,name:string,caption:string};
export type Location={name:string,position:string,karst:string,range:string};
export type Registry={members:string[],locations:Location[],rosterVersion?:number};
export type SignatureField="signLeaderImage"|"signClubImage";
export type Diary={id?:string,year?:number,number?:number,updated?:string,location:string,position:string,karst:string,range:string,weather:string,leader:string,sessions:Session[],people:Person[],extraPeople:number,activity:string,description:string,next:string,notes:string,results:{name:string,length:number,depth:number,volume?:number}[],signLeader:string,signLeaderDate:string,signClub:string,signClubDate:string,signLeaderImage?:Photo|null,signClubImage?:Photo|null,photos:Photo[]};
export const today=()=>{const d=new Date();return [d.getFullYear(),String(d.getMonth()+1).padStart(2,"0"),String(d.getDate()).padStart(2,"0")].join("-")};
export const newDiary=():Diary=>({location:"",position:"",karst:"",range:"Malé Karpaty",weather:"",leader:"",sessions:[{date:today(),start:"09:00",end:"15:00",over:false,pause:0}],people:[],extraPeople:0,activity:"Prieskum a prolongácia",description:"",next:"",notes:"",results:[{name:"Vyhĺbené",length:0,depth:0,volume:0},{name:"Objavené",length:0,depth:0},{name:"Zamerané",length:0,depth:0}],signLeader:"",signLeaderDate:"",signClub:"",signClubDate:"",signLeaderImage:null,signClubImage:null,photos:[]});
const m=(t:string)=>{const a=t.split(":").map(Number);return a[0]*60+a[1]};
export const duration=(s:Session)=>Math.max(0,(m(s.end)-m(s.start)+(s.over?1440:0)-s.pause)/60)||0;
export const hours=(d:Diary)=>d.sessions.reduce((sum,s)=>sum+duration(s),0);
export const personHours=(d:Diary)=>d.people.reduce((sum,p)=>sum+(p.hours??hours(d)),0);
export const fmt=(n:number)=>n.toLocaleString("sk-SK",{maximumFractionDigits:2});
export const fmtVolume=(n:number)=>n.toLocaleString("sk-SK",{maximumFractionDigits:3});
export const legacyExcavation=(r:Diary["results"][number])=>r.length||r.depth?"Pôvodný údaj: dĺžka "+fmt(r.length)+" m, hĺbka "+fmt(r.depth)+" m":"";
export const resultLabel=(r:Diary["results"][number],i:number)=>i===0?"Vyhĺbené (objem) [m³]:":r.name+" (dĺžka, hĺbka) [m]:";
export const resultValue=(r:Diary["results"][number],i:number)=>i===0?(r.volume===undefined?"neuvedené":fmtVolume(r.volume))+(legacyExcavation(r)?" · "+legacyExcavation(r):""):fmt(r.length)+"; "+fmt(r.depth);
export const formatDate=(s:string)=>s?s.split("-").reverse().join("."):"—";
// The default follows the club's local calendar, including the New Year transition.
export const currentClubYear=(date:Date=new Date())=>Number(new Intl.DateTimeFormat("en",{timeZone:"Europe/Bratislava",year:"numeric"}).format(date));
export const validEvidenceYear=(year:string)=>/^\d{4}$/.test(year)&&Number(year)>=1900&&Number(year)<=2100;
export const diaryNo=(d:Diary)=>d.number?String(d.number).padStart(3,"0")+"/"+(d.year??currentClubYear()):"—/"+(d.year??currentClubYear());
export const photoUrl=(p:Photo)=>"api.php?photo="+encodeURIComponent(p.key);
export const nameKey=(name:string)=>name.trim().replace(/\s+/g," ").toLocaleLowerCase("sk");

export const signatureUrl=(p:Photo)=>"api.php?signature="+encodeURIComponent(p.key);
