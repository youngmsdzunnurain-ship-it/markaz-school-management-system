(() => {
'use strict';
const $=id=>document.getElementById(id), state={date:new Date(),events:[],canManage:false};
const colors={term:'#0f9d70',exam:'#e05252',test:'#ef8d32',break:'#8b5cf6',holiday:'#64748b',open_day:'#0891b2',meeting:'#d97706',programme:'#db2777',deadline:'#dc2626',other:'#2563eb'};
const api='./api/calendar/events.php';
const fmt=d=>{const x=new Date(d);return x.toLocaleDateString(undefined,{day:'numeric',month:'short',year:'numeric'});};
const iso=d=>{const x=new Date(d);return new Date(x.getTime()-x.getTimezoneOffset()*60000).toISOString().slice(0,16);};
const localDateKey=d=>{const x=new Date(d);return x.getFullYear()+'-'+String(x.getMonth()+1).padStart(2,'0')+'-'+String(x.getDate()).padStart(2,'0');};
async function request(url,options={}){const r=await fetch(url,{credentials:'same-origin',...options,headers:{'Content-Type':'application/json',...(options.headers||{})}});const j=await r.json();if(!r.ok||!j.success)throw new Error(j.message||'Calendar request failed.');return j;}
function monthRange(){const y=state.date.getFullYear(),m=state.date.getMonth();return {from:localDateKey(new Date(y,m,1)),to:localDateKey(new Date(y,m+1,0))};}
async function load(){
 const y=state.date.getFullYear(),m=state.date.getMonth();
 $('monthLabel').textContent=state.date.toLocaleDateString(undefined,{month:'long',year:'numeric'});
 state.events=[];
 $('eventCount').textContent='0';
 render();
 const status=$('calendarLoadStatus');
 status.hidden=false;
 status.textContent='Loading calendar events…';
 const from=new Date(y,m,1);from.setDate(from.getDate()-from.getDay());
 const to=new Date(y,m+1,0);to.setDate(to.getDate()+(6-to.getDay()));
 try{
  const data=await request(api+'?from='+localDateKey(from)+'&to='+localDateKey(to));
  state.events=data.events||[];
  state.canManage=!!data.can_manage;
  $('eventEditor').hidden=true;
  $('eventCount').textContent=state.events.length;
  render();
  status.hidden=true;
  if(state.canManage&&!$('newEventButton')){
   const b=document.createElement('button');b.id='newEventButton';b.className='calendar-btn primary';
   b.innerHTML='<i class="fa-solid fa-plus"></i> Add event';b.onclick=()=>edit();
   $('generateCalendar').before(b);
  }
 }catch(error){
  console.error('Calendar events could not be loaded:',error);
  status.hidden=false;
  status.textContent='Calendar dates are shown, but events could not be loaded. '+(error.message||'Please try again.');
 }
}
function updateStats(){const n=c=>state.events.filter(e=>c.includes(e.category)).length;const set=(id,v)=>{const el=$(id);if(el)el.textContent=v;};set('statTerms',n(['term']));set('statExams',n(['exam','test']));set('statBreaks',n(['break','holiday']));}
function openDay(key,matches){const dlg=$('dayDialog');if(!dlg||typeof dlg.showModal!=='function')return;$('dayDialogTitle').textContent=fmt(key+'T00:00:00');const list=$('dayList');list.replaceChildren(...matches.map(e=>{const card=document.createElement('article');card.className='upcoming-item';card.style.setProperty('--event-color',e.color||colors[e.category]||colors.other);const h=document.createElement('strong');h.textContent=e.title;const t=document.createElement('small');t.textContent=fmt(e.starts_at)+(e.starts_at.slice(0,10)!==e.ends_at.slice(0,10)?' – '+fmt(e.ends_at):'');const tag=document.createElement('span');tag.textContent=e.category.replace('_',' ');card.append(h,t,tag);if(e.description){const d=document.createElement('p');d.textContent=e.description;d.style.margin='6px 0 0';d.style.fontSize='13px';card.append(d);}return card;}));dlg.showModal();}
function render(){updateStats();const grid=$('calendarGrid');grid.querySelectorAll('.day-cell').forEach(n=>n.remove());const y=state.date.getFullYear(),m=state.date.getMonth(),first=new Date(y,m,1),start=new Date(y,m,1-first.getDay()),today=new Date();const filter=$('categoryFilter').value;for(let i=0;i<42;i++){const d=new Date(start);d.setDate(start.getDate()+i);const cell=document.createElement('button');cell.type='button';cell.className='day-cell'+(d.getMonth()!==m?' outside':'')+(d.toDateString()===today.toDateString()?' today':'');const day=document.createElement('span');day.className='day-number';day.textContent=d.getDate();cell.append(day);const key=localDateKey(d);const matches=state.events.filter(e=>e.starts_at.slice(0,10)<=key&&e.ends_at.slice(0,10)>=key&&(!filter||e.category===filter));matches.slice(0,3).forEach(e=>{const chip=document.createElement('span');chip.className='event-chip';chip.style.setProperty('--event-color',e.color||colors[e.category]||colors.other);chip.textContent=e.title;chip.title=e.title;if(state.canManage)chip.onclick=ev=>{ev.stopPropagation();edit(e);};cell.append(chip);});if(matches.length>3){const more=document.createElement('small');more.textContent='+'+(matches.length-3)+' more';cell.append(more);}cell.onclick=()=>{if(state.canManage)edit(null,key);else if(matches.length)openDay(key,matches);};grid.append(cell);}const upcoming=state.events.filter(e=>e.ends_at.slice(0,10)>=localDateKey(today)).sort((a,b)=>a.starts_at.localeCompare(b.starts_at)).slice(0,8);$('upcomingEvents').replaceChildren(...upcoming.map(e=>{const card=document.createElement('article');card.className='upcoming-item';card.style.setProperty('--event-color',e.color||colors[e.category]||colors.other);const h=document.createElement('strong');h.textContent=e.title;const p=document.createElement('small');p.textContent=fmt(e.starts_at)+(e.starts_at.slice(0,10)!==e.ends_at.slice(0,10)?' – '+fmt(e.ends_at):'');const tag=document.createElement('span');tag.textContent=e.category.replace('_',' ');card.append(h,p,tag);if(state.canManage)card.onclick=()=>edit(e);return card;}));}
function edit(e=null,date=null){if(!state.canManage)return;const form=$('eventForm');form.reset();$('eventId').value=e?.id||'';$('editorTitle').textContent=e?'Edit event':'Create a school event';$('eventName').value=e?.title||'';$('eventCategory').value=e?.category||'other';$('eventStart').value=e?iso(e.starts_at):date?date+'T08:00':iso(new Date());$('eventEnd').value=e?iso(e.ends_at):date?date+'T16:00':iso(new Date(Date.now()+3600000));$('eventAudience').value=e?.audience||'staff';$('studentResponse').value=e?.student_response||'none';$('eventLocation').value=e?.location||'';$('eventColor').value=e?.color||colors[e?.category]||colors.other;$('eventDescription').value=e?.description||'';$('eventAllDay').checked=e?!!Number(e.all_day):true;$('eventPublished').checked=e?!!Number(e.is_published):true;$('deleteEvent').hidden=!e;$('eventEditor').hidden=false;$('eventEditor').scrollIntoView({behavior:'smooth',block:'start'});}
$('eventForm').addEventListener('submit',async ev=>{ev.preventDefault();const start=$('eventStart').value,end=$('eventEnd').value;if(end<start){alert('The end date must be on or after the start date.');return;}try{await request(api,{method:'POST',headers:{'X-Markaz-Request':'calendar'},body:JSON.stringify({id:$('eventId').value,title:$('eventName').value,category:$('eventCategory').value,starts_at:start,ends_at:end,audience:$('eventAudience').value,student_response:$('studentResponse').value,location:$('eventLocation').value,color:$('eventColor').value,description:$('eventDescription').value,all_day:$('eventAllDay').checked,is_published:$('eventPublished').checked})});await load();alert('Event saved successfully.');}catch(e){alert(e.message);}});
$('deleteEvent').onclick=async()=>{if(!confirm('Delete this calendar event?'))return;try{await request(api,{method:'POST',headers:{'X-Markaz-Request':'calendar'},body:JSON.stringify({action:'delete',id:$('eventId').value})});await load();}catch(e){alert(e.message);}};
$('closeEditor').onclick=()=>$('eventEditor').hidden=true;$('prevMonth').onclick=()=>{state.date.setMonth(state.date.getMonth()-1);load();};$('nextMonth').onclick=()=>{state.date.setMonth(state.date.getMonth()+1);load();};$('todayButton').onclick=()=>{state.date=new Date();load();};$('categoryFilter').onchange=render;
function generate(){const events=state.events.slice().sort((a,b)=>a.starts_at.localeCompare(b.starts_at));const doc=$('printableCalendar');doc.innerHTML='<header class="print-head"><img src="assets/images/markaz-logo.jpg" alt=""><div><small>MARKAZU TA’LIM WA TAHFIZIL QUR’ANIL KAREEM</small><h1>School Academic Calendar</h1><p>'+state.date.getFullYear()+' · Official School Schedule</p></div></header><div class="print-events"></div><footer>MARKAZ · Academic Calendar · Generated '+new Date().toLocaleDateString()+'</footer>';const list=doc.querySelector('.print-events');events.forEach(e=>{const item=document.createElement('article');item.style.setProperty('--event-color',e.color||colors[e.category]||colors.other);const date=document.createElement('time');date.textContent=fmt(e.starts_at)+(e.starts_at.slice(0,10)!==e.ends_at.slice(0,10)?' – '+fmt(e.ends_at):'');const content=document.createElement('div'),title=document.createElement('strong'),desc=document.createElement('p');title.textContent=e.title;desc.textContent=[e.description,e.location].filter(Boolean).join(' · ');content.append(title,desc);const category=document.createElement('span');category.textContent=e.category.replace('_',' ');item.append(date,content,category);list.append(item);});$('generatedPreview').showModal();}
$('generateCalendar').onclick=generate;$('printCalendar').onclick=()=>window.print();$('closePreview').onclick=()=>$('generatedPreview').close();$('printGenerated').onclick=()=>window.print();$('downloadCalendar').onclick=()=>window.print();
$('eventAudience').onchange=()=>{$('studentResponse').disabled=$('eventAudience').value==='staff';if($('studentResponse').disabled)$('studentResponse').value='none';};
document.querySelectorAll('#legendRow .legend-chip').forEach(chip=>chip.addEventListener('click',()=>{const f=$('categoryFilter');f.value=chip.dataset.cat||'';document.querySelectorAll('#legendRow .legend-chip').forEach(c=>c.setAttribute('aria-pressed',c===chip?'true':'false'));render();}));
$('closeDayDialog')?.addEventListener('click',()=>$('dayDialog').close());
$('dayDialog')?.addEventListener('click',e=>{if(e.target===$('dayDialog'))$('dayDialog').close();});
const menu=$('calendarMenu');menu?.addEventListener('click',()=>$('sidebar').classList.toggle('open'));
load().catch(e=>{console.error(e);alert(e.message);});
})();