<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Carbon\Carbon;
class CbtController {
 /** Validasi sesi aktif dan pembatasan peran di server; jangan mengandalkan UI. */
 private function who(Request $r,array $roles=[]){
  $u=DB::table('users')->where('id',$r->session()->get('uid'))->first();
  abort_unless($u && $u->active && hash_equals((string)$u->session_key,(string)$r->session()->get('session_key')) && $r->session()->has('session_key'),401,'Silakan login kembali.');
  abort_if($roles && !in_array($u->role,$roles,true),403,'Akses ditolak.');return $u;
 }
 /** Simpan metadata audit; bukan bukti tunggal kecurangan. */
 private function audit(Request $r,$uid,$event,$attempt=null,$details=[]){
  DB::table('activity_logs')->insert(['user_id'=>$uid,'attempt_id'=>$attempt,'event'=>$event,'ip'=>$r->ip(),'device_id'=>substr((string)$r->input('device_id',$r->session()->get('device_id','')),0,200),'user_agent'=>substr((string)$r->userAgent(),0,1000),'details'=>json_encode($details)]);
 }
 /** Rotasi session key untuk membatalkan sesi perangkat terdahulu. */
 public function login(Request $r){
  $v=$r->validate(['username'=>'required|string|max:100','password'=>'required|string|max:100','device_id'=>'nullable|string|max:200','device'=>'nullable|array']);
  $u=DB::table('users')->where('username',$v['username'])->first();
  abort_unless($u && $u->active && Hash::check($v['password'],$u->password),422,'Username atau password salah.');
  $key=Str::random(64);DB::table('users')->where('id',$u->id)->update(['session_key'=>$key]);
  $r->session()->regenerate();$r->session()->put(['uid'=>$u->id,'session_key'=>$key,'device_id'=>$v['device_id']??'']);
  $this->audit($r,$u->id,'login',null,$v['device']??[]);
  return ['id'=>$u->id,'name'=>$u->name,'role'=>$u->role,'csrf'=>csrf_token()];
 }
 public function me(Request $r){$u=$this->who($r);return ['id'=>$u->id,'name'=>$u->name,'role'=>$u->role,'csrf'=>csrf_token()];}
 public function logout(Request $r){$u=$this->who($r);$this->audit($r,$u->id,'logout');DB::table('users')->where('id',$u->id)->where('session_key',$u->session_key)->update(['session_key'=>null]);$r->session()->invalidate();$r->session()->regenerateToken();return ['csrf'=>csrf_token()];}
 public function master(Request $r){$this->who($r,['admin','teacher']);return ['settings'=>DB::table('school_settings')->first(),'departments'=>DB::table('departments')->orderBy('name')->get(),'classes'=>DB::table('classes')->orderBy('grade')->orderBy('name')->get(),'rooms'=>DB::table('rooms')->orderBy('name')->get(),'subjects'=>DB::table('subjects')->orderBy('name')->get(),'students'=>DB::table('students as s')->join('users as u','u.id','s.user_id')->join('classes as c','c.id','s.class_id')->select('s.*','u.name','u.username','c.name as class_name')->orderBy('u.name')->get()];}
 /** Tolak perubahan di server jika ujian terkunci atau deadline efektif sudah lewat. */
 public function saveMaster(Request $r){
  $u=$this->who($r,['admin']);$v=$r->validate(['type'=>'required|in:departments,classes,rooms,subjects,settings','name'=>'nullable|string|max:120','code'=>'nullable|string|max:12','grade'=>'nullable|integer|min:1|max:12','department_id'=>'nullable|exists:departments,id','school_name'=>'nullable|string|max:120','token_minutes'=>'nullable|integer|min:1|max:120','lock_threshold'=>'nullable|integer|min:1|max:100','id'=>'nullable|integer']);
  if($v['type']==='settings'){DB::table('school_settings')->where('id',1)->update(array_intersect_key($v,array_flip(['school_name','token_minutes','lock_threshold'])));return ['ok'=>true];}
  abort_unless(!empty($v['name']),422,'Nama wajib diisi.');$data=['name'=>$v['name']];
  if($v['type']==='departments'){$data['code']=strtoupper($v['code']??'');abort_unless(preg_match('/^[A-Z0-9]+$/',$data['code']),422,'Kode tidak valid.');}
  if($v['type']==='classes'){abort_unless(isset($v['grade'],$v['department_id']),422,'Tingkat dan jurusan wajib.');$data+=['grade'=>$v['grade'],'department_id'=>$v['department_id']];}
  if(!empty($v['id'])) DB::table($v['type'])->where('id',$v['id'])->update($data);else DB::table($v['type'])->insert($data);
  $this->audit($r,$u->id,'master_saved',null,['type'=>$v['type']]);return ['ok'=>true];
 }
 public function createUser(Request $r){
  $u=$this->who($r,['admin']);$v=$r->validate(['name'=>'required|string|max:120','username'=>'required|string|max:100|unique:users,username','password'=>'required|string|min:10|max:72','role'=>'required|in:teacher,student','nis'=>'required_if:role,student|nullable|string|unique:students,nis','class_id'=>'required_if:role,student|nullable|exists:classes,id','room_id'=>'nullable|exists:rooms,id']);
  DB::transaction(function()use($v){$id=DB::table('users')->insertGetId(['name'=>$v['name'],'username'=>$v['username'],'password'=>Hash::make($v['password']),'role'=>$v['role']]);if($v['role']==='student')DB::table('students')->insert(['user_id'=>$id,'nis'=>$v['nis'],'class_id'=>$v['class_id'],'room_id'=>$v['room_id']??null]);});
  $this->audit($r,$u->id,'user_created');return ['ok'=>true];
 }

