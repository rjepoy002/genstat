'use strict';
(() => {
 const report=window.genstatReport;
 const byId=id=>document.getElementById('coop-monitoring-'+id);
 const open=byId('open'),dialog=document.getElementById('coop-monitoring');
 const search=byId('search'),area=byId('area'),tbody=byId('rows'),status=byId('status');
 const clear=byId('clear'),summary=byId('subtotal').parentElement;
 const unavailable='COOP Consumption details could not be verified.';
 let dataset=null,controller=null;

 function decimalTotal(rows){
  const parts=rows.filter(row=>row.contribution!==null).map(row=>row.contribution.split('.'));
  const scale=parts.reduce((max,part)=>Math.max(max,part[1]?.length??0),2);
  const sum=parts.reduce((value,[whole,fraction=''])=>value+BigInt(whole+fraction.padEnd(scale,'0')),0n);
  const digits=sum.toString().padStart(scale+1,'0');
  return digits.slice(0,-scale)+'.'+digits.slice(-scale).replace(/0+$/,'').padEnd(2,'0');
 }
 function format(value){
  if(value===null)return '—';
  const [whole,fraction='']=value.split('.');
  return whole.replace(/\B(?=(\d{3})+(?!\d))/g,',')+'.'+fraction.padEnd(2,'0');
 }
 function partial(rows){
  return rows.some(row=>row.contribution===null&&row.status!=='Inactive');
 }
 function totalLabel(rows,incomplete,unit=''){
  if(incomplete&&!rows.some(row=>row.contribution!==null))return '— (unavailable)';
  return format(decimalTotal(rows))+unit+(incomplete?' (partial)':'');
 }
 function renderRows(){
  tbody.replaceChildren();
  if(dataset===null)return;
  const needle=search.value.trim().toLocaleLowerCase();
  const matches=dataset.rows.filter(row=>(area.value===''||String(row.areaId)===area.value)&&
   [row.code,row.name,row.area].some(value=>(value??'').toLocaleLowerCase().includes(needle)));
  const fragment=document.createDocumentFragment();
  for(const row of matches){
   const tr=document.createElement('tr');
   tr.dataset.account=row.id;
   for(const value of [row.code,row.name??'—',row.area??'—',format(row.contribution)]){
    const td=document.createElement('td');
    td.textContent=value;
    tr.append(td);
   }
   if(row.contribution===null||/^0+(?:\.0+)?$/.test(row.contribution))
    tr.lastElementChild.classList.add('text-slate-600!','dark:text-[var(--gs-text-muted)]!');
   fragment.append(tr);
  }
  if(!matches.length){
   const row=document.createElement('tr'),cell=document.createElement('td');
   cell.colSpan=4;
   cell.textContent=dataset.rows.length?'No accounts match your search.':'No COOP Consumption accounts are registered.';
   row.append(cell);fragment.append(row);
  }
  tbody.append(fragment);
  byId('subtotal').textContent=totalLabel(matches,partial(matches),' KWH');
  byId('count').textContent='Showing '+matches.length+' of '+dataset.rows.length+' registered accounts';
  summary.hidden=false;
  clear.hidden=search.value==='';
 }
 function fill(response){
  dataset=response.dataset;
  const filters=new Map(dataset.rows.map(row=>[String(row.areaId),row.area??'Unavailable']));
  const selected=area.value;
  area.replaceChildren(new Option('All Areas',''),...[...filters].sort((a,b)=>a[1].localeCompare(b[1]))
   .map(([id,name])=>new Option(name,id)));
  area.value=filters.has(selected)?selected:'';
  const rows=dataset.rows;
  const failures=rows.filter(row=>row.contribution===null&&row.status!=='Inactive').length;
  const inactive=rows.filter(row=>row.status==='Inactive').length;
  byId('registered').textContent=rows.length;
  byId('billed').textContent=rows.filter(row=>row.status==='Available').length;
  byId('missing').textContent=rows.filter(row=>row.status==='No Billing').length;
  const notes=[];
  if(response.saved)notes.push('Saved report data.');
  if(failures||inactive)notes.push(failures+' with errors, '+inactive+' inactive.');
  if(!dataset.complete)notes.push('Some consumption details could not be verified.');
  if(dataset.fallbackCells.length)notes.push('The report is using a previously verified area total for '+dataset.fallbackCells.join(', ')+'. Its individual account breakdown is unavailable.');
  if(response.manual.length)notes.push('Some report values have manual overrides ('+response.manual.join(', ')+'). Account totals reflect calculated COOP consumption before manual adjustments.');
  status.textContent=notes.join(' ');
  search.disabled=area.disabled=false;
  renderRows();
 }
 async function load(firstOpen=false){
  controller?.abort();
  const active=new AbortController();
  controller=active;
  const {month,csrf,hash,workingId,snapshotRevision}=report.snapshot();
  const label=new Intl.DateTimeFormat('en',{month:'long',year:'numeric',timeZone:'UTC'})
   .format(new Date(month.slice(0,4)+'-'+month.slice(4)+'-01T00:00:00Z'));
  byId('period').textContent=label;
  dataset=null;
  tbody.replaceChildren();
  for(const metric of ['registered','billed','missing'])byId(metric).textContent='—';
  summary.hidden=clear.hidden=true;
  byId('subtotal').textContent=byId('count').textContent='';
  status.textContent='Loading COOP Consumption...';
  search.disabled=area.disabled=true;
  try{
   const reply=await fetch('coop-monitoring-api.php',{method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify({month,csrf,hash,workingId,snapshotRevision}),signal:active.signal});
   if(!reply.ok)throw Error();
   const response=await reply.json();
   if(active.signal.aborted||!dialog.open||report.snapshot().workingId!==workingId)return;
   if(response.month!==month||(response.dataset&&response.dataset.month!==month))throw Error();
   if(response.dataset===null){
    status.textContent=response.saved?'Account-level details are unavailable for this saved report.':unavailable;
    return;
   }
   fill(response);
   if(firstOpen&&(document.activeElement===dialog||document.activeElement===document.body))search.focus();
  }catch{
   if(!active.signal.aborted&&dialog.open)status.textContent=unavailable;
  }
 }
 search.addEventListener('input',renderRows);
 clear.addEventListener('click',()=>{
  search.value='';
  renderRows();
  search.focus();
 });
 area.addEventListener('change',renderRows);
 open.addEventListener('click',()=>{
  if(dialog.open||document.querySelector('dialog[open]'))return;
  search.value='';area.value='';
  dialog.showModal();
  void load(true);
 });
 dialog.addEventListener('close',()=>{controller?.abort();open.focus({preventScroll:true});});
 window.addEventListener('genstat-coop-context',()=>{if(dialog.open)void load();});
 window.addEventListener('genstat-period-loading',()=>{if(dialog.open)dialog.close();});
})();
