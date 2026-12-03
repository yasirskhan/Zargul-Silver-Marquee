import { readFile, writeFile, access, mkdir } from 'node:fs/promises';
import path from 'node:path';

const root = 'gui-review';
const approved = path.join(root, 'reference');
const live = path.join(root, 'live');
const central = path.join(root, 'central');
const fresh = path.join(root, 'fresh', 'fresh-install', 'gui-parity');
const out = path.join(root, 'index.html');
const widths = [1280, 768, 360];

// UI consolidation is NOT automatically visual parity. Keep this mapping
// explicit so missing independently approved mock screens are never hidden.
const centralMap = {
  dashboard:'home', customers:'directory', installations:'installations',
  licenses:'licensing', licenseQueue:'renewals', plans:'plans',
  billing:'billing', vendorInvoices:'invoices', paymentEvidence:'evidence',
  support:'support', staff:'staff', team:'team', audit:'audit',
  designer:'designer', login:'login',
};
const consolidated = new Set();
const html = value => String(value ?? '').replace(/[&<>"']/g,
  c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const exists = async p => {try{await access(p);return true}catch{return false}};
const load = async p => {
  try{return JSON.parse(await readFile(p,'utf8'))}
  catch{return {items:[],error:'missing manifest: '+p}}
};
const ref=await load(path.join(approved,'manifest.json'));
const current=await load(path.join(live,'manifest.json'));
const byKey=new Map(current.items.map(x=>[[x.area,x.screen,x.width].join(':'),x]));
const rows=[],gaps=[];
for(const m of ref.items) {
  const refPath=path.join(approved,m.area,m.screen+'-'+m.width+'.png');
  let target=null, facts=null, sameScreen=true, qualifier='';
  if(m.area==='central'){
    const alias=centralMap[m.screen];
    if(alias){target=path.join(central,'docs/evidence/central-'+alias+'-'+m.width+'.png');
      if (!(await exists(target))) target=path.join(central,'central-'+alias+'-'+m.width+'.png');
      sameScreen=!consolidated.has(m.screen);
      if(!sameScreen)qualifier='Shared module, not the approved independent screen';
    } else qualifier='No distinct live screen has been mapped or captured';
  } else if(m.area==='public'||m.area==='venue'){
    target=path.join(live,m.area,m.screen+'-'+m.width+'.png');
    facts=byKey.get([m.area,m.screen,m.width].join(':'))||null;
    if (!(await exists(target)) && m.area==='venue' && ['login','setup'].includes(m.screen)) {
      target=path.join(fresh,'venue',m.screen+'-'+m.width+'.png');
    }
  } else if(m.area==='install'||m.area==='setup-steps') {
    target=path.join(fresh,m.area,m.screen+'-'+m.width+'.png');
  } else qualifier='No real capture is mapped for this area';
  const refPresent=await exists(refPath);
  const livePresent=target?await exists(target):false;
  const valid=m.routeMatches!==false&&refPresent&&livePresent&&sameScreen&&(!facts||(facts.status===200&&!facts.error&&!facts.horizontalOverflow));
  const reasons=[];
  if(m.routeMatches===false)reasons.push('Approved mock redirected to '+(m.resolvedRoute||'another page'));
  if(!refPresent)reasons.push('Approved mock screenshot missing');
  if(!livePresent)reasons.push('Real screen screenshot missing');
  if(!sameScreen)reasons.push(qualifier);
  if(facts&&facts.status!==200)reasons.push('Real HTTP status '+facts.status);
  if(facts?.horizontalOverflow)reasons.push('Real page horizontally overflows');
  if(facts?.error)reasons.push(String(facts.error));
  if(!target&&qualifier)reasons.push(qualifier);
  const appearances=[];
  if(facts) for(const key of ['body','header','sidebar','card','button','field']) {
    const a=m.appearance?.[key], b=facts.appearance?.[key];
    if(a&&b&&a.background!==b.background) appearances.push(key+': background '+a.background+' vs '+b.background);
    if(a&&b&&a.radius!==b.radius) appearances.push(key+': corners '+a.radius+' vs '+b.radius);
  }
  const labels = (entry) => (entry?.controls||[]).filter(x=>x.tag==='button')
    .map(x=>x.name||x.label||'').filter(Boolean).map(x=>x.toLowerCase().replace(/[^a-z0-9]+/g,' ').trim());
  const expectedLabels=labels(m), liveLabels=labels(facts);
  const unmatchedButtons=facts?expectedLabels.filter(x=>!liveLabels.some(y=>y===x||y.includes(x)||x.includes(y))).slice(0,16):[];
  if(reasons.length)gaps.push({area:m.area,screen:m.screen,width:m.width,reasons});
  rows.push({mock:m,refPath,livePath:target,refPresent,livePresent,valid,reasons,facts,appearances,unmatchedButtons});
}
const total=rows.length,paired=rows.filter(r=>r.refPresent&&r.livePresent).length;
const checked=rows.filter(r=>r.valid).length;
const summary={reference:'docs/approved-gui-mock/dist',sourceScreens:ref.screens||0,
  widths,totalCaptures:total,pairedCaptures:paired,structurallyComparable:checked,
  missingOrNonEquivalent:gaps.length,reviewState:'VISUAL APPROVAL PENDING',
  note:'Screenshot availability is NOT a pixel-perfect comparison or operator visual acceptance.',
  gaps};
await mkdir(root,{recursive:true});
await writeFile(path.join(root,'summary.json'),JSON.stringify(summary,null,2));
const img = p=>p ? '<img loading="lazy" src="'+html(path.relative(root,p).replaceAll(path.sep,'/'))+'">' : '';
const sections=rows.map((r,i)=>'<article id="screen-'+i+'" class="'+(r.valid?'paired':'gap')+'">'
  +'<header><strong>'+html(r.mock.area)+' / '+html(r.mock.screen)+'</strong>'
  +'<span>'+r.mock.width+'px</span>'
  +'<span class="state">'+(r.valid?'Screenshots available · REVIEW':'GAP')+'</span></header>'
  +(r.reasons.length?'<p class="warning">'+html(r.reasons.join('; '))+'</p>':'')
  +'<div class="shots"><figure><figcaption>Approved mock</figcaption>'
  +(r.refPresent?img(r.refPath):'<p>Missing</p>')+'</figure>'
  +'<figure><figcaption>Real application</figcaption>'
  +(r.livePresent?img(r.livePath):'<p>Missing or no direct equivalent</p>')+'</figure></div>'
  +(r.appearances?.length?'<details><summary>Computed style differences</summary><p>'
  +html(r.appearances.join('; '))+'</p></details>':'')
  +(r.unmatchedButtons?.length?'<details><summary>Mock button labels not present verbatim in live UI</summary><p>'
  +html(r.unmatchedButtons.join('; '))+'</p></details>':'')
  +'<p class="foot">Actual route: '+html(r.facts?.route||'See Central browser evidence')
  +' · Control count, mock: '+html(r.mock.controls?.length||0)
  +', real: '+html(r.facts?.controls?.length??'not sampled')+'</p></article>').join('\n');
const markup='<!doctype html><html lang="en"><meta charset="utf-8">'
  +'<meta name="viewport" content="width=device-width,initial-scale=1">'
  +'<title>Zargul GUI mock vs live visual review</title>'
  +'<style>*{box-sizing:border-box}body{margin:0;background:#f6f4ee;color:#172b24;'
  +'font:14px/1.5 system-ui,sans-serif}main{max-width:1540px;margin:auto;padding:24px}'
  +'h1{font:700 32px Georgia,serif}p{max-width:100ch}nav{padding:12px;'
  +'background:#fff;border:1px solid #e3e4db;border-radius:10px}'
  +'nav a{margin-right:12px;color:#123d2d}article{background:#fff;'
  +'border:1px solid #e3e4db;border-radius:11px;padding:18px;margin:18px 0}'
  +'article.gap{border-left:4px solid #a42f45}article header{display:flex;gap:14px;'
  +'align-items:center;flex-wrap:wrap}article header strong{font-size:17px}'
  +'.state{font-weight:700;color:#8d6c35}.warning{color:#9b2c2c;font-weight:650}'
  +'.shots{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:14px}'
  +'figure{min-width:0;margin:0}figcaption{font-weight:700;padding:6px 0}'
  +'img{display:block;width:100%;height:auto;border:1px solid #ddd;border-radius:6px}'
  +'.foot{color:#68776e;font-size:12px}@media(max-width:720px)'
  +'{.shots{grid-template-columns:1fr}}'
  +'</style><main><h1>Zargul approved GUI vs real application</h1>'
  +'<p><strong>VISUAL APPROVAL PENDING.</strong> This report is evidence for '
  +'screen-by-screen human comparison, not a claim that all buttons, fields, layout '
  +'and behavior are identical. Synthetic mock data differs from live test records.</p>'
  +'<nav>Approved mock captures: '+total+' · Paired screenshots: '+paired
  +' · Comparable screens: '+checked+' · Explicit gaps: '+gaps.length
  +' · <a href="summary.json">Machine-readable gap report</a></nav>'
  +sections+'</main></html>';
await writeFile(out,markup);
console.log('GUI visual review:',JSON.stringify({
  total,paired,structurallyComparable:checked,gaps:gaps.length,report:out
}));
