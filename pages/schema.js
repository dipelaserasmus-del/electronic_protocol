// The database schema page: draws pages/schema.json (written by `artisan schema:page`, kept current by SchemaPageTest).
// One script for both languages: <html lang="en"> → schema.html, <html lang="el"> → schema.el.html.
{
const L=document.documentElement.lang==='el'?'el':'en';
const S={
en:{h1:(t,f)=>`The ΘΗΣΕΑΣ database: ${t} tables, ${f} enforced foreign keys`,
 lead:'Everything else links by convention: an id column, a folder code or a protocol number kept in sync by the application. Hover a column for what it holds; click a table\'s name to follow its links.',
 figs:['tables','columns','enforced foreign keys','links kept by the application','areas'],
 groups:{proto:'Protocols',people:'Users and access',folder:'Folders',mail:'E-mail',backup:'Backups',archive:'ΑΡΙΑΔΝΗ (old years)',system:'System'},
 kind:{fk:'Foreign key, enforced',logical:'By id, not enforced',code:'By code or value',actor:'Who did it'},
 flags:{PK:'Primary key',FK:'Foreign key',UQ:'Unique',IX:'Indexed',auto:'Auto increment',null:'May be empty',notnull:'Required',def:'Default'},
 keys:'Keys and indexes',out:'Points to',inn:'Pointed at by',cols:'Columns',none:'Nothing',
 how:'How to read it',
 help:`<p>Each card is a table; each line inside is a column with its type (<code>?</code> = may be empty).</p><p><b>PK</b> primary key, <b>FK</b> foreign key enforced by the database, <b>→</b> points at another table by the application's convention, <b>UQ</b> unique, <b>IX</b> indexed.</p><p>Hover or tap a column for what it holds. Click a table's coloured name to see every table it is linked to.</p>`,
 core:'The core',why:'Why so few foreign keys',
 whyText:'<p>Most tables date from 2016, when <code>users.id</code> and <code>protocols.id</code> were plain INT columns. Newer tables kept the same convention, and many deliberately keep a label or a name so that their row still makes sense after the record it points to is deleted.</p>',
 load:'Loading the schema…',fail:'The schema data (schema.json) could not be loaded.'},
el:{h1:(t,f)=>`Η βάση δεδομένων του ΘΗΣΕΑ: ${t} πίνακες, ${f} foreign keys στη βάση`,
 lead:'Όλες οι άλλες συνδέσεις κρατιούνται από την εφαρμογή: μια στήλη id, ένας κωδικός φακέλου ή ένας αριθμός πρωτοκόλλου. Περάστε τον δείκτη πάνω από μια στήλη για να δείτε τι κρατά· πατήστε το όνομα ενός πίνακα για να δείτε τις συνδέσεις του.',
 figs:['πίνακες','στήλες','foreign keys στη βάση','συνδέσεις που κρατά η εφαρμογή','περιοχές'],
 groups:{proto:'Πρωτόκολλα',people:'Χρήστες και πρόσβαση',folder:'Φάκελοι',mail:'E-mail',backup:'Αντίγραφα ασφαλείας',archive:'ΑΡΙΑΔΝΗ (παλαιά έτη)',system:'Σύστημα'},
 kind:{fk:'Foreign key στη βάση',logical:'Με id, χωρίς έλεγχο της βάσης',code:'Με κωδικό ή τιμή',actor:'Ποιος το έκανε'},
 flags:{PK:'Πρωτεύον κλειδί',FK:'Foreign key',UQ:'Μοναδικό',IX:'Με ευρετήριο',auto:'Αυτόματη αρίθμηση',null:'Μπορεί να είναι κενό',notnull:'Υποχρεωτικό',def:'Προεπιλογή'},
 keys:'Κλειδιά και ευρετήρια',out:'Δείχνει σε',inn:'Τον δείχνουν',cols:'Στήλες',none:'Κανένα',
 how:'Πώς διαβάζεται',
 help:`<p>Κάθε κάρτα είναι ένας πίνακας· κάθε γραμμή της μια στήλη με τον τύπο της (<code>?</code> = μπορεί να είναι κενή).</p><p><b>PK</b> πρωτεύον κλειδί, <b>FK</b> foreign key που ελέγχει η βάση, <b>→</b> δείχνει σε άλλο πίνακα με σύμβαση της εφαρμογής, <b>UQ</b> μοναδικό, <b>IX</b> με ευρετήριο.</p><p>Περάστε τον δείκτη ή πατήστε μια στήλη για να δείτε τι κρατά. Πατήστε το χρωματιστό όνομα ενός πίνακα για να δείτε όλους τους πίνακες που συνδέονται μαζί του.</p>`,
 core:'Ο πυρήνας',why:'Γιατί τόσο λίγα foreign keys',
 whyText:'<p>Οι περισσότεροι πίνακες είναι του 2016, όταν τα <code>users.id</code> και <code>protocols.id</code> ήταν απλές στήλες INT. Οι νεότεροι πίνακες κράτησαν την ίδια σύμβαση, και πολλοί κρατούν σκόπιμα μια ετικέτα ή ένα όνομα, ώστε η γραμμή τους να διαβάζεται ακόμη κι όταν η εγγραφή στην οποία δείχνει έχει διαγραφεί.</p>',
 load:'Φόρτωση του σχήματος…',fail:'Δεν φορτώθηκαν τα δεδομένα του σχήματος (schema.json).'}
}[L];
const GV={proto:'--g-proto',people:'--g-people',folder:'--g-folder',mail:'--g-mail',backup:'--g-backup',archive:'--g-archive',system:'--g-system'};
const LAYOUT=[['folder'],['proto'],['people','mail'],['backup'],['archive','system']];
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const $=i=>document.getElementById(i);
const canvas=$('canvas'),view=$('view'),sizer=$('sizer'),panel=$('panel'),tip=$('tip');
let T=[],R=[],byName={},z=1,sel=null,hiddenG=new Set(),showActors=false;
canvas.innerHTML=`<p id="wait">${S.load}</p>`;

fetch('schema.json').then(r=>{if(!r.ok)throw 0;return r.json()}).then(start).catch(()=>{canvas.innerHTML=`<p id="wait">${S.fail}</p>`});

function start(data){
  T=data.tables;byName=Object.fromEntries(T.map(x=>[x.name,x]));
  R=data.relations.map(r=>{const[ft,fc]=r.from.split('.'),[tt,tc]=r.to.split('.');return{ft,fc,tt,tc,k:r.kind,note:r.note[L]}});
  const fk=R.filter(r=>r.k==='fk').length;
  $('h1').textContent=S.h1(T.length,fk);$('lead').textContent=S.lead;
  $('figs').innerHTML=[T.length,T.reduce((a,x)=>a+x.cols.length,0),fk,R.length-fk,Object.keys(GV).length].map((n,i)=>`<div><b>${n}</b>${S.figs[i]}</div>`).join('');
  $('legend').innerHTML=[['fk','var(--coral)','solid'],['logical','#2c4a44','solid'],['code','#8a5a00','dotted'],['actor','#7a8a86','dashed']].map(([k,c,st])=>`<span><i style="border-color:${c};border-top-style:${st}"></i>${S.kind[k]}</span>`).join('');
  $('groups').innerHTML=Object.entries(GV).map(([k,v])=>`<button class="chip" data-g="${k}" aria-pressed="true"><b style="background:var(${v})"></b>${S.groups[k]} · ${T.filter(x=>x.group===k).length}</button>`).join('');
  canvas.innerHTML=LAYOUT.map(gs=>`<div class="col">${gs.map(g=>`<h2 class="gh" data-gh="${g}">${S.groups[g]}</h2>`+T.filter(x=>x.group===g).map(x=>`<section class="t" id="t-${esc(x.name)}" data-g="${g}"><h3 tabindex="0" style="background:var(${GV[g]})">${esc(x.name)}<small>${x.cols.length}</small></h3><ul>${x.cols.map(c=>{const[k,kc]=badge(x.name,c);return`<li data-c="${esc(c.n)}"><span class="k ${kc}">${k}</span><span class="nm">${esc(c.n)}</span><span class="ty">${esc(c.type.replace(' unsigned',''))}${c.null?'?':''}</span></li>`}).join('')}</ul></section>`).join('')).join('')}</div>`).join('')+'<svg id="links" aria-hidden="true"></svg>';
  bind();showPanel(null);
  setZ(innerWidth<700?.6:Math.min(1,Math.max(.55,view.clientWidth/1720)));
  const h=location.hash.slice(1);if(byName[h])select(h,true);
  document.fonts?.ready.then(draw);
}
function badge(tb,c){if(c.key==='PK')return['PK','pk'];if(c.key==='FK')return['FK','fk'];if(R.some(r=>r.ft===tb&&r.fc===c.n&&r.k!=='actor'))return['→','fk'];if(c.key)return[c.key,''];return['',''];}
function rowPos(tb,c){const s=$('t-'+tb);if(!s||s.classList.contains('hidden'))return null;const li=s.querySelector(`li[data-c="${c}"]`)||s.querySelector('h3');const cr=canvas.getBoundingClientRect(),r=li.getBoundingClientRect(),sr=s.getBoundingClientRect();return{l:(sr.left-cr.left)/z,r:(sr.right-cr.left)/z,y:(r.top+r.height/2-cr.top)/z};}
function draw(){
  const svg=$('links');if(!svg)return;
  const w=canvas.scrollWidth,h=canvas.scrollHeight;svg.setAttribute('width',w);svg.setAttribute('height',h);svg.setAttribute('viewBox',`0 0 ${w} ${h}`);
  sizer.style.width=w*z+'px';sizer.style.height=h*z+'px';
  svg.innerHTML=R.map((r,i)=>{const a=rowPos(r.ft,r.fc),b=rowPos(r.tt,r.tc);if(!a||!b)return'';let d;
    if(Math.abs(a.l-b.l)<5){const o=Math.min(60,20+Math.abs(a.y-b.y)/10);d=`M${a.l} ${a.y}C${a.l-o} ${a.y} ${b.l-o} ${b.y} ${b.l} ${b.y}`}
    else{const fw=a.l<b.l,x1=fw?a.r:a.l,x2=fw?b.l:b.r,m=(x2-x1)/2;d=`M${x1} ${a.y}C${x1+m} ${a.y} ${x2-m} ${b.y} ${x2} ${b.y}`}
    return`<path class="l ${r.k}" data-i="${i}" d="${d}"/>`}).join('');
  paint();
}
function paint(){
  canvas.classList.toggle('dim',!!sel);
  document.querySelectorAll('.t').forEach(s=>s.classList.remove('rel','sel'));
  const hot=new Set();
  if(sel){$('t-'+sel).classList.add('rel','sel');R.forEach((r,i)=>{if(r.ft===sel||r.tt===sel){hot.add(i);$('t-'+r.ft).classList.add('rel');$('t-'+r.tt).classList.add('rel')}})}
  document.querySelectorAll('#links path').forEach(p=>{const i=+p.dataset.i,r=R[i];p.classList.toggle('hot',hot.has(i));p.classList.toggle('off',r.k==='actor'&&!showActors&&!hot.has(i))});
}
function showPanel(tb){
  if(!tb){panel.innerHTML=`<h2 style="font-family:'Inter Tight',sans-serif;font-weight:700">${S.how}</h2>${S.help}<h4>${S.core}</h4><ul>${['protocols','attachments','protocol_assignments','keepvalues','users'].filter(n=>byName[n]).map(n=>`<li><a data-go="${n}">${n}</a> — ${esc(byName[n].desc[L])}</li>`).join('')}</ul><h4>${S.why}</h4>${S.whyText}`;return}
  const x=byName[tb],out=R.filter(r=>r.ft===tb),inn=R.filter(r=>r.tt===tb);
  const li=r=>`<li>${r.ft===tb?`<code>${esc(r.fc)}</code> → <a data-go="${esc(r.tt)}">${esc(r.tt+'.'+r.tc)}</a>`:`<a data-go="${esc(r.ft)}">${esc(r.ft+'.'+r.fc)}</a> → <code>${esc(r.tc)}</code>`}<span class="tag ${r.k==='fk'?'fk':''}">${S.kind[r.k]}</span><br><small style="color:var(--mut)">${esc(r.note)}</small></li>`;
  panel.innerHTML=`<h2>${esc(x.name)}</h2><span class="grp" style="background:var(${GV[x.group]})">${S.groups[x.group]}</span><p>${esc(x.desc[L])}</p><h4>${S.keys}</h4><ul>${x.indexes.map(i=>`<li class="mono" style="font-size:13px">${esc(i)}</li>`).join('')}</ul><h4>${S.out} (${out.length})</h4><ul>${out.map(li).join('')||`<li>${S.none}</li>`}</ul><h4>${S.inn} (${inn.length})</h4><ul>${inn.map(li).join('')||`<li>${S.none}</li>`}</ul><h4>${S.cols} (${x.cols.length})</h4><ul>${x.cols.map(c=>`<li><code>${esc(c.n)}</code> <small style="color:var(--mut)">${esc(c.type)}${c.null?' · NULL':''}</small><br>${esc(c.d[L])}</li>`).join('')}</ul>`;
  panel.scrollTop=0;
}
function select(tb,scroll){sel=sel===tb&&!scroll?null:tb;paint();showPanel(sel);if(sel&&scroll){const s=$('t-'+sel),vr=view.getBoundingClientRect(),sr=s.getBoundingClientRect();view.scrollBy({left:sr.left-vr.left-40,top:sr.top-vr.top-40,behavior:'smooth'})}}
function tipFor(li){
  const tb=li.closest('.t').id.slice(2),c=byName[tb].cols.find(k=>k.n===li.dataset.c),F=S.flags;
  const fl=[];if(c.key)fl.push(F[c.key]);if(c.auto)fl.push(F.auto);fl.push(c.null?F.null:F.notnull);if(c.default!==null)fl.push(`${F.def} ${c.default}`);
  const links=R.filter(r=>r.ft===tb&&r.fc===c.n).map(r=>`→ ${r.tt}.${r.tc} · ${S.kind[r.k]}`).concat(R.filter(r=>r.tt===tb&&r.tc===c.n).map(r=>`← ${r.ft}.${r.fc}`));
  tip.innerHTML=`<b>${esc(tb)}.${esc(c.n)}</b><div class="ty">${esc(c.type)}</div><div class="fl">${fl.map(f=>`<span>${esc(f)}</span>`).join('')}</div>${esc(c.d[L])}${links.length?`<div class="ln">${links.map(esc).join('<br>')}</div>`:''}`;
}
function placeTip(e){tip.style.display='block';const w=tip.offsetWidth,h=tip.offsetHeight;let x=e.clientX+14,y=e.clientY+14;if(x+w>innerWidth-8)x=e.clientX-w-14;if(y+h>innerHeight-8)y=e.clientY-h-14;tip.style.left=Math.max(8,x)+'px';tip.style.top=Math.max(8,y)+'px'}
function setZ(v){z=Math.max(.3,Math.min(1.6,v));canvas.style.transform=`scale(${z})`;$('zl').textContent=Math.round(z*100)+'%';draw()}
function bind(){
  let cur=null;
  canvas.addEventListener('pointerover',e=>{const li=e.target.closest('li');if(li!==cur){cur?.classList.remove('on');cur=li;if(li){li.classList.add('on');tipFor(li)}else tip.style.display='none'}});
  canvas.addEventListener('pointermove',e=>{if(cur)placeTip(e)});
  canvas.addEventListener('pointerleave',()=>{cur?.classList.remove('on');cur=null;tip.style.display='none'});
  canvas.addEventListener('click',e=>{const h=e.target.closest('h3');if(h){select(h.parentElement.id.slice(2));return}const li=e.target.closest('li');if(li){tipFor(li);placeTip(e)}});
  canvas.addEventListener('keydown',e=>{const h=e.target.closest('h3');if(h&&(e.key==='Enter'||e.key===' ')){e.preventDefault();select(h.parentElement.id.slice(2))}});
  view.addEventListener('scroll',()=>{tip.style.display='none'});
  panel.addEventListener('click',e=>{const a=e.target.closest('[data-go]');if(a){sel=null;select(a.dataset.go,true)}});
  $('clr').onclick=()=>{sel=null;paint();showPanel(null)};
  $('actors').onchange=e=>{showActors=e.target.checked;paint()};
  $('zi').onclick=()=>setZ(z+.1);$('zo').onclick=()=>setZ(z-.1);$('zf').onclick=()=>setZ(view.clientWidth/canvas.scrollWidth);
  $('groups').addEventListener('click',e=>{const b=e.target.closest('.chip');if(!b)return;const g=b.dataset.g,on=hiddenG.has(g);on?hiddenG.delete(g):hiddenG.add(g);b.setAttribute('aria-pressed',on);document.querySelectorAll(`.t[data-g="${g}"],[data-gh="${g}"]`).forEach(s=>s.classList.toggle('hidden',!on));draw()});
  $('q').addEventListener('input',e=>{const q=e.target.value.trim().toLowerCase();let first=null;
    document.querySelectorAll('.t').forEach(s=>{const n=s.id.slice(2),tm=q&&n.includes(q);s.classList.toggle('hit',!!tm);let any=tm;s.querySelectorAll('li').forEach(li=>{const m=q&&li.dataset.c.toLowerCase().includes(q);li.classList.toggle('hit',!!m);any=any||m});if(any&&!first)first=n});
    if(first&&q.length>1){const s=$('t-'+first),vr=view.getBoundingClientRect(),sr=s.getBoundingClientRect();view.scrollBy({left:sr.left-vr.left-40,top:sr.top-vr.top-40})}});
  const ro=new ResizeObserver(()=>draw());ro.observe(canvas);
}
}
