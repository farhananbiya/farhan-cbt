import { PGlite } from '@electric-sql/pglite';
import fs from 'node:fs';
import assert from 'node:assert/strict';
const db = new PGlite();
await db.exec(fs.readFileSync('database/cbt.sql','utf8'));
let n=0;
async function check(name,fn){await fn();console.log('PASS',name);n++}
async function rejects(sql){await assert.rejects(db.exec(sql))}
await check('17 tabel dan 5 jurusan',async()=>{assert.equal((await db.query("select count(*)::int n from information_schema.tables where table_schema='public'")).rows[0].n,17);assert.equal((await db.query('select count(*)::int n from departments')).rows[0].n,5)});
await check('kode jurusan unik',()=>rejects("insert into departments(name,code) values('X','A')"));
await check('role tidak sah ditolak',()=>rejects("insert into users(username,password,name,role) values('bad','hash','Bad','root')"));
await check('relasi kelas-jurusan valid',()=>rejects("insert into classes(name,grade,department_id) values('X',10,999999)"));
await check('seed data dan jadwal valid',async()=>{await db.exec("insert into users(id,username,password,name,role) values(1,'teacher','fake','Guru','teacher'),(2,'student','fake','Siswa','student');insert into classes(id,name,grade,department_id) values(1,'X1',10,1);insert into students(user_id,nis,class_id) values(2,'0001',1);insert into subjects(id,name) values(1,'Matematika');insert into banks(id,owner_id,subject_id,title,duration_minutes,kkm) values(1,1,1,'Ujian',60,75);insert into exams(id,bank_id,title,session_name,starts_at,ends_at,token_secret) values(1,1,'Ujian','Sesi 1',now(),now()+interval '2 hours','fake');insert into exam_students values(1,2);insert into attempts(id,exam_id,student_id,started_at,duration_deadline,deadline) values(1,1,2,now(),now()+interval '60 minutes',now()+interval '60 minutes')")});
await check('jadwal terbalik ditolak',()=>rejects("insert into exams(bank_id,title,session_name,starts_at,ends_at,token_secret) values(1,'Invalid','Sesi',now(),now()-interval '1 minute','fake')"));
await check('attempt ganda dicegah',()=>rejects("insert into attempts(exam_id,student_id,started_at,duration_deadline,deadline) values(1,2,now(),now()+interval '1 hour',now()+interval '1 hour')"));
await check('KKM di luar batas ditolak',()=>rejects("insert into banks(owner_id,subject_id,title,duration_minutes,kkm) values(1,1,'Invalid',60,105)"));
await check('nomor peserta unik',async()=>{await db.exec("update students set participant_number='2026-A-X1-0001' where user_id=2;insert into users(id,username,password,name,role) values(3,'student2','fake','Siswa2','student')");await rejects("insert into students(user_id,nis,class_id,participant_number) values(3,'0002',1,'2026-A-X1-0001')")});
console.log(n+' checks passed');await db.close();
