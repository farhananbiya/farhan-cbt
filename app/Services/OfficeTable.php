<?php
namespace App\Services;
use DOMDocument;
use DOMXPath;
use ZipArchive;
/** Strict table-template reader; no formulas, macros, external links, or arbitrary document conversion. */
final class OfficeTable {
 private static function xml(ZipArchive $zip,string $entry): DOMXPath {
  $stat=$zip->statName($entry); abort_unless($stat && $stat['size']<=4*1024*1024,422,'Dokumen tidak valid atau terlalu besar.');
  $xml=$zip->getFromName($entry);abort_if($xml===false||str_contains(strtoupper($xml),'<!DOCTYPE')||str_contains(strtoupper($xml),'<!ENTITY'),422,'XML tidak aman.');
  $doc=new DOMDocument();abort_unless(@$doc->loadXML($xml,LIBXML_NONET),422,'XML tidak valid.');return new DOMXPath($doc);
 }
 public static function read(string $path,string $format):array {
  $zip=new ZipArchive();abort_unless($zip->open($path)===true,422,'File Office tidak valid.');
  try {
   $rows=[];
   if($format==='xlsx'){
    $shared=[];if($zip->locateName('xl/sharedStrings.xml')!==false){$x=self::xml($zip,'xl/sharedStrings.xml');foreach($x->query('//*[local-name()="si"]') as $si)$shared[]=$si->textContent;}
    $x=self::xml($zip,'xl/worksheets/sheet1.xml');
    foreach($x->query('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row){
     $cells=[];foreach($x->query('./*[local-name()="c"]',$row) as $cell){
      abort_if($x->query('./*[local-name()="f"]',$cell)->length>0,422,'Formula tidak diperbolehkan.');
      $ref=$cell->getAttribute('r');preg_match('/^([A-Z]+)[0-9]+$/',$ref,$m);abort_unless(isset($m[1]),422,'Referensi sel tidak valid.');
      $i=0;foreach(str_split($m[1]) as $c)$i=$i*26+ord($c)-64;abort_if($i>32,422,'Terlalu banyak kolom.');
      $type=$cell->getAttribute('t');$v=$x->evaluate('string(./*[local-name()="v"])',$cell);
      if($type==='s')$v=$shared[(int)$v]??'';if($type==='inlineStr')$v=$x->evaluate('string(./*[local-name()="is"])',$cell);
      $cells[$i-1]=trim($v);
     }$values=[];for($i=0;$i<=max(array_keys($cells)?:[0]);$i++)$values[]=$cells[$i]??'';$rows[]=$values;
    }
   }else{
    $x=self::xml($zip,'word/document.xml');$table=$x->query('//*[local-name()="body"]/*[local-name()="tbl"]')->item(0);abort_unless($table,422,'Gunakan template tabel Word.');
    foreach($x->query('./*[local-name()="tr"]',$table) as $row){$values=[];foreach($x->query('./*[local-name()="tc"]',$row) as $c){$s='';foreach($x->query('.//*[local-name()="t"]',$c) as $t)$s.=$t->textContent;$values[]=trim($s);}$rows[]=$values;}
   }
   $rows=array_values(array_filter($rows,fn($r)=>count(array_filter($r,fn($v)=>$v!==''))>0));
   abort_unless(count($rows)>1 && count($rows)<=2001,422,'Jumlah baris harus 1–2000 data.');
   $headers=array_map(fn($s)=>strtolower(trim($s)),array_shift($rows));abort_if(count(array_unique($headers))!==count($headers)||in_array('',$headers,true),422,'Header tidak valid.');
   return array_map(function($r)use($headers){abort_if(count($r)>count($headers),422,'Kolom data melebihi header.');return array_combine($headers,array_pad($r,count($headers),''));},$rows);
  }finally{$zip->close();}
 }
}
