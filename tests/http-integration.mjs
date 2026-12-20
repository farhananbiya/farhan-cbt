// End-to-end API checks against the disposable CI server and fixture data.
import assert from 'node:assert/strict';
import fs from 'node:fs';
const fixture=JSON.parse(fs.readFileSync('/tmp/cbt-fixture.json','utf8'));
const base='http://127.0.0.1:8000';
class Client {
  cookies=new Map(); csrf='';
  async call(method,path,data,status=200){
    const headers={Accept:'application/json',Cookie:[...this.cookies].map(([k,v])=>k+'='+v).join('; ')};
    if(method!=='GET'){if(!(data instanceof FormData))headers['Content-Type']='application/json';if(this.csrf)headers['X-CSRF-TOKEN']=this.csrf;}
    const r=await fetch(base+path,{method,headers,...(data===undefined?{}:{body:data instanceof FormData?data:JSON.stringify(data)})});
    for(const s of r.headers.getSetCookie()){const [pair]=s.split(';');const i=pair.indexOf('=');this.cookies.set(pair.slice(0,i),pair.slice(i+1));}
    const body=await r.text();
    if(Array.isArray(status))assert.ok(status.includes(r.status),method+' '+path+' '+body.slice(0,400));
    else assert.equal(r.status,status,method+' '+path+' '+body.slice(0,400));
    if(path==='/'){this.csrf=body.match(/name="csrf-token" content="([^"]+)"/)?.[1]??'';assert.ok(this.csrf);return body;}
    const j=JSON.parse(body);if(j.csrf)this.csrf=j.csrf;return j;
  }
  async login(username){await this.call('GET','/');return this.call('POST','/api/login',{username,password:'CI-test-only-123!',device_id:'ci-'+username});}
}
// Obtain the live rotating token immediately before verification. A retry is
// allowed only if the server actually rotated the token between requests.
async function verifyLiveToken(admin,student,examId){
  const readToken=async()=>{const exam=(await admin.call('GET','/api/exams')).find(e=>String(e.id)===String(examId));assert.ok(exam?.token);return exam.token;};
  const url='/api/exams/'+examId+'/verify';
  const token=await readToken();
  const response=await student.call('POST',url,{token},[200,422]);
  if(response.message==='Token tidak valid.'){
    const refreshed=await readToken();
    assert.notEqual(refreshed,token,'Token rejected without rotation');
    await student.call('POST',url,{token:refreshed});
  }else{
    assert.ok(response.subject && response.session,'Valid token verification failed: '+JSON.stringify(response));
  }
}
const a=new Client(),t=new Client(),s=new Client(),other=new Client(),anon=new Client();
await anon.call('GET','/api/monitor',undefined,401);
await anon.call('POST','/api/login',{username:'ci_student',password:'CI-test-only-123!'},419);
assert.equal((await a.login('ci_admin')).role,'admin');
assert.equal((await t.login('ci_teacher')).role,'teacher');
assert.equal((await s.login('ci_student')).role,'student');
await other.login('ci_second');
console.log('PASS three roles, authentication and CSRF');
const master=await a.call('GET','/api/master');
assert.ok(master.departments.length>=5);
assert.ok((await t.call('GET','/api/master')).students.length>=2);
await t.call('POST','/api/master',{type:'rooms',name:'Forbidden'},403);
await a.call('POST','/api/master',{type:'rooms',name:'CI Room'});
await a.call('POST','/api/master',{type:'subjects',name:'CI Bahasa'});
const updated=await a.call('GET','/api/master');
assert.ok(updated.rooms.some(r=>r.name==='CI Room'));
const newSubject=updated.subjects.find(x=>x.name==='CI Bahasa').id;
await a.call('POST','/api/users',{name:'CI Additional',username:'ci_additional',password:'CI-test-only-123!',role:'student',nis:'CI-extra',class_id:fixture.class});
await a.call('POST','/api/numbers',{year:2026});
const students=(await a.call('GET','/api/master')).students;
assert.equal(new Set(students.map(x=>x.participant_number)).size,students.length);
assert.ok(students.every(x=>/^2026-[A-Z0-9]+-.+-[0-9]{4}$/.test(x.participant_number)));
const newBank=await t.call('POST','/api/banks',{title:'CI new bank',subject_id:newSubject,duration_minutes:60,kkm:70,submit_mode:'last10',remedial_score:'highest',shuffle_questions:false});
await t.call('POST','/api/banks/'+newBank.id+'/questions',{kind:'single',prompt:'Test prompt',options:['a','b'],correct:[9],weight:1},422);
await t.call('POST','/api/banks/'+newBank.id+'/questions',{kind:'single',prompt:'Test prompt',options:['a','b'],correct:[0],weight:1});
assert.equal((await t.call('GET','/api/banks/'+newBank.id+'/questions')).length,1);
const future={bank_id:newBank.id,title:'CI scheduled',session_name:'CI future',starts_at:new Date(Date.now()+3600000).toISOString(),ends_at:new Date(Date.now()+7200000).toISOString(),kind:'regular',students:[students.find(x=>x.username==='ci_additional').user_id]};
await t.call('POST','/api/exams',future,403);
await a.call('POST','/api/exams',future);
await t.call('POST','/api/banks/'+newBank.id+'/questions',{kind:'single',prompt:'Locked bank',options:['a','b'],correct:[0],weight:1},422);
assert.ok((await a.call('GET','/api/dashboard')).counts.length);
assert.ok(Array.isArray((await a.call('GET','/api/logs')).data));
console.log('PASS master data, accounts, participant numbers, banks, question validation, scheduling and dashboard');
await s.call('GET','/api/master',undefined,403);
await t.call('POST','/api/numbers',{year:2026},403);
const studentExams=await s.call('GET','/api/exams');
assert.ok(studentExams.every(e=>!('token' in e)&&!('token_secret' in e)));
assert.equal((await s.call('POST','/api/exams/'+fixture.exam+'/verify',{token:'INVALID'},422)).message,'Token tidak valid.');
await verifyLiveToken(a,s,fixture.exam);
const {id}=await s.call('POST','/api/exams/'+fixture.exam+'/start',{});
assert.equal(String((await s.call('POST','/api/exams/'+fixture.exam+'/start',{})).id),String(id));
const attempt=await s.call('GET','/api/attempts/'+id);
const q=attempt.questions[0];
assert.ok(!('correct' in q));
await other.call('GET','/api/attempts/'+id,undefined,404);
await t.call('POST','/api/attempts/'+id+'/control',{action:'force_submit',reason:'CI test'},403);
console.log('PASS token and idempotent start, question key isolation, access restrictions');
const path='/api/attempts/'+id;
await s.call('POST',path+'/save',{answers:[{id:q.id,answer:[0],revision:2,doubt:false}]});
await s.call('POST',path+'/save',{answers:[{id:q.id,answer:[1],revision:1,doubt:true}]});
const q2=(await s.call('GET',path)).questions[0];assert.equal(Number(q2.revision),2);assert.deepEqual(typeof q2.answer==='string'?JSON.parse(q2.answer):q2.answer,[0]);
const monitor=await t.call('GET','/api/monitor?exam_id='+fixture.exam);assert.ok(monitor.data.some(x=>String(x.attempt_id)===String(id)&&Number(x.answered)===1));
console.log('PASS autosave stale revision and monitoring');
assert.equal((await s.call('POST',path+'/submit',{answers:[]})).status,'submitted');
assert.equal((await s.call('POST',path+'/submit',{answers:[]})).status,'submitted');
const result=(await t.call('GET','/api/results')).find(x=>String(x.id)===String(id));assert.equal(Number(result.score),100);
assert.ok(!(await s.call('GET','/api/results')).some(x=>String(x.id)===String(id)));
await t.call('POST',path+'/publish',{});
assert.ok((await s.call('GET','/api/results')).some(x=>String(x.id)===String(id)));
const replacement=new Client();await replacement.login('ci_student');
await s.call('GET','/api/me',undefined,401);
console.log('PASS submit, scoring, publication and single active session');

