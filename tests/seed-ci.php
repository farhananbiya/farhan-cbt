<?php
// Test fixtures only: do not run on a real school database.
if (getenv('CBT_TEST_FIXTURES') !== '1') { fwrite(STDERR, "CI fixture guard\n"); exit(1); }
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
$u=[];
foreach(['admin','teacher','student','second'] as $name){
  $u[$name]=DB::table('users')->insertGetId(['username'=>'ci_'.$name,'name'=>'CI '.$name,'password'=>Hash::make('CI-test-only-123!'),'role'=>$name==='second'?'student':$name]);
}
$class=DB::table('classes')->insertGetId(['name'=>'CI-X1','grade'=>10,'department_id'=>DB::table('departments')->first()->id]);
foreach(['student','second'] as $name){DB::table('students')->insert(['user_id'=>$u[$name],'nis'=>'CI-'.$name,'class_id'=>$class]);}
$subject=DB::table('subjects')->insertGetId(['name'=>'CI Matematika']);
$bank=DB::table('banks')->insertGetId(['owner_id'=>$u['teacher'],'subject_id'=>$subject,'title'=>'CI bank','duration_minutes'=>30,'kkm'=>75,'shuffle_questions'=>false]);
DB::table('questions')->insert(['bank_id'=>$bank,'kind'=>'single','prompt'=>'2 + 2 = ?','options'=>json_encode(['4','5']),'correct'=>json_encode([0]),'weight'=>1,'position'=>1]);
$exam=DB::table('exams')->insertGetId(['bank_id'=>$bank,'title'=>'CI exam','session_name'=>'CI 1','starts_at'=>now()->subMinutes(1),'ends_at'=>now()->addMinutes(20),'token_secret'=>Str::random(64)]);
foreach(['student','second'] as $name){DB::table('exam_students')->insert(['exam_id'=>$exam,'student_id'=>$u[$name]]);}
echo json_encode(['exam'=>$exam,'bank'=>$bank,'class'=>$class]).PHP_EOL;
