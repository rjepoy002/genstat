<?php
declare(strict_types=1);
// Copied into the isolated compact-server fixture only.
if(PHP_SAPI==='cli'&&($argv[1]??null)==='legacy-snapshot'){
 require __DIR__.'/lib/query-settings.php';
 $file=monthly_snapshot_path('202611');
 $envelope=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
 unset($envelope['snapshot']['context']['coopMonitoring']);
 $envelope['sha256']=hash('sha256',json_bytes($envelope['snapshot']));
 file_put_contents($file,json_bytes($envelope));
 exit;
}
function monitoring_fixture_preview(): array {
 return ['values'=>[],'total'=>[],'sqlTargets'=>[],'configuredRows'=>[],'sqlWarnings'=>[],'matchedRows'=>[]];
}
function monitoring_fixture_months(): array {return ['202611','202610','202607'];}
function monitoring_fixture_secret(): array {return ['fixture','fixture-key'];}
function monitoring_fixture_settings(): array {return ['connection'=>['type'=>'https']];}
function monitoring_fixture_writer(): object {return new class {function close(): void {}};}
function monitoring_fixture_areas(): array {
 return [1=>['name'=>'Puerto Princesa City'],4=>['name'=>'Araceli'],20=>['name'=>'Dumaran']];
}
function monitoring_fixture_accounts(object $db,array $connection,string $month): array {
 file_put_contents(__DIR__.'/storage/monitoring-calls',"$month\n",FILE_APPEND);
 $row=fn($id,$code,$name,$area,$amount,$billing='',$status='',$reason=null)=>[
  'ID'=>$id,'AcctCode'=>$code,'AcctNo'=>'private-canonical-'.$id,'AccountName'=>$name,
  'GenstatAreaID'=>$area,'kwh'=>$amount,'billingStatus'=>$billing,'status'=>$status,
  'billingMonth'=>$amount===null?null:$month,'failureReason'=>$reason,'allowBillingFallback'=>true,
 ];
 $nov=$month==='202611';
 $mode=$_SERVER['HTTP_X_FIXTURE_BILLING']??'';
 $rows=[
  $row(1,'37-0307-0071','Araceli Supply',4,$nov?($mode==='refresh'?'150.25':'146.00'):'124.00'),
  $row(2,'41-0418-0055','Dumaran Service',20,$nov?null:'187.00',$nov?'No billing record':''),
 ];
 if($mode==='errors'){
  $rows[]=$row(3,'ZERO','Valid zero',1,'0.00');
  $rows[]=$row(4,'INACTIVE','Inactive account',1,null,'No active account','No active account');
  $rows[]=$row(5,'ERROR','Failed account',1,null,'Unable to retrieve data','Unable to retrieve data');
  $rows[]=$row(6,'INVALID','Invalid <b>account</b>',1,null,'Incomplete billing data');
  $rows[]=$row(7,'DUPLICATE','Duplicate bill',1,null,'Incomplete billing data','','Duplicate billing records.');
  $rows[]=$row(8,'PERIOD','Wrong period',1,null,'Unable to retrieve data','Unable to retrieve data','API billing data belongs to a different reporting month.');
 }
 if($mode==='precision')$rows=[
  $row(9,'DECIMAL-A','Decimal A',4,'9007199254740992.25'),
  $row(10,'DECIMAL-B','Decimal B',20,'0.35'),
 ];
 if($mode==='many')foreach(range(3,40) as $id)$rows[]=$row($id,'FIXTURE-'.$id,
  $id===3?'Northern District Registered Consumer Association Renewable Supply and Facilities Management Complete Name':'Account '.$id,1,'0.00');
 if($mode==='outage')$rows=array_map(fn($account)=>array_replace($account,[
  'kwh'=>null,'billingMonth'=>null,'status'=>'Unable to retrieve data','billingStatus'=>'Unable to retrieve data',
 ]),$rows);
 return [$mode==='empty'?[]:$rows,false,in_array($mode,['errors','outage'],true)];
}
