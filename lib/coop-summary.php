<?php
declare(strict_types=1);

require_once __DIR__.'/coop-phase1.php';
require_once __DIR__.'/coop-registered-accounts.php';
require_once __DIR__.'/coop-monitoring.php';

function coop_summary_targets(array $layout): array {
 $sheet=$layout['sheets'][0];
 $row=qs_area_input_rows($layout)[QS_COOP_ROW_KEY]??null;
 if(!$row||report_area_name(preg_replace('/^[a-z]\.\)\s*/i','',$row['label']))!=='coop consumption')
  throw new DomainException('COOP summary row mapping requires review.');
 // The labels guard the reference workbook. Allocation uses only the AreaIDs.
 $bindings=[
  'B'=>['main',[1]],'C'=>['aborlan',[7,8]],'D'=>['narra',[9]],'E'=>['quezon',[10]],
  'F'=>["brooke's point",[12,13,14]],'G'=>['roxas',[2]],'H'=>['taytay',[5]],'I'=>['balabac',[15]],
  'J'=>['araceli/dumaran',[4,20]],'K'=>['san vicente',[3]],'L'=>['el nido',[6]],
  'M'=>['cagayancillo',[19]],'N'=>['cuyo/magsaysay',[16,17]],'O'=>['agutaya',[18]],'P'=>['rizal',[11]],
 ];
 $headers=array_column(report_area_headers($layout),null,'column');
 $targets=[];
 foreach($bindings as $column=>[$label,$ids]){
  $ref=$column.$row['row'];
  if(($headers[$column]['normalized']??null)!==$label||!isset($row['cells'][$ref])||
     ($sheet['cells'][$ref]['classification']??null)!=='database_input'||
     ($sheet['cells'][$ref]['metadata']['effectiveFormula']??null)!==null)
   throw new DomainException('COOP summary area mapping requires review.');
  foreach($ids as $id)$targets[$id]=$ref;
 }
 return $targets;
}

function coop_summary_values(array $targets,array $accounts,array $previous,array $previousNumbers,string $month): array {
 $totals=array_fill_keys(array_values($targets),'0.00');$incomplete=[];
 $numbers=[];$unverified=[];$retrievalOnly=[];$fallback=[];$diagnostics=[];$rows=[];
 foreach($totals as $ref=>$_)$diagnostics[$ref]=[
  'totalAccounts'=>0,'validBillingAccounts'=>0,'zeroBillingAccounts'=>0,
  'missingBillingAccounts'=>0,'inactiveAccounts'=>0,'failedAccounts'=>0,'failures'=>[],
 ];
 foreach($accounts as $account){
  $ref=$targets[$account['GenstatAreaID']]??null;
  if(!$ref)throw new DomainException('A registered area has no COOP summary mapping.');
  $diagnostics[$ref]['totalAccounts']++;
  $status=$account['status'];
  $billingStatus=$account['billingStatus'];
  $amount=$account['kwh'];
  $billingMonth=$account['billingMonth']??null;
  $rows[]=[
   'id'=>(string)$account['ID'],'code'=>$account['AcctCode'],
   'name'=>$account['AccountName']??$account['registeredName']??null,
   'areaId'=>(int)$account['GenstatAreaID'],'cell'=>$ref,'sourceKwh'=>null,
   'contribution'=>null,'status'=>'Inactive',
  ];
  $index=count($rows)-1;
  if($status==='No active account'){
   $diagnostics[$ref]['inactiveAccounts']++;
   continue;
  }
  if(($status===''||$status==='Unable to retrieve data')&&$account['AcctNo']!==null)
   $numbers[$ref][]=$account['AcctNo'];
  $wrongMonth=$billingMonth!==null&&$billingMonth!==$month;
  if(!$wrongMonth&&$status===''&&$amount===null&&$billingStatus==='No billing record'){
   $diagnostics[$ref]['missingBillingAccounts']++;
   $rows[$index]=array_replace($rows[$index],['contribution'=>'0.00','status'=>'No Billing']);
   continue;
  }
  if($wrongMonth||$status!==''||$billingStatus!==''||$amount===null){
   $incomplete[$ref]=true;
   $retrievalOnly[$ref]=($retrievalOnly[$ref]??true)&&!$wrongMonth&&
    $billingStatus==='Unable to retrieve data'&&$account['allowBillingFallback'];
   $reason=$wrongMonth?'Billing data belongs to a different reporting month.':
    ($account['failureReason']??($billingStatus!==''?$billingStatus:'Invalid billing data.'));
   $diagnostics[$ref]['failedAccounts']++;
   $diagnostics[$ref]['failures'][$reason]=($diagnostics[$ref]['failures'][$reason]??0)+1;
   $rows[$index]['status']=coop_monitoring_status($reason);
   continue;
  }
  $diagnostics[$ref]['validBillingAccounts']++;
  $rows[$index]=array_replace($rows[$index],['sourceKwh'=>$amount,'contribution'=>$amount,'status'=>'Available']);
  if(bccomp($amount,'0.00',strlen(explode('.',$amount,2)[1]??''))===0)$diagnostics[$ref]['zeroBillingAccounts']++;
  if($billingMonth===null)$unverified[$ref]=true;
  $scale=max(strlen(explode('.',$amount,2)[1]??''),strlen(explode('.',$totals[$ref],2)[1]??''));
  $totals[$ref]=bcadd($totals[$ref],$amount,$scale);
 }
 foreach($incomplete as $ref=>$_){
  $eligible=$numbers[$ref]??[];
  $old=$previousNumbers[$ref]??[];
  $canReuse=$retrievalOnly[$ref]&&$old&&isset($previous[$ref])&&
   !array_diff($old,$eligible)&&!array_diff($eligible,$old);
  $totals[$ref]=$canReuse?$previous[$ref]:null;
  if($canReuse)$fallback[$ref]=$totals[$ref];
 }
 $cacheable=array_diff_key($totals,$incomplete,$unverified)+$fallback;
 foreach($diagnostics as $ref=>&$area){
  $area['totalKwh']=$totals[$ref];
  $area['calculationSuccessful']=!isset($incomplete[$ref]);
  $area['fallbackUsed']=isset($fallback[$ref]);
 }
 unset($area);
 return [$totals,array_keys($incomplete),array_intersect_key($numbers,$cacheable),$cacheable,$diagnostics,$rows];
}