 /** Validate the complete Office template before committing; preview never writes. */
 public function importOffice(Request $r){
  $u=$this->who($r,['admin','teacher']);$v=$r->validate(['type'=>'required|in:students,teachers,questions','file'=>'required|file|max:2048','preview'=>'nullable|boolean','bank_id'=>'nullable|integer']);
  $type=$v['type'];$file=$r->file('file');$format=strtolower($file->getClientOriginalExtension());
  abort_unless(in_array($format,$type==='questions'?['xlsx','docx']:['xlsx'],true),422,'Format tidak didukung.');
  if($type==='questions'){$b=$this->bank($v['bank_id']??0,$u);abort_if(DB::table('exams')->where('bank_id',$b->id)->exists(),422,'Bank sudah dijadwalkan.');}else abort_unless($u->role==='admin',403);
  $rows=\App\Services\OfficeTable::read($file->getRealPath(),$format);
  $data=[];$errors=[];$seen=[];$seenNis=[];
  foreach($rows as $i=>$row){
   try{
    if($type==='questions'){
     $kind=$row['kind']??'';$prompt=$row['prompt']??'';$options=explode('|',$row['options']??'');$correct=explode('|',$row['correct']??'');$weight=$row['weight']??'';
     abort_unless(in_array($kind,['single','multiple','truefalse','essay','short'])&&strlen($prompt)>0&&mb_strlen($prompt)<=20000&&is_numeric($weight)&&$weight>0&&$weight<=1000,422,'Jenis, soal atau bobot tidak valid.');
     if(in_array($kind,['essay','short'])){$options=[];$correct=null;}else{
      abort_unless(count($options)>=2&&count($options)<=10&&!in_array('',$options,true)&&count(array_filter($options,fn($x)=>mb_strlen($x)>2000))===0&&count(array_filter($correct,fn($x)=>!ctype_digit($x)||(int)$x>=count($options)))===0,422,'Opsi/kunci tidak valid.');
      $correct=array_values(array_unique(array_map('intval',$correct)));abort_unless($kind==='multiple'||count($correct)===1,422,'Kunci tunggal diperlukan.');
     }$data[]=['kind'=>$kind,'prompt'=>$prompt,'options'=>json_encode($options),'correct'=>json_encode($correct),'weight'=>$weight];
    }else{
     $name=$row['name']??'';$username=$row['username']??'';$password=$row['password']??'';
     abort_unless($name!==''&&mb_strlen($name)<=120&&preg_match('/^[A-Za-z0-9_.-]{1,100}$/',$username)&&strlen($password)>=10&&strlen($password)<=72,422,'Nama, username atau password tidak valid.');
     abort_if(isset($seen[$username])||DB::table('users')->where('username',$username)->exists(),422,'Username sudah digunakan.');$seen[$username]=true;
     $entry=['name'=>$name,'username'=>$username,'password'=>$password,'role'=>$type==='students'?'student':'teacher'];
     if($type==='students'){
      $nis=$row['nis']??'';$class=DB::table('classes')->where('name',$row['class']??'')->get();$room=DB::table('rooms')->where('name',$row['room']??'')->first();
      abort_unless($nis!==''&&mb_strlen($nis)<=60&&$class->count()===1&&$room,422,'NIS, kelas atau ruang tidak valid/ambigu.');
      abort_if(isset($seenNis[$nis])||DB::table('students')->where('nis',$nis)->exists(),422,'NIS sudah digunakan.');$seenNis[$nis]=true;
      $entry+=['nis'=>$nis,'class_id'=>$class->first()->id,'room_id'=>$room->id];
     }$data[]=$entry;
    }
   }catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$errors[]=['row'=>$i+2,'message'=>$e->getMessage()];}
  }
  if(!empty($v['preview']))return ['valid'=>count($data),'errors'=>$errors,'rows'=>array_map(fn($x)=>array_diff_key($x,['password'=>true,'correct'=>true]),array_slice($data,0,20))];
  abort_if(count($errors)>0,422,'Impor dibatalkan; perbaiki baris yang tidak valid melalui pratinjau.');
  DB::transaction(function()use($data,$type,$v){
   if($type==='questions'){
    DB::table('banks')->where('id',$v['bank_id'])->lockForUpdate()->first();abort_if(DB::table('exams')->where('bank_id',$v['bank_id'])->exists(),422,'Bank sudah dijadwalkan.');
    $pos=(int)DB::table('questions')->where('bank_id',$v['bank_id'])->max('position');foreach($data as $q)DB::table('questions')->insert($q+['bank_id'=>$v['bank_id'],'position'=>++$pos]);
   }else foreach($data as $entry){$user=DB::table('users')->insertGetId(['name'=>$entry['name'],'username'=>$entry['username'],'role'=>$entry['role'],'password'=>Hash::make($entry['password'])]);if($type==='students')DB::table('students')->insert(['user_id'=>$user,'nis'=>$entry['nis'],'class_id'=>$entry['class_id'],'room_id'=>$entry['room_id']]);}
  });
  $this->audit($r,$u->id,'office_import',null,['type'=>$type,'count'=>count($data)]);return ['imported'=>count($data)];
 }
 /** Kunci tabel selama penomoran global agar nomor tidak bertabrakan. */
 public function numbers(Request $r){$u=$this->who($r,['admin']);$year=$r->validate(['year'=>'required|integer|min:2000|max:2100'])['year'];
  DB::transaction(function()use($year){DB::statement('LOCK TABLE students IN SHARE ROW EXCLUSIVE MODE');$n=0;foreach(DB::table('students')->whereNotNull('participant_number')->pluck('participant_number') as $num){if(str_starts_with($num,$year.'-'))$n=max($n,(int)substr($num,-4));}
  $ss=DB::table('students as s')->join('users as u','u.id','s.user_id')->join('classes as c','c.id','s.class_id')->join('departments as d','d.id','c.department_id')->whereNull('s.participant_number')->orderBy('c.grade')->orderBy('d.name')->orderBy('c.name')->orderBy('u.name')->orderBy('s.user_id')->select('s.user_id','c.name','d.code')->get();
  foreach($ss as $s){abort_if(++$n>9999,422,'Nomor melebihi 4 digit.');DB::table('students')->where('user_id',$s->user_id)->update(['participant_number'=>$year.'-'.$s->code.'-'.preg_replace('/\s+/','',strtoupper($s->name)).'-'.str_pad((string)$n,4,'0',STR_PAD_LEFT)]);}});return ['ok'=>true];}
 private function bank($id,$u){$b=DB::table('banks')->where('id',$id)->first();abort_unless($b,404);abort_if($u->role==='teacher'&&$b->owner_id!=$u->id,403);return $b;}
 public function banks(Request $r){$u=$this->who($r,['admin','teacher']);return DB::table('banks as b')->join('subjects as s','s.id','b.subject_id')->when($u->role==='teacher',fn($q)=>$q->where('b.owner_id',$u->id))->select('b.*','s.name as subject')->orderByDesc('b.id')->get();}
 public function createBank(Request $r){$u=$this->who($r,['admin','teacher']);$v=$r->validate(['title'=>'required|string|max:200','subject_id'=>'required|exists:subjects,id','duration_minutes'=>'required|integer|min:1|max:480','kkm'=>'required|numeric|min:0|max:100','submit_mode'=>'required|in:free,last10','remedial_score'=>'required|in:latest,highest,cap','shuffle_questions'=>'boolean']);return ['id'=>DB::table('banks')->insertGetId($v+['owner_id'=>$u->id])];}
 public function questions(Request $r,$id){$u=$this->who($r,['admin','teacher']);$this->bank($id,$u);return DB::table('questions')->where('bank_id',$id)->orderBy('position')->get();}
 public function createQuestion(Request $r,$id){$u=$this->who($r,['admin','teacher']);$this->bank($id,$u);abort_if(DB::table('exams')->where('bank_id',$id)->exists(),422,'Bank soal sudah dijadwalkan; buat bank baru untuk perubahan.');$v=$r->validate(['kind'=>'required|in:single,multiple,truefalse,essay,short','prompt'=>'required|string|max:20000','options'=>'present|array|max:10','options.*'=>'string|max:2000','correct'=>'nullable','weight'=>'required|numeric|min:0.01|max:1000']);if(in_array($v['kind'],['single','multiple','truefalse'])){abort_unless(count($v['options'])>=2,422,'Minimal dua opsi.');$c=$v['correct']??null;abort_unless(is_array($c)&&count($c)>0&&count(array_diff($c,array_keys($v['options'])))===0,422,'Kunci jawaban tidak valid.');if($v['kind']!=='multiple')abort_unless(count($c)===1,422,'Pilih satu kunci.');}
  $v['correct']=json_encode($v['correct']??null);$v['options']=json_encode($v['options']);return ['id'=>DB::table('questions')->insertGetId($v+['bank_id'=>$id,'position'=>DB::table('questions')->where('bank_id',$id)->count()+1])];}
 /** Token enam huruf dibentuk dari HMAC dan interval waktu; secret tidak dikirim ke siswa. */
 private function token($e){$m=(int)DB::table('school_settings')->where('id',1)->value('token_minutes');$h=hash_hmac('sha256',(string)floor(time()/($m*60)),$e->token_secret,true);$s='';for($i=0;$i<6;$i++)$s.=chr(65+ord($h[$i])%26);return $s;}
 private function exam($id){$e=DB::table('exams as e')->join('banks as b','b.id','e.bank_id')->join('subjects as s','s.id','b.subject_id')->where('e.id',$id)->select('e.*','b.duration_minutes','b.submit_mode','b.kkm','b.shuffle_questions','b.remedial_score','s.name as subject')->first();abort_unless($e,404);return $e;}
 public function exams(Request $r){$u=$this->who($r);$q=DB::table('exams as e')->join('banks as b','b.id','e.bank_id')->join('subjects as s','s.id','b.subject_id')->select('e.*','b.duration_minutes','b.kkm','b.submit_mode','s.name as subject');
 if($u->role==='student')$q->join('exam_students as es','es.exam_id','e.id')->where('es.student_id',$u->id)->leftJoin('attempts as a',fn($j)=>$j->on('a.exam_id','=','e.id')->on('a.student_id','=','es.student_id'))->addSelect('a.id as attempt_id','a.status as attempt_status');
 return $q->orderBy('e.starts_at')->get()->map(function($e)use($u){if($u->role!=='student')$e->token=$this->token($e);unset($e->token_secret);return $e;});}
 public function createExam(Request $r){$u=$this->who($r,['admin']);$v=$r->validate(['bank_id'=>'required|exists:banks,id','title'=>'required|string|max:200','session_name'=>'required|string|max:100','starts_at'=>'required|date|after:now','ends_at'=>'required|date|after:starts_at','kind'=>'required|in:regular,makeup,remedial,simulation','students'=>'required|array|min:1','students.*'=>'distinct|exists:students,user_id']);
  abort_unless(DB::table('questions')->where('bank_id',$v['bank_id'])->exists(),422,'Bank soal kosong.');
  $id=DB::transaction(function()use($v){$ss=$v['students'];unset($v['students']);foreach($ss as $sid){$past=DB::table('attempts as a')->join('exams as e','e.id','a.exam_id')->where('e.bank_id',$v['bank_id'])->where('a.student_id',$sid)->get();if($v['kind']==='remedial'){ $first=$past->first(fn($p)=>$p->status==='submitted'&&$p->score!==null&&(float)$p->score<(float)DB::table('banks')->where('id',$v['bank_id'])->value('kkm'));abort_unless($first&&!DB::table('exam_students as es')->join('exams as e','e.id','es.exam_id')->where('e.bank_id',$v['bank_id'])->where('e.kind','remedial')->where('es.student_id',$sid)->exists(),422,'Peserta tidak memenuhi syarat remedial.');}elseif($v['kind']!=='simulation')abort_if($past->isNotEmpty(),422,'Peserta telah mengikuti bank soal ini.');}
  $v['starts_at']=Carbon::parse($v['starts_at'])->toIso8601String();$v['ends_at']=Carbon::parse($v['ends_at'])->toIso8601String();$id=DB::table('exams')->insertGetId($v+['token_secret'=>Str::random(64)]);DB::table('exam_students')->insert(array_map(fn($s)=>['exam_id'=>$id,'student_id'=>$s],$ss));return $id;});return ['id'=>$id];}
 private function eligibility($e,$u){abort_unless(DB::table('exam_students')->where('exam_id',$e->id)->where('student_id',$u->id)->exists(),403);abort_unless(now()->gte(Carbon::parse($e->starts_at))&&now()->lt(Carbon::parse($e->ends_at)),422,'Di luar jadwal sesi.');}
 public function verify(Request $r,$id){$u=$this->who($r,['student']);$e=$this->exam($id);$this->eligibility($e,$u);abort_unless(hash_equals($this->token($e),strtoupper((string)$r->input('token'))),422,'Token tidak valid.');$r->session()->put('verified_exam_'.$id,time());return ['subject'=>$e->subject,'title'=>$e->title,'duration'=>$e->duration_minutes,'session'=>$e->session_name,'start'=>$e->starts_at,'end'=>$e->ends_at,'count'=>DB::table('questions')->where('bank_id',$e->bank_id)->count(),'submit_mode'=>$e->submit_mode];}
 /** Buat attempt dan snapshot soal sekali saja; deadline efektif adalah batas yang lebih awal. */
 public function start(Request $r,$id){$u=$this->who($r,['student']);$e=$this->exam($id);$this->eligibility($e,$u);abort_unless(time()-(int)$r->session()->get('verified_exam_'.$id,0)<300,422,'Validasi token kembali.');
  $aid=DB::transaction(function()use($u,$e,$r){DB::table('users')->where('id',$u->id)->lockForUpdate()->first();$a=DB::table('attempts')->where('exam_id',$e->id)->where('student_id',$u->id)->first();if($a)return $a->id;$now=now();$dur=$now->copy()->addMinutes($e->duration_minutes);$deadline=$dur->lt(Carbon::parse($e->ends_at))?$dur:Carbon::parse($e->ends_at);$id=DB::table('attempts')->insertGetId(['exam_id'=>$e->id,'student_id'=>$u->id,'started_at'=>$now,'duration_deadline'=>$dur,'deadline'=>$deadline,'last_seen'=>$now,'device_id'=>$r->session()->get('device_id')]);$qs=DB::table('questions')->where('bank_id',$e->bank_id)->orderBy('position')->get();if($e->shuffle_questions)$qs=$qs->shuffle();foreach($qs->values() as $i=>$q){DB::table('attempt_questions')->insert(['attempt_id'=>$id,'question_id'=>$q->id,'position'=>$i+1,'prompt'=>$q->prompt,'kind'=>$q->kind,'options'=>$q->options,'correct'=>$q->correct,'weight'=>$q->weight]);}return $id;});$this->audit($r,$u->id,'exam_start',$aid);return ['id'=>$aid];}
 /** Batasi siswa pada attempt sendiri; lock diperlukan pada operasi mutasi transaksi. */
 private function ownAttempt($id,$u,$lock=false){$q=DB::table('attempts')->where('id',$id);if($u->role==='student')$q->where('student_id',$u->id);if($lock)$q->lockForUpdate();$a=$q->first();abort_unless($a,404);return $a;}
 public function attempt(Request $r,$id){$u=$this->who($r,['student']);$a=$this->ownAttempt($id,$u);$e=$this->exam($a->exam_id);abort_if($a->status==='submitted',422,'Ujian telah selesai.');$qs=DB::table('attempt_questions as q')->leftJoin('answers as a','a.attempt_question_id','q.id')->where('q.attempt_id',$id)->select('q.id','q.position','q.prompt','q.kind','q.options','a.answer','a.doubt','a.revision')->orderBy('q.position')->get();return ['attempt'=>$a,'exam'=>['title'=>$e->title,'subject'=>$e->subject,'ends_at'=>$e->ends_at,'submit_mode'=>$e->submit_mode],'questions'=>$qs,'server_time'=>now()->toIso8601String()];}
 /** UPSERT berbasis revision agar retry lama tidak menimpa jawaban baru. */
 private function storeResponses($id,$items){foreach($items as $a){$qid=$a['id'];abort_unless(DB::table('attempt_questions')->where('attempt_id',$id)->where('id',$qid)->exists(),422,'Soal bukan milik ujian.');$rev=(int)($a['revision']??0);DB::statement('INSERT INTO answers(attempt_question_id,answer,doubt,revision,updated_at) VALUES (?,CAST(? AS jsonb),?,?,now()) ON CONFLICT(attempt_question_id) DO UPDATE SET answer=EXCLUDED.answer,doubt=EXCLUDED.doubt,revision=EXCLUDED.revision,updated_at=now() WHERE answers.revision < EXCLUDED.revision',[$qid,json_encode($a['answer']??null),($a['doubt']??false)?'true':'false',$rev]);}}
 public function save(Request $r,$id){$u=$this->who($r,['student']);$v=$r->validate(['answers'=>'present|array|max:200','answers.*.id'=>'required|integer','answers.*.revision'=>'required|integer|min:1','answers.*.doubt'=>'boolean','answers.*.answer'=>'nullable']);DB::transaction(function()use($u,$id,$v){$a=$this->ownAttempt($id,$u,true);abort_unless($a->status==='in_progress'&&now()->lt(Carbon::parse($a->deadline)),409,'Ujian terkunci atau waktu habis.');$this->storeResponses($id,$v['answers']);DB::table('attempts')->where('id',$id)->update(['last_seen'=>now()]);});return ['ok'=>true];}
 /** Normalisasi bobot ke skala 100; essay terisi menunggu penilaian manual. */
 private function score($id){
  $qs=DB::table('attempt_questions as q')->leftJoin('answers as a','a.attempt_question_id','q.id')->where('q.attempt_id',$id)->select('q.*','a.answer','a.awarded')->get();$full=0;$earned=0;$manual=false;
  foreach($qs as $q){$full+=(float)$q->weight;$ans=json_decode($q->answer??'null',true);$key=json_decode($q->correct,true);if(in_array($q->kind,['essay','short'])){if($q->awarded===null&&$ans!==null&&$ans!=='')$manual=true;else $earned+=(float)$q->awarded;}else{if(is_array($ans)&&is_array($key)){sort($ans);sort($key);if($ans===$key)$earned+=(float)$q->weight;}}}
  return $manual?null:round($full?100*$earned/$full:0,2);
 }
 private function finish($a){DB::table('attempts')->where('id',$a->id)->update(['status'=>'submitted','submitted_at'=>now(),'score'=>$this->score($a->id)]);}
 /** Idempoten setelah submit; paket offline terlambat dikarantina untuk peninjauan. */
 public function submit(Request $r,$id){$u=$this->who($r,['student']);$v=$r->validate(['answers'=>'present|array|max:200','answers.*.id'=>'required|integer','answers.*.revision'=>'required|integer|min:1','answers.*.doubt'=>'boolean','answers.*.answer'=>'nullable']);return DB::transaction(function()use($u,$id,$v){
  $a=$this->ownAttempt($id,$u,true);if(in_array($a->status,['submitted','pending_review']))return ['status'=>$a->status];$e=$this->exam($a->exam_id);$expired=now()->gte(Carbon::parse($a->deadline));
  abort_if(!$expired&&$a->status==='locked',409,'Ujian terkunci.');abort_if(!$expired&&$e->submit_mode==='last10'&&now()->lt(Carbon::parse($e->ends_at)->subMinutes(10)),422,'Submit manual belum tersedia.');
  if($expired&&count($v['answers'])){DB::table('offline_submissions')->insertOrIgnore(['attempt_id'=>$id,'payload'=>json_encode($v['answers'])]);DB::table('attempts')->where('id',$id)->update(['status'=>'pending_review','submitted_at'=>now()]);return ['status'=>'pending_review'];}
  if(!$expired)$this->storeResponses($id,$v['answers']);$this->finish($a);return ['status'=>'submitted'];});}
 public function event(Request $r,$id){$u=$this->who($r,['student']);$v=$r->validate(['event'=>'required|in:tab_hidden,fullscreen_exit','details'=>'nullable|array']);return DB::transaction(function()use($r,$u,$id,$v){$a=$this->ownAttempt($id,$u,true);if($a->status!=='in_progress')return ['status'=>$a->status];$this->audit($r,$u->id,$v['event'],$id,$v['details']??[]);$n=DB::table('activity_logs')->where('attempt_id',$id)->whereIn('event',['tab_hidden','fullscreen_exit'])->count();$threshold=DB::table('school_settings')->where('id',1)->value('lock_threshold');if($threshold!==null&&$n>=$threshold)DB::table('attempts')->where('id',$id)->update(['status'=>'locked']);return ['count'=>$n,'status'=>($threshold!==null&&$n>=$threshold)?'locked':'in_progress'];});}
 /** Hanya administrator; alasan tindakan wajib dicatat dalam audit log. */
 public function control(Request $r,$id){$u=$this->who($r,['admin']);$v=$r->validate(['action'=>'required|in:unlock,logout,force_submit,accept_offline,reject_offline','reason'=>'required|string|min:3|max:500']);DB::transaction(function()use($r,$u,$id,$v){$a=$this->ownAttempt($id,$u,true);if($v['action']==='unlock'){abort_unless($a->status==='locked'&&now()->lt(Carbon::parse($a->deadline)),422);DB::table('attempts')->where('id',$id)->update(['status'=>'in_progress']);}
  elseif($v['action']==='logout')DB::table('users')->where('id',$a->student_id)->update(['session_key'=>null]);
  elseif($v['action']==='force_submit'){abort_unless(in_array($a->status,['in_progress','locked']),422);$this->finish($a);}
  else{abort_unless($a->status==='pending_review',422);$o=DB::table('offline_submissions')->where('attempt_id',$id)->first();if($v['action']==='accept_offline')$this->storeResponses($id,json_decode($o->payload,true));DB::table('offline_submissions')->where('attempt_id',$id)->update(['resolution'=>$v['action']]);$this->finish($a);}
  $this->audit($r,$u->id,'admin_'.$v['action'],$id,['reason'=>$v['reason']]);});return ['ok'=>true];}
 /** Data monitoring berbasis database; paginasi untuk mengurangi beban. */
 public function monitor(Request $r){$this->who($r,['admin','teacher']);return DB::table('exam_students as es')->join('exams as e','e.id','es.exam_id')->join('students as s','s.user_id','es.student_id')->join('users as u','u.id','s.user_id')->join('classes as c','c.id','s.class_id')->leftJoin('attempts as a',fn($j)=>$j->on('a.exam_id','=','e.id')->on('a.student_id','=','s.user_id'))->when($r->filled('exam_id'),fn($q)=>$q->where('e.id',$r->input('exam_id')))->when($r->filled('class_id'),fn($q)=>$q->where('c.id',$r->input('class_id')))->when($r->filled('q'),fn($q)=>$q->where(fn($x)=>$x->where('u.name','ilike','%'.$r->input('q').'%')->orWhere('s.nis','ilike','%'.$r->input('q').'%')->orWhere('c.name','ilike','%'.$r->input('q').'%')))->selectRaw("e.id as exam_id,e.title,u.name,s.nis,c.name as class_name,a.id as attempt_id,coalesce(a.status,'not_started') as status,a.last_seen,a.device_id,a.duration_deadline,a.deadline,(select count(*) from attempt_questions aq where aq.attempt_id=a.id) as total,(select count(*) from attempt_questions aq join answers an on an.attempt_question_id=aq.id where aq.attempt_id=a.id and an.answer <> 'null'::jsonb) as answered,(select count(*) from attempt_questions aq join answers an on an.attempt_question_id=aq.id where aq.attempt_id=a.id and an.doubt) as doubt")->orderBy('u.name')->paginate(50);}
 /** Agregasi status dari database dan cache singkat untuk mengurangi query berulang. */
 public function dashboard(Request $r){$u=$this->who($r);if($u->role==='student')return ['role'=>'student'];$key='dash:'.$r->input('exam_id','all');return Cache::remember($key,5,function()use($r){$base=DB::table('exam_students as es')->leftJoin('attempts as a',fn($j)=>$j->on('a.exam_id','=','es.exam_id')->on('a.student_id','=','es.student_id'))->when($r->filled('exam_id'),fn($q)=>$q->where('es.exam_id',$r->input('exam_id')));$counts=(clone $base)->selectRaw("coalesce(a.status,'not_started') as status,count(*) as total")->groupByRaw("coalesce(a.status,'not_started')")->get();$events=DB::table('activity_logs')->whereIn('event',['tab_hidden','fullscreen_exit'])->selectRaw('event,count(*) as total')->groupBy('event')->get();return ['counts'=>$counts,'events'=>$events,'banks'=>DB::table('banks')->count(),'exams'=>DB::table('exams')->count()];});}
 public function logs(Request $r){$u=$this->who($r,['admin','teacher']);return DB::table('activity_logs as l')->leftJoin('users as u','u.id','l.user_id')->when($u->role==='teacher',fn($q)=>$q->where('u.role','student'))->select('l.*','u.name','u.role')->orderByDesc('l.id')->paginate(50);}
 public function results(Request $r){$u=$this->who($r);$q=DB::table('attempts as a')->join('exams as e','e.id','a.exam_id')->join('banks as b','b.id','e.bank_id')->join('users as u','u.id','a.student_id')->where('a.status','submitted')->select('a.id','a.score','a.published','a.submitted_at','e.title','e.kind','b.kkm','u.name');if($u->role==='student')$q->where('a.student_id',$u->id)->where('a.published',true);if($u->role==='teacher')$q->where('b.owner_id',$u->id);return $q->orderByDesc('a.id')->get();}
 /** Batasi penilaian guru pada bank miliknya; nilai tidak boleh melebihi bobot soal. */
 public function grade(Request $r,$id){$u=$this->who($r,['admin','teacher']);$a=$this->ownAttempt($id,$u);$e=$this->exam($a->exam_id);$this->bank($e->bank_id,$u);abort_unless($a->status==='submitted',422);$v=$r->validate(['question_id'=>'required|integer','awarded'=>'required|numeric|min:0']);$q=DB::table('attempt_questions')->where('attempt_id',$id)->where('id',$v['question_id'])->first();abort_unless($q&&in_array($q->kind,['essay','short'])&&$v['awarded']<=$q->weight,422);DB::table('answers')->where('attempt_question_id',$q->id)->update(['awarded'=>$v['awarded']]);DB::table('attempts')->where('id',$id)->update(['score'=>$this->score($id)]);return ['ok'=>true];}
 public function publish(Request $r,$id){$u=$this->who($r,['admin','teacher']);$a=$this->ownAttempt($id,$u);$this->bank($this->exam($a->exam_id)->bank_id,$u);abort_unless($a->status==='submitted'&&$a->score!==null,422);DB::table('attempts')->where('id',$id)->update(['published'=>true]);return ['ok'=>true];}
}