// Import realistic, synthetic Office fixtures through the actual upload API.
async function upload(client,type,filename,preview,bankId){
 const data=new FormData();data.append('type',type);data.append('preview',preview?'1':'0');
 if(bankId)data.append('bank_id',String(bankId));
 data.append('file',new Blob([fs.readFileSync('tests/fixtures/'+filename)]),filename);
 return client.call('POST','/api/import',data);
}
await a.call('POST','/api/master',{type:'rooms',name:'CI Room 2'});
assert.equal((await upload(a,'students','siswa.xlsx',true)).valid,5);
assert.equal((await upload(a,'students','siswa.xlsx',false)).imported,5);
assert.equal((await upload(a,'teachers','guru.xlsx',false)).imported,1);
assert.equal((await upload(a,'students','siswa.xlsx',true)).errors.length,5);
const g=new Client();await g.login('sim_guru');
const simBank=await g.call('POST','/api/banks',{title:'Simulasi Matematika',subject_id:newSubject,duration_minutes:30,kkm:75,submit_mode:'free',remedial_score:'highest',shuffle_questions:true});
assert.equal((await upload(g,'questions','soal.xlsx',true,simBank.id)).valid,2);
assert.equal((await upload(g,'questions','soal.xlsx',false,simBank.id)).imported,2);
assert.equal((await upload(g,'questions','soal.docx',false,simBank.id)).imported,2);
await a.call('POST','/api/numbers',{year:2026});
const selection=(await a.call('GET','/api/master')).students.filter(x=>x.username?.startsWith('sim_'));
assert.equal(selection.length,5);
assert.equal(new Set(selection.map(x=>x.room_id)).size,2);
const start=Date.now()+15000, end=Date.now()+120000;
const ids=[];
for(let k=0;k<2;k++){
 const c=selection.slice(k?3:0,k?5:3);
 const e=await a.call('POST','/api/exams',{bank_id:simBank.id,title:'Simulasi Matematika '+(k+1),session_name:'Sesi '+(k+1),starts_at:new Date(start+k*1000).toISOString(),ends_at:new Date(end+k*1000).toISOString(),kind:'simulation',students:c.map(x=>x.user_id)});
 ids.push({id:e.id,students:c});
}
console.log('PASS Excel siswa/guru, Excel/Word bank soal, duplicate preview, dua ruang, dua sesi');
await new Promise(r=>setTimeout(r, Math.max(0,start+1500-Date.now())));
await a.call('POST','/api/master',{type:'settings',lock_threshold:1});
for(let group of ids){
 for(const st of group.students){
  const c=new Client();await c.login(st.username);
  await verifyLiveToken(a,c,group.id);
  const {id:attemptId}=await c.call('POST','/api/exams/'+group.id+'/start',{});
  const path='/api/attempts/'+attemptId;
  const att=await c.call('GET',path);
  assert.equal(att.questions.length,4);
  if(st.username==='sim_1'){
   assert.equal((await c.call('POST',path+'/event',{event:'tab_hidden'})).status,'locked');
   await c.call('POST',path+'/save',{answers:[]},409);
   await a.call('POST',path+'/control',{action:'unlock',reason:'Simulasi izin pengawas'});
  }
  const payload=att.questions.map(q=>({id:q.id,revision:1,doubt:false,answer:q.kind==='essay'?'sisi kali sisi':q.kind==='multiple'?[0,2]:[0]}));
  await c.call('POST',path+'/save',{answers:payload});
  assert.equal((await c.call('POST',path+'/submit',{answers:[]})).status,'submitted');
  const essay=att.questions.find(q=>q.kind==='essay');
  await g.call('POST',path+'/grade',{question_id:essay.id,awarded:1});
  await g.call('POST',path+'/publish',{});
  assert.ok((await c.call('GET','/api/results')).some(x=>String(x.id)===String(attemptId)&&Number(x.score)===100));
 }
}
console.log('PASS lima siswa selesai, soal campuran, lock/unlock, autosave, koreksi dan hasil');