/** Period-local overlay shared by worksheet rendering, calculation and export. */
function base_report_sql(array $layout,bool $onlyTotal=false,bool $strict=false): array {
 $beforeFetch=base_sql_manual_state($layout);
 $report=qs_period_preview($layout,$onlyTotal,$strict);
 $scope=base_report_scope($layout);
 $month=base_report_month($layout);
 $entry=$strict?[]:($beforeFetch['coopHistory']??$_SESSION['coopSummary'][$scope]??[]);
 $values=[];$warning=null;$history=null;$diagnostics=[];$targets=[];$monitoring=null;
 try{
  $source=null;
  try{
   [$path,$key]=coop_secret_location();
   $connection=coop_read_settings($path,$key)['connection'];
   if($connection)$source=coop_connection_id($connection,$key);
  }catch(DomainException|JsonException $e){
   if($strict&&((isset($path)&&is_file($path))||getenv('GENSTAT_COOP_PHASE1_FILE')))
    throw $e;
   $connection=null;
  }
  if($strict&&$connection===null)return $report+['coopSyncWarning'=>null,'coopHistory'=>null,'coopDiagnostics'=>null];
  $targets=$layout['coopAreaTargets']??coop_summary_targets($layout);
  if(!$targets)throw new DomainException('COOP summary area mapping requires review.');
  $db=qs_db('writer');
  try{[$accounts,,$billingFailed]=coop_registered_month($db,$connection,$month,true,!$strict);}
  finally{$db->close();}
  if($source!==null){
   $source=hash('sha256',serialize([$source,array_column($accounts,'AcctCode'),array_column($accounts,'GenstatAreaID')]));
  }
  if($source===null||($entry['source']??null)!==$source||($entry['reportMonth']??null)!==$month)$entry=[];
  [$values,$incomplete,$numbers,$cacheable,$diagnostics,$rows]=coop_summary_values(
   $targets,$accounts,$entry['values']??[],$entry['numbers']??[],$month);
  if($billingFailed&&!$accounts){$values=[];$cacheable=[];$diagnostics=[];}
  if($billingFailed||$incomplete){
   $warning=$billingFailed?'COOP sync failed.':'COOP sync incomplete for '.implode(', ',$incomplete).'.';
   $reasons=[];
   foreach($diagnostics as $area)$reasons+=$area['failures'];
   $warning.=$reasons?' '.implode(' ',array_map(fn($reason)=>rtrim($reason,'.').'.',array_keys($reasons))):
    ' Check the connection and billing source.';
   $fallbackCells=array_keys(array_filter($diagnostics,fn($area)=>$area['fallbackUsed']));
   $unavailable=array_keys(array_filter($values,fn($value)=>$value===null));
   if($fallbackCells)$warning.=' Using verified values for this reporting month in '.implode(', ',$fallbackCells).'.';
   if($unavailable)$warning.=' COOP Consumption unavailable in '.implode(', ',$unavailable).'.';
  }
  $history=['values'=>$cacheable,'numbers'=>$numbers,'source'=>$source,'reportMonth'=>$month];
  if(!$strict)$_SESSION['coopSummary'][$scope]=$history;
 }catch(Throwable){
  $values=array_fill_keys(array_values($targets),null);
  $warning='COOP sync failed. Check the connection, registry, and report mapping.';
 }
 if(isset($rows)){
  try{$monitoring=coop_monitoring_dataset($month,$rows,$rows?coop_registered_areas():[],$diagnostics,$billingFailed);}
  catch(mysqli_sql_exception|QuerySettingsError){/* Monitoring must not invalidate the report calculation. */}
 }
 if($strict&&$warning!==null)
  throw new QuerySettingsError('COOP Consumption: '.$warning);
 $available=array_filter($values,fn($value)=>$value!==null);
 $report['total']=$values+$report['total'];
 $report['sqlTargets']=array_fill_keys(array_keys($available),'coop-registered-accounts')+$report['sqlTargets'];
 if(!$strict){
  $fallbackTargets=array_filter($diagnostics,fn($area)=>$area['fallbackUsed']);
  base_sql_manual_cache($layout,$report['total']+$report['values'],
   array_diff_key($report['sqlTargets'],$fallbackTargets),$history,$beforeFetch);
 }
 return $report+['coopSyncWarning'=>$warning,'coopHistory'=>$history,
  'coopDiagnostics'=>['reportMonth'=>$month,'areas'=>$diagnostics],'coopMonitoring'=>$monitoring];
}
