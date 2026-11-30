(() => {
'use strict';
const API='./api/online-class/index.php';
const $=id=>document.getElementById(id);
const state={levels:[],subjects:[],students:[],attendance:[],results:[],release:false,footer:{},resultStudents:[],resultOptionsRequest:0,session:'2026/2027',term:'First Term',signatures:{teacher:'',director:'',date:''}};
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const today=()=>new Date().toLocaleDateString('en-CA');
function formatOnlineReportDate(value){const match=String(value||'').match(/^(\d{4})-(\d{2})-(\d{2})$/);return match?match[3]+'/'+match[2]+'/'+match[1]:(value||'To be announced');}
function populateResultSessions(){const select=$('resultSession');if(!select)return;const current=new Date().getFullYear();const first=2026;const last=Math.max(current+10,2036);const sessions=[];for(let year=first;year<=last;year++)sessions.push(year+'/'+(year+1));select.innerHTML=sessions.map(value=>'<option value="'+value+'">'+value+'</option>').join('');const startYear=Math.max(2026,new Date().getMonth()>=8?current:current-1);const preferred=startYear+'/'+(startYear+1);select.value=sessions.includes(preferred)?preferred:sessions[0];state.session=select.value;}
function signatureImageSource(value){const raw=String(value||'').trim();if(!raw)return '';if(/^data:image\//i.test(raw)||/^https?:\/\//i.test(raw))return raw;return './'+raw.replace(/^\/+/, '').replace(/^\.\//,'')+'?v='+Date.now();}
function signatureMarkup(imageKey,textKey,alt){const image=state.footer[imageKey],legacy=state.footer[textKey];if(!image)return esc(legacy||'—');const src=signatureImageSource(image);return '<img class="online-report-signature" src="'+esc(src)+'" alt="'+esc(alt)+'" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span class="signature-fallback" data-signature-fallback hidden>'+esc(legacy||'—')+'</span>';}
async function waitForReportImages(root){const images=Array.from(root.querySelectorAll('img'));await Promise.all(images.map(img=>{if(typeof img.decode==='function')return img.decode().catch(()=>{});if(img.complete)return Promise.resolve();return new Promise(resolve=>{img.addEventListener('load',resolve,{once:true});img.addEventListener('error',resolve,{once:true});});}));}
function message(text,error=false){const el=$('onlineMessage');el.textContent=text;el.classList.toggle('error',error);el.classList.remove('online-hidden');}
async function loadWorkspaceGreeting(){try{const response=await fetch('./api/auth/me.php',{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});const data=await response.json().catch(()=>({}));if(!response.ok||!data.success||!data.admin)return;const name=data.admin.name||'Administrator';const role=data.admin.role||'admin';const hour=new Date().getHours();$('welcomeGreeting').textContent=hour<12?'Good morning':hour<17?'Good afternoon':'Good evening';$('welcomeAdminName').textContent=name;$('welcomeRoleLabel').textContent=({admin:'School administration',exam_officer:'Examination office',management:'School management'})[role]||'Online Learning workspace';}catch(_){}}
function clearMessage(){$('onlineMessage').classList.add('online-hidden');}
async function request(url,options={}){const response=await fetch(url,{credentials:'same-origin',cache:'no-store',...options,headers:{Accept:'application/json',...(options.body?{'Content-Type':'application/json','X-Markaz-Request':'attendance'}:{}),...(options.headers||{})}});const data=await response.json().catch(()=>({}));if(!response.ok||!data.success)throw new Error(data.message||'The request could not be completed.');return data;}
function closeSidebar(){const sidebar=$('sidebar'),overlay=$('sidebarOverlay'),button=$('menuButton');if(window.innerWidth<=850){sidebar?.classList.remove('open');overlay?.classList.remove('visible');button?.setAttribute('aria-expanded','false');}}
populateResultSessions();
function setTab(tab){document.querySelectorAll('.online-tab-panel').forEach(panel=>panel.classList.toggle('online-hidden',panel.id!=='tab-'+tab));document.querySelectorAll('[data-tab-link]').forEach(link=>link.classList.toggle('active',link.dataset.tabLink===tab));if(tab==='students')loadStudents();if(tab==='attendance')loadAttendance();if(tab==='results')loadResults();if(tab==='settings')renderSettings();if(window.innerWidth<=850)closeSidebar();}
document.querySelectorAll('[data-tab-link]').forEach(a=>a.addEventListener('click',e=>{e.preventDefault();setTab(a.dataset.tabLink);}));
$('menuButton')?.addEventListener('click',()=>{const sidebar=$('sidebar'),overlay=$('sidebarOverlay'),button=$('menuButton');if(window.innerWidth>850){const collapsed=document.body.classList.toggle('sidebar-desktop-closed');desktopSidebarCollapsed=collapsed;sidebar?.classList.toggle('desktop-closed',collapsed);button?.setAttribute('aria-expanded',String(!collapsed));return;}const open=!sidebar?.classList.contains('open');sidebar?.classList.toggle('open',open);overlay?.classList.toggle('visible',open);button?.setAttribute('aria-expanded',String(open));});
$('sidebarOverlay')?.addEventListener('click',closeSidebar);
document.addEventListener('keydown',event=>{if(event.key==='Escape')closeSidebar();});
document.querySelectorAll('.sidebar-nav a').forEach(link=>link.addEventListener('click',()=>{if(window.innerWidth<=850)closeSidebar();}));
let desktopSidebarCollapsed=false;window.addEventListener('resize',()=>{const sidebar=$('sidebar'),overlay=$('sidebarOverlay'),button=$('menuButton');if(window.innerWidth>850){sidebar?.classList.remove('open');overlay?.classList.remove('visible');sidebar?.classList.toggle('desktop-closed',desktopSidebarCollapsed);document.body.classList.toggle('sidebar-desktop-closed',desktopSidebarCollapsed);button?.setAttribute('aria-expanded',String(!desktopSidebarCollapsed));}else{sidebar?.classList.remove('desktop-closed');document.body.classList.remove('sidebar-desktop-closed');button?.setAttribute('aria-expanded',String(sidebar?.classList.contains('open')||false));}});
function levelOptions(){return state.levels.map(l=>'<option value="'+l.id+'">'+esc(l.name)+'</option>').join('');}
async function bootstrap(){try{const d=await request(API+'?action=bootstrap');state.levels=Array.isArray(d.levels)?d.levels:[];state.subjects=Array.isArray(d.subjects)?d.subjects:[];const signatures=d.signatures||{};state.footer={class_teacher_signature_image:signatures.teacher||'',class_teacher_signature:signatures.teacher_text||'',director_signature_image:signatures.director||'',director_signature:signatures.director_text||'',result_signature_date:signatures.date||''};state.signatures={teacher:state.footer.class_teacher_signature_image||state.footer.class_teacher_signature||'',director:state.footer.director_signature_image||state.footer.director_signature||'',date:state.footer.result_signature_date||''};$('onlineStudentLevel').innerHTML=levelOptions();$('studentLevelFilter').innerHTML='<option value="">All levels</option>'+levelOptions();$('subjectLevel').innerHTML=levelOptions();$('attendanceLevel').innerHTML='<option value="">All levels</option>'+levelOptions();$('resultLevel').innerHTML=levelOptions();renderOverview();renderSubjects();updateTestLabel();$('attendanceDate').value=today();}catch(e){message(e.message,true);return;}try{const portal=await request(API+'?action=portal_access');$('onlinePortalAccess').value=portal.enabled?'1':'0';$('onlinePortalAccessStatus').textContent=portal.enabled?'Online Learning student login is enabled.':'Online Learning student login is disabled.';}catch(e){$('onlinePortalAccessStatus').textContent='Unable to check student portal access right now.';message('Dashboard loaded, but portal access settings could not be retrieved: '+e.message,true);}}
$('saveOnlinePortalAccess')?.addEventListener('click',async()=>{try{const d=await request(API+'?action=set_portal_access',{method:'POST',body:JSON.stringify({enabled:$('onlinePortalAccess').value==='1'})});message(d.message);$('onlinePortalAccessStatus').textContent=$('onlinePortalAccess').value==='1'?'Online Learning student login is enabled.':'Online Learning student login is disabled.';}catch(e){message(e.message,true);}});
function updateTestLabel(){const level=state.levels.find(item=>String(item.id)===String($('resultLevel').value));const label=$('resultTestLabel');if(label)label.textContent=level?'Test — '+(level.task_one_name||'Task 1')+' / '+(level.task_two_name||'Task 2')+' (out of 20)':'Test (out of 20)';}
function renderOverview(){$('onlineLevelStats').innerHTML=state.levels.map(l=>'<article class="online-stat"><strong>'+Number(l.student_count||0)+'</strong><span>'+esc(l.name)+' · active learners</span></article>').join('');$('onlineLevelsTable').innerHTML=state.levels.map(l=>'<tr><td><strong>'+esc(l.name)+'</strong></td><td>'+esc(l.tutor_name||'Not configured')+'</td><td>'+Number(l.student_count||0)+'</td><td>'+esc(l.memorization_portion||'Not set')+'</td><td><button class="online-btn" data-edit-level="'+l.id+'">Configure</button></td></tr>').join('');document.querySelectorAll('[data-edit-level]').forEach(b=>b.addEventListener('click',()=>{setTab('settings');const levelForm=$('levelSetting-'+b.dataset.editLevel);const toggle=levelForm?.querySelector('.online-level-toggle');if(toggle&&toggle.getAttribute('aria-expanded')!=='true')toggle.click();levelForm?.scrollIntoView({behavior:'smooth',block:'center'});}));}
async function loadStudents(){try{const level=$('studentLevelFilter').value;const d=await request(API+'?action=students'+(level?'&level_id='+encodeURIComponent(level):''));state.students=d.students;$('onlineStudentsTable').innerHTML=d.students.map(s=>'<tr><td>'+esc(s.admission_number)+'</td><td>'+esc([s.first_name,s.middle_name,s.last_name].filter(Boolean).join(' '))+'</td><td>'+esc(s.level_name+' · '+s.section)+'</td><td>'+esc(s.email||s.phone||'—')+'</td><td>'+(Number(s.is_active)?'Active':'Inactive')+'</td><td><div class="online-actions"><button class="online-btn" type="button" data-edit-student="'+s.id+'">Edit</button><button class="online-btn '+(Number(s.is_active)?'danger':'success')+'" type="button" data-toggle-student="'+s.id+'" data-active="'+(Number(s.is_active)?'1':'0')+'">'+(Number(s.is_active)?'Deactivate':'Reactivate')+'</button></div></td></tr>').join('')||'<tr><td colspan="6">No Online Learning students have been registered.</td></tr>';document.querySelectorAll('[data-edit-student]').forEach(b=>b.addEventListener('click',()=>editStudent(b.dataset.editStudent)));document.querySelectorAll('[data-toggle-student]').forEach(b=>b.addEventListener('click',()=>setStudentStatus(b.dataset.toggleStudent,b.dataset.active!=='1')));}catch(e){message(e.message,true);}}
async function setStudentStatus(id,activate){const student=state.students.find(item=>String(item.id)===String(id));if(!student)return;const action=activate?'reactivate':'deactivate';const name=[student.first_name,student.middle_name,student.last_name].filter(Boolean).join(' ');if(!window.confirm('Are you sure you want to '+action+' '+name+'? '+(activate?'The learner will regain portal access.':'The learner will lose Online Learning portal access and be excluded from attendance and active results.')))return;try{const d=await request(API+'?action=set_student_status',{method:'POST',body:JSON.stringify({id,is_active:activate})});message(d.message);await loadStudents();await bootstrap();}catch(error){message(error.message,true);}}
function editStudent(id){const s=state.students.find(x=>String(x.id)===String(id));if(!s)return;$('onlineStudentId').value=s.id;$('onlineFirstName').value=s.first_name;$('onlineMiddleName').value=s.middle_name||'';$('onlineLastName').value=s.last_name;$('onlineGender').value=s.gender||'';$('onlineStudentLevel').value=s.level_id;$('onlineStudentSection').value=s.section||'';$('onlineStudentEmail').value=s.email||'';$('onlineStudentPhone').value=s.phone||'';$('onlineStudentActive').value=String(Number(s.is_active));$('studentFormTitle').textContent='Update Online Student';$('onlineStudentForm').scrollIntoView({behavior:'smooth'});}
$('onlineStudentForm').addEventListener('submit',async e=>{e.preventDefault();clearMessage();try{const d=await request(API+'?action=save_student',{method:'POST',body:JSON.stringify({id:$('onlineStudentId').value||null,first_name:$('onlineFirstName').value.trim(),middle_name:$('onlineMiddleName').value.trim(),last_name:$('onlineLastName').value.trim(),gender:$('onlineGender').value,level_id:$('onlineStudentLevel').value,section:$('onlineStudentSection').value.trim(),email:$('onlineStudentEmail').value.trim(),phone:$('onlineStudentPhone').value.trim(),is_active:$('onlineStudentActive').value==='1'})});if(d.student?.admission_number){$('newStudentCredentials').textContent='Admission number: '+d.student.admission_number+' · Ask the learner to use their admission number, level, section, academic session and term on the Online Learning results portal.';$('newStudentCredentials').classList.remove('online-hidden');}message(d.message);$('onlineStudentForm').reset();$('onlineStudentId').value='';$('studentFormTitle').textContent='Register an Online Student';await loadStudents();await bootstrap();}catch(err){message(err.message,true);}});
$('clearStudentForm').addEventListener('click',()=>{$('onlineStudentForm').reset();$('onlineStudentId').value='';$('studentFormTitle').textContent='Register an Online Student';$('newStudentCredentials').classList.add('online-hidden');});
$('refreshStudents').addEventListener('click',loadStudents);$('studentLevelFilter').addEventListener('change',loadStudents);
function renderSubjects(){$('onlineSubjectsTable').innerHTML=state.subjects.map(s=>'<tr><td>'+esc(s.level_name)+'</td><td>'+esc(s.name)+'</td><td>'+Number(s.sort_order)+'</td><td>'+(Number(s.is_active)?'Active':'Inactive')+'</td></tr>').join('')||'<tr><td colspan="4">No subjects added yet.</td></tr>';}
$('onlineSubjectForm').addEventListener('submit',async e=>{e.preventDefault();try{const d=await request(API+'?action=save_subject',{method:'POST',body:JSON.stringify({level_id:$('subjectLevel').value,name:$('subjectName').value.trim(),sort_order:$('subjectOrder').value})});message(d.message);$('subjectName').value='';await bootstrap();}catch(err){message(err.message,true);}});
async function loadAttendance(){try{const date=$('attendanceDate').value||today(),level=$('attendanceLevel').value;const d=await request(API+'?action=attendance&date='+encodeURIComponent(date)+(level?'&level_id='+encodeURIComponent(level):''));state.attendance=d.students;$('onlineAttendanceTable').innerHTML=d.students.map(s=>'<tr data-attendance-id="'+s.id+'"><td>'+esc(s.admission_number)+'</td><td>'+esc(s.first_name+' '+s.last_name)+'</td><td>'+esc(s.level_name)+'</td><td><select class="attendance-status"><option value="">Choose status</option>'+['present','absent','late','excused'].map(v=>'<option value="'+v+'" '+(s.status===v?'selected':'')+'>'+v[0].toUpperCase()+v.slice(1)+'</option>').join('')+'</select></td><td><input class="attendance-remark" value="'+esc(s.remarks||'')+'" maxlength="500" aria-label="Attendance remark"></td></tr>').join('')||'<tr><td colspan="5">No active learners in this selection.</td></tr>';updateAttendanceSummary();}catch(e){message(e.message,true);}}
$('loadOnlineAttendance').addEventListener('click',loadAttendance);
function updateAttendanceSummary(){const rows=[...document.querySelectorAll('#onlineAttendanceTable tr[data-attendance-id]')];const counts={present:0,absent:0,late:0,excused:0,unmarked:0};rows.forEach(row=>{const select=row.querySelector('.attendance-status');const value=select?.value||'';if(select)select.dataset.status=value;counts[value||'unmarked']++;});const summary=$('attendanceSummary');if(summary)summary.textContent=rows.length?rows.length+' learners · '+counts.present+' present · '+counts.absent+' absent · '+counts.late+' late · '+counts.excused+' excused · '+counts.unmarked+' unmarked':'';}
$('onlineAttendanceTable').addEventListener('change',updateAttendanceSummary);
$('markAllPresent')?.addEventListener('click',()=>{document.querySelectorAll('#onlineAttendanceTable .attendance-status').forEach(select=>select.value='present');updateAttendanceSummary();});
$('clearAttendanceMarks')?.addEventListener('click',()=>{document.querySelectorAll('#onlineAttendanceTable .attendance-status').forEach(select=>select.value='');updateAttendanceSummary();});
$('saveOnlineAttendance').addEventListener('click',async()=>{const records={};document.querySelectorAll('#onlineAttendanceTable tr[data-attendance-id]').forEach(row=>{records[row.dataset.attendanceId]={status:row.querySelector('.attendance-status').value,remarks:row.querySelector('.attendance-remark').value};});if(!Object.keys(records).length){message('There are no students to save.',true);return;}try{const d=await request(API+'?action=save_attendance',{method:'POST',body:JSON.stringify({date:$('attendanceDate').value,level_id:$('attendanceLevel').value||null,records})});message(d.message);}catch(e){message(e.message,true);}});
$('onlineCreateLevelForm')?.addEventListener('submit',async e=>{e.preventDefault();try{const d=await request(API+'?action=create_level',{method:'POST',body:JSON.stringify({name:$('onlineNewLevelName').value.trim()})});message(d.message);$('onlineNewLevelName').value='';await bootstrap();renderSettings();}catch(err){message(err.message,true);}});
function renderSettings(){
 const container=$('onlineLevelSettings');
 if(!container)return;
 container.innerHTML=state.levels.map(l=>{
  const fieldsId='online-level-fields-'+l.id;
  return '<form class="online-level-form" id="levelSetting-'+l.id+'" data-level="'+l.id+'">'+
   '<div class="online-level-card-head">'+
    '<span class="online-level-mark" aria-hidden="true"><i class="fa-solid fa-book-open"></i></span>'+
    '<div class="online-level-heading"><span class="online-level-kicker">ACADEMIC LEVEL</span><h3>'+esc(l.name)+'</h3><p>Manage tutor, assessments and term dates</p></div>'+
    '<button class="online-level-toggle" type="button" aria-expanded="false" aria-controls="'+fieldsId+'" aria-label="Open '+esc(l.name)+' settings"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>'+
   '</div>'+
   '<div class="online-level-settings-fields" id="'+fieldsId+'" hidden>'+
    '<div class="online-form-grid">'+
     '<div class="online-field"><label>Tutor name</label><input name="tutor_name" maxlength="150" value="'+esc(l.tutor_name||'')+'"></div>'+
     '<div class="online-field"><label>Task name 1</label><input name="task_one_name" maxlength="100" required value="'+esc(l.task_one_name||'Task One')+'"></div>'+
     '<div class="online-field"><label>Task name 2</label><input name="task_two_name" maxlength="100" required value="'+esc(l.task_two_name||'Task Two')+'"></div>'+
     '<div class="online-field"><label>Portion of memorisation</label><input name="memorization_portion" maxlength="255" value="'+esc(l.memorization_portion||'')+'"></div>'+
     '<div class="online-field"><label>First Term — Next Term Begins</label><input type="date" name="first_term_resumption" value="'+esc(l.first_term_resumption||'')+'"></div>'+
     '<div class="online-field"><label>Second Term — Next Term Begins</label><input type="date" name="second_term_resumption" value="'+esc(l.second_term_resumption||'')+'"></div>'+
     '<div class="online-field"><label>Third Term — Next Term Begins</label><input type="date" name="third_term_resumption" value="'+esc(l.third_term_resumption||'')+'"></div>'+
    '</div>'+
    '<div class="online-level-form-actions"><button class="online-btn primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save '+esc(l.name)+' Settings</button><button class="online-btn danger" type="button" data-archive-level="'+l.id+'"><i class="fa-solid fa-box-archive" aria-hidden="true"></i> Archive Level</button></div>'+
   '</div>'+
  '</form>';
 }).join('');
 container.querySelectorAll('.online-level-toggle').forEach(button=>button.addEventListener('click',()=>{
  const expanded=button.getAttribute('aria-expanded')==='true';
  const fields=document.getElementById(button.getAttribute('aria-controls'));
  if(!fields)return;
  fields.hidden=expanded;
  button.setAttribute('aria-expanded',String(!expanded));
  const form=button.closest('.online-level-form');
  const levelName=form?.querySelector('h3')?.textContent||'level';
  button.setAttribute('aria-label',(expanded?'Open ':'Close ')+levelName+' settings');
  button.innerHTML=expanded?'<i class="fa-solid fa-chevron-down" aria-hidden="true"></i>':'<i class="fa-solid fa-chevron-up" aria-hidden="true"></i>';
  form?.classList.toggle('is-expanded',!expanded);
 }));
 container.querySelectorAll('.online-level-form').forEach(form=>form.addEventListener('submit',async e=>{
  e.preventDefault();
  const fd=new FormData(form),payload=Object.fromEntries(fd.entries());payload.id=form.dataset.level;
  try{const d=await request(API+'?action=save_level',{method:'POST',body:JSON.stringify(payload)});message(d.message);await bootstrap();renderSettings();}
  catch(err){message(err.message,true);}
 }));
 container.querySelectorAll('[data-archive-level]').forEach(button=>button.addEventListener('click',async()=>{
  const form=button.closest('.online-level-form');
  const name=form?.querySelector('h3')?.textContent||'this level';
  if(!window.confirm('Archive '+name+'? It will disappear from Online Learning and the student result checker. Student accounts, attendance, results and backups will be retained, not deleted.'))return;
  try{
   const d=await request(API+'?action=archive_level',{method:'POST',body:JSON.stringify({id:button.dataset.archiveLevel})});
   message(d.message);
   await bootstrap();
   renderSettings();
  }catch(err){message(err.message,true);}
 }));
}async function loadResults(){const optionsPromise=populateResultEntryOptions();try{state.session=$('resultSession').value.trim();state.term=$('resultTerm').value;const d=await request(API+'?action=results&level_id='+encodeURIComponent($('resultLevel').value)+'&academic_session='+encodeURIComponent(state.session)+'&term='+encodeURIComponent(state.term));state.results=d.results;state.release=d.is_released;await optionsPromise;$('resultReleaseStatus').textContent=state.release?'Results are RELEASED to students.':'Results are currently hidden from students.';$('toggleOnlineRelease').textContent=state.release?'Hide results':'Release results';$('onlineResultsTable').innerHTML=d.results.map(r=>{const total=[r.attendance_score,r.test_score,r.exam_score].every(v=>v!==null)?Number(r.attendance_score)+Number(r.test_score)+Number(r.exam_score):null;const grade=total===null?'':gradeFor(total);return '<tr><td>'+esc([r.first_name,r.middle_name,r.last_name].filter(Boolean).join(' '))+'<br><small>'+esc(r.admission_number)+'</small></td><td>'+esc(r.subject_name)+'</td><td>'+esc(r.attendance_score??'—')+'</td><td>'+esc(r.test_score??'—')+'</td><td>'+esc(r.exam_score??'—')+'</td><td><strong>'+(total===null?'—':total.toFixed(1))+'</strong></td><td>'+esc(grade?grade.grade+' · '+grade.remark:'')+'</td><td><button class="online-btn" data-edit-result="'+r.student_id+'" data-subject="'+r.subject_id+'">Enter</button> <button class="online-btn" data-print-result="'+r.student_id+'" data-subject="'+r.subject_id+'">PDF / Print</button></td></tr>';}).join('')||'<tr><td colspan="8">Add subjects and students to this level to begin entering results.</td></tr>';document.querySelectorAll('[data-edit-result]').forEach(b=>b.addEventListener('click',()=>editResult(b.dataset.editResult,b.dataset.subject)));document.querySelectorAll('[data-print-result]').forEach(b=>b.addEventListener('click',()=>printResult(b.dataset.printResult)));}catch(e){message(e.message,true);}}
function gradeFor(n){if(n>=80)return{grade:'A',remark:'Awesome'};if(n>=70)return{grade:'B',remark:'Phenomenal'};if(n>=50)return{grade:'C',remark:'Impressive'};if(n>=30)return{grade:'D',remark:'Promising'};return{grade:'E',remark:'Poor'};}
$('loadOnlineResults').addEventListener('click',loadResults);
$('toggleOnlineRelease').addEventListener('click',async()=>{try{const d=await request(API+'?action=release_results',{method:'POST',body:JSON.stringify({level_id:$('resultLevel').value,academic_session:$('resultSession').value.trim(),term:$('resultTerm').value,is_released:!state.release})});message(d.message);await loadResults();}catch(e){message(e.message,true);}});
async function populateResultEntryOptions(){
 const levelId=$('resultLevel').value;
 const studentSelect=$('resultStudentName'),subjectSelect=$('resultSubjectName');
 const requestId=++state.resultOptionsRequest;
 $('resultStudentId').value='';$('resultSubjectId').value='';
 if(!levelId){
  studentSelect.innerHTML='<option value="">Choose level first</option>';
  subjectSelect.innerHTML='<option value="">Choose level first</option>';
  return;
 }
 const query='&level_id='+encodeURIComponent(levelId);
 studentSelect.innerHTML='<option value="">Loading students…</option>';
 subjectSelect.innerHTML='<option value="">Loading subjects…</option>';
 const [studentResult,subjectResult]=await Promise.allSettled([
  request(API+'?action=students'+query),
  request(API+'?action=subjects'+query)
 ]);
 if(requestId!==state.resultOptionsRequest)return;
 if(studentResult.status==='fulfilled'){
  const students=Array.isArray(studentResult.value.students)?studentResult.value.students.filter(s=>Number(s.is_active)===1):[];
  studentSelect.innerHTML='<option value="">Choose a student</option>'+students.map(s=>'<option value="'+s.id+'">'+esc([s.first_name,s.middle_name,s.last_name].filter(Boolean).join(' '))+' · '+esc(s.admission_number)+'</option>').join('');
 }else{
  studentSelect.innerHTML='<option value="">Unable to load students</option>';
  message(studentResult.reason?.message||'Unable to load students for this level.',true);
 }
 if(subjectResult.status==='fulfilled'){
  const subjects=Array.isArray(subjectResult.value.subjects)?subjectResult.value.subjects:[];
  subjectSelect.innerHTML='<option value="">Choose a subject</option>'+subjects.map(s=>'<option value="'+s.id+'">'+esc(s.name)+'</option>').join('');
  if(!subjects.length)subjectSelect.innerHTML='<option value="">No active subjects for this level</option>';
 }else{
  subjectSelect.innerHTML='<option value="">Unable to load subjects</option>';
  message(subjectResult.reason?.message||'Unable to load subjects for this level.',true);
 }
}
function remarkForScore(total){if(total>=80)return'Mashallah! Your dedication and excellent effort are truly commendable. May Allah increase you in beneficial knowledge.';if(total>=70)return'Well done. Your steady effort is showing beautiful progress. Keep revising and moving forward.';if(total>=50)return'Good effort. With consistent revision and practice, you can make even stronger progress.';if(total>=30)return'You are making progress. Keep practising regularly and seek guidance when needed.';return'Please do not be discouraged. Learning is a journey; take it one step at a time and keep trying.';}
function updateResultCalculations(){const values=['scoreAttendance','scoreTest','scoreExam'].map(id=>$(id).value);const complete=values.every(v=>v!=='');const total=complete?values.reduce((sum,v)=>sum+Number(v),0):null;$('resultTotal').value=total===null?'':String(Number(total.toFixed(1)));$('teacherRemark').value=total===null?'':remarkForScore(total);$('directorRemark').value='Mashallah, Barakallahu fi';}
function editResult(studentId,subjectId){const r=state.results.find(x=>String(x.student_id)===String(studentId)&&String(x.subject_id)===String(subjectId));if(!r)return;$('resultStudentName').value=String(r.student_id);$('resultSubjectName').value=String(r.subject_id);$('resultStudentId').value=r.student_id;$('resultSubjectId').value=r.subject_id;$('scoreAttendance').value=r.attendance_score??'';$('scoreTest').value=r.test_score??'';$('scoreExam').value=r.exam_score??'';updateResultCalculations();$('onlineResultForm').scrollIntoView({behavior:'smooth'});}
$('resultLevel').addEventListener('change',()=>{loadResults();});$('resultStudentName').addEventListener('change',()=>{$('resultStudentId').value=$('resultStudentName').value;});$('resultSubjectName').addEventListener('change',()=>{$('resultSubjectId').value=$('resultSubjectName').value;});['scoreAttendance','scoreTest','scoreExam'].forEach(id=>$(id).addEventListener('input',updateResultCalculations));
$('onlineResultForm').addEventListener('submit',async e=>{e.preventDefault();try{const d=await request(API+'?action=save_result',{method:'POST',body:JSON.stringify({student_id:$('resultStudentId').value,subject_id:$('resultSubjectId').value,academic_session:$('resultSession').value.trim(),term:$('resultTerm').value,attendance_score:$('scoreAttendance').value,test_score:$('scoreTest').value,exam_score:$('scoreExam').value,teacher_remark:'',director_remark:'Mashallah, Barakallahu fi'})});message(d.message);await loadResults();}catch(err){message(err.message,true);}});
const originalReportDocumentTitle=document.title;
function onlineReportPdfTitle(student,session,term){
    const fullName=[student?.first_name,student?.middle_name,student?.last_name].filter(Boolean).join(' ').trim()||'Student';
    const clean=value=>String(value||'').replace(/[\\:*?"<>|]/g,' ').replace(/\//g,'-').replace(/\s+/g,' ').trim();
    return 'Online Learning - '+clean(fullName)+' - '+clean(session)+' - '+clean(term)+' Result';
}
async function printResult(studentId) {
    const rows = state.results.filter(item => String(item.student_id) === String(studentId));
    if (!rows.length) return;
    const student = rows[0];
    const level = state.levels.find(item => String(item.id) === String($("resultLevel").value));
    try {
        $("onlineReport").innerHTML = window.MarkazOnlineClassReport.renderStaff({
            student,
            level,
            rows,
            term: $("resultTerm").value,
            session: $("resultSession").value,
            signatures: {
                class_teacher_signature_image: state.footer.class_teacher_signature_image,
                class_teacher_signature: state.footer.class_teacher_signature,
                director_signature_image: state.footer.director_signature_image,
                director_signature: state.footer.director_signature,
                result_signature_date: state.footer.result_signature_date
            }
        });
        $("onlineReport").classList.remove("online-hidden");
        await waitForReportImages($("onlineReport"));
        document.title=onlineReportPdfTitle(student,$("resultSession").value,$("resultTerm").value);
        window.print();
    } catch (error) {
        document.title=originalReportDocumentTitle;
        message(error.message || "Unable to prepare this report for printing.", true);
    }
}
function tutorComment(score){if(score>=80)return'Mashallah! Your dedication and excellent effort are truly commendable. May Allah increase you in beneficial knowledge.';if(score>=70)return'Well done. Your steady effort is showing beautiful progress. Keep revising and moving forward.';if(score>=50)return'You are making promising progress. Continue with regular revision and confidence; every step matters.';if(score>=40)return'You have made a beginning. With patient practice and consistent revision, you can make stronger progress.';return'Please do not be discouraged. Learning is a journey; take it one step at a time and keep trying.';}
function directorComment(score){if(score>=80)return'Excellent achievement. May Allah preserve your knowledge and grant you continued success.';if(score>=70)return'A very good effort. We encourage you to maintain this consistency and continue striving.';if(score>=50)return'Your progress is encouraging. More regular revision will help you reach the next level.';if(score>=30)return'We appreciate your effort. With support, patience and consistency, further improvement is within reach.';return'Every learner deserves encouragement. Let us continue supporting your learning journey with patience and care.';}
window.addEventListener('afterprint',()=>{$('onlineReport').classList.add('online-hidden');document.title=originalReportDocumentTitle;});
loadWorkspaceGreeting();
bootstrap();
})();
