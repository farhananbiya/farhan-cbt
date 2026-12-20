<?php
use Illuminate\Support\Facades\Artisan;use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Hash;
Artisan::command('cbt:admin {username=admin}',function(){
 $pw=$this->secret('Password Super Admin (minimal 12 karakter)');
 if(strlen((string)$pw)<12){$this->error('Password terlalu pendek');return 1;}
 DB::table('users')->updateOrInsert(['username'=>$this->argument('username')],['name'=>'Super Admin','role'=>'admin','password'=>Hash::make($pw),'active'=>true]);
 $this->info('Super Admin siap.');
});
