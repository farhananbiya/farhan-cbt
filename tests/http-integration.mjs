// End-to-end API checks against the disposable CI server and fixture data.
import assert from 'node:assert/strict';
import fs from 'node:fs';
const fixture=JSON.parse(fs.readFileSync('/tmp/cbt-fixture.json','utf8'));
const base='http://127.0.0.1:8000';
class Client {
  cookies=new Map(); csrf='';
  async call(method,path,data,status=200){
    const headers={Accept:'application/json',Cookie:[...this.cookies].map(([k,v])=>k+'='+v).join('; ')};
    if(method!=='GET'){headers['Content-Type']='application/json';if(this.csrf)headers['X-CSRF-TOKEN']=this.csrf;}
    const r=await fetch(base+path,{method,headers,...(data===undefined?{}:{body:JSON.stringify(data)})});
    for(const s of r.headers.getSetCookie()){const [pair]=s.split(';');const i=pair.indexOf('=');this.cookies.set(pair.slice(0,i),pair.slice(i+1));}
    const body=await r.text();
    assert.equal(r.status,status,method+' '+path+' '+body.slice(0,400));
    if(path==='/'){this.csrf=body.match(/name="csrf-token" content="([^"]+)"/)?.[1]??'';assert.ok(this.csrf);return body;}
    const j=JSON.parse(body);if(j.csrf)this.csrf=j.csrf;return j;
  }
  async login(username){await this.call('GET','/');return this.call('POST','/api/login',{username,password:'CI-test-only-123!',device_id:'ci-'+username});}
}
const a=new Client(),t=new Client(),s=new Client(),other=new Client(),anon=new Client();
await anon.call('GET','/api/monitor',undefined,401);
await anon.call('POST','/api/login',{username:'ci_student',password:'CI-test-only-123!'},419);
assert.equal((await a.login('ci_admin')).role,'admin');
assert.equal((await t.login('ci_teacher')).role,'teacher');
assert.equal((await s.login('ci_student')).role,'student');
await other.login('ci_second');
console.log('PASS three roles, authentication and CSRF');
await s.call('GET','/api/master',undefined,403);
await t.call('POST','/api/numbers',{year:2026},403);
const exams=await a.call('GET','/api/exams');
const token=exams.find(e=>Number(e.id)===Number(fixture.exam)).token;
const studentExams=await s.call('GET','/api/exams');
assert.ok(studentExams.every(e=>!('token' in e)&&!('token_secret' in e)));
await s.call('POST','/api/exams/'+fixture.exam+'/verify',{token:'INVALID'},422);
await s.call('POST','/api/exams/'+fixture.exam+'/verify',{token});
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
