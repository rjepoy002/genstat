<?php
declare(strict_types=1);
require_once __DIR__.'/lib/query-settings.php';
require_once __DIR__.'/lib/files.php';
require_once __DIR__.'/lib/coop-summary.php';
require_once __DIR__.'/lib/base-report-view.php';
require_once __DIR__.'/lib/settings-security.php';
require_once __DIR__.'/lib/ui-icons.php';
settings_session_start();$_SESSION['baseCsrf']??=bin2hex(random_bytes(32));
if($_SERVER['REQUEST_METHOD']==='GET')settings_revoke();
function bh($v): string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
try{
 $post=$_SERVER['REQUEST_METHOD']==='POST';
 if($post){
  header('Content-Type: application/json');$body=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
  if(!base_report_valid_month($body['month']??null)||!is_string($body['csrf']??null)||!hash_equals(base_report_csrf($body['month']),$body['csrf']))throw new RuntimeException('Invalid session token.');
 }
 $restoring=$post&&in_array($body['action']??null,['restore-report','undo-restore'],true);
 $loading=$post&&($body['action']??null)==='load-period';
 $requested=$post?($loading?($body['targetMonth']??null):$body['month']):($_GET['month']??null);
 if(($requested!==null||$loading)&&!base_report_valid_month($requested))throw new QuerySettingsError('Select an available reporting month.');
 $months=monthly_snapshot_available($requested,$_SESSION['baseReportMonth']??null,$post&&!$loading);
 $month=qs_select_month($months,$requested,$_SESSION['baseReportMonth']??null);
 $l=base_report_layout();$l['reportMonth']=$month;$s=$l['sheets'][0];$report=$l['report'];$scope=base_report_scope($l);
 try{$l['coopAreaTargets']=coop_summary_targets($l);}catch(DomainException){$l['coopAreaTargets']=[];}
 $snapshot=monthly_snapshot_read($month,$l);
 $draft=monthly_snapshot_draft($l,$snapshot);
 $snapshotRevision=$snapshot['revision']??0;
 if($post&&!hash_equals($l['sha256'],(string)($body['hash']??'')))throw new RuntimeException('Source changed. Reload before editing.');
 if(!$post||$loading){
  [$context,$calc]=monthly_snapshot_load($l,$draft,$snapshot);
  $l=monthly_snapshot_layout($l,$context,$snapshot!==null);
  $total=$context['total'];$preview=$context['preview'];
  $reportSql=$context;
  $_SESSION['baseSqlManualTargets'][$scope]=$context['sqlTargets'];
  $workingId=monthly_snapshot_start_working($l,$snapshotRevision,$context);
  unset($_SESSION['baseWorksheetUnlock'],$_SESSION['baseRestoreOperation'][$scope],$_SESSION['baseRestoredFormulaGrants'][$scope]);
  $_SESSION['baseReportMonth']=$month;
 }
 if($post){
  if($loading){
   echo json_encode(['month'=>$month,'csrf'=>base_report_csrf($month),'periods'=>$months,
    'revision'=>$draft['revision'],'workingId'=>$workingId,'snapshotRevision'=>$snapshotRevision,'savedAt'=>$snapshot['savedAt']??null,
    'values'=>(object)$draft['values'],'formulas'=>(object)$draft['formulas'],'sqlReplacements'=>(object)$draft['sqlReplacements'],
    'sqlSources'=>(object)qs_verified_value_sources($l,$draft['values'],$draft['sqlSources']),
    'sqlTargets'=>(object)$context['sqlTargets'],'configuredRows'=>$context['configuredRows'],'coopSyncWarning'=>$context['coopSyncWarning'],
    'coopDiagnostics'=>$context['coopDiagnostics']??null,
    'preview'=>(object)$preview,'total'=>(object)$total,'previewToken'=>qs_period_preview_token($l,$preview,$total),
    'calculation'=>$calc,'formulaAudit'=>base_report_formula_audit($l,$draft)]+base_sql_manual_public($l,$context['manual']),JSON_THROW_ON_ERROR);
   exit;
  }
  $workingId=$body['workingId']??null;
  $working=monthly_snapshot_get_working($l,$workingId);
  if($working!==null)$l['monthlyWorkingId']=$workingId;
  if($snapshot&&(($body['snapshotRevision']??null)!==$snapshotRevision||($working['revision']??null)!==$snapshotRevision))
   throw new MonthlySnapshotError('The saved month changed. Reopen it before continuing.');
  if($working!==null){
   if($snapshot)$l['monthlySnapshotWorking']=true;
   $context=$working['context'];
    $l=monthly_snapshot_layout($l,$context,$snapshot!==null);
  }
  if(in_array($body['action']??null,['recovered-sales-load','recovered-sales-save'],true)){
   require_once __DIR__.'/lib/recovered-sales.php';
   $areas=array_keys(recov_area_columns($l));
   $view=$body['action']==='recovered-sales-save'
    ?recov_save(__DIR__,$month,$body,(string)($_SERVER['REMOTE_USER']??''),$areas)
    :recov_view(recov_state(__DIR__,$month,$areas),$month);
   echo json_encode($view+['areas'=>$areas,'maxRows'=>RECOV_MAX_ROWS,'monthLabel'=>base_report_month_label($month)],JSON_THROW_ON_ERROR);exit;
  }
  if(($body['revision']??null)!==$draft['revision'])throw new RuntimeException('Another window saved this report. Reload before editing.');
  if(!in_array($body['action']??null,['calculate','unlock','lock-formulas','edit-formula','undo-formula','restore-report','undo-restore','save','export','edit-sql-manual','restore-sql-value','undo-sql-manual'],true))throw new RuntimeException('Unknown report action.');
  $values=$body['values']??[];$formulas=$body['formulas']??[];$replacements=$body['sqlReplacements']??[];base_report_validate($l,$values,$formulas);sql_replacement_validate($l,$replacements,$formulas);sql_replacement_submission($l,$replacements,$draft['sqlReplacements']);
  $reportSql=null;
  $preview=$body['preview']??[];
  $total=$body['total']??[];
  if(!is_array($preview)||!is_array($total))throw new RuntimeException('Invalid report preview.');
  if(isset($body['previewToken'])){
   if(!is_string($body['previewToken'])||!hash_equals(qs_period_preview_token($l,$preview,$total),$body['previewToken']))throw new RuntimeException('The report preview changed. Reload the reporting period.');
  }else{
   if($restoring)throw new RuntimeException('Reload the reporting period before restoring it.');
   if($preview||$total)throw new RuntimeException('Missing report preview authorization.');
   if($snapshot||in_array($body['action'],['save','export'],true))throw new MonthlySnapshotError('Reopen the report before continuing.');
   $reportSql=base_report_sql($l,true);$total=$reportSql['total'];
  }
  if($working!==null&&$body['action']==='calculate'&&($body['refreshRecoveredSales']??false)===true){
   $context['recovery']=base_report_recovery_state($l);
    $l=monthly_snapshot_layout($l,$context,$snapshot!==null);
   monthly_snapshot_update_working($l,$snapshotRevision,$context);
  }
  if(!$snapshot&&$body['action']==='calculate'&&($body['refreshTotal']??false)===true){$reportSql??=base_report_sql($l,true);$total=$reportSql['total'];}
  if($reportSql!==null){
   $context=monthly_snapshot_context($l,$reportSql,$working['context']['recovery']??null);
   $context['preview']=$preview;
   $l=monthly_snapshot_layout($l,$context);
   $_SESSION['baseSqlManualTargets'][$scope]=$context['sqlTargets'];
   monthly_snapshot_update_working($l,0,$context);
  }
  $approved=$_SESSION['baseRestoredFormulaGrants'][$scope]??[];
  foreach(array_keys($formulas+$draft['formulas']) as $ref){
   $current=$formulas[$ref]??null;
   if($current!==($draft['formulas'][$ref]??null)&&(!array_key_exists($ref,$approved)||$approved[$ref]!==$current)
      &&!($current===null&&isset($replacements[$ref])))throw new RuntimeException('Confirm formula unlocking before editing '.$ref);
  }
  if(in_array($body['action'],['unlock','lock-formulas'],true)){
   $unlocked=$body['action']==='unlock';
   $_SESSION['baseWorksheetUnlock']=$unlocked?$scope:null;
   echo json_encode(['unlocked'=>$unlocked],JSON_THROW_ON_ERROR);exit;
  }
  if(in_array($body['action'],['edit-sql-manual','restore-sql-value','undo-sql-manual'],true)){
   $ref=$body['ref']??null;
   $cell=is_string($ref)?($s['cells'][$ref]??null):null;
   if(!$cell||!range_contains($report['range'],$ref)||!isset(report_area_headers($l)[$cell['metadata']['column']])
      ||base_report_row_hidden($s['cells']['A'.$cell['metadata']['row']]['value']??'')||isset(recov_targets($l)[$ref]))
    throw new RuntimeException('Select an editable SQL cell.');
   if(($_SESSION['baseReportMonth']??null)!==$month)throw new RuntimeException('Reload the active reporting month before editing.');
   $source=$body['action']==='undo-sql-manual'?null:(($snapshot?$l['sqlManualTargets']:base_sql_manual_targets($l))[$ref]??null);
   if($source==='coop-registered-accounts'&&!isset($l['sqlManualTargets'][$ref]))$source=null;
   $proof=$total[$ref]??$replacements[$ref]['value']??$preview[$ref]??null;
   if($proof===null&&isset(qs_verified_value_sources($l,$values,$body['sqlSources']??[])[$ref]))$proof=$values[$ref];
   $response=base_sql_manual_edit($l,$body['action'],$ref,$body,$source,$proof,
    fn($state)=>base_report_calculate(array_replace($l,['sqlManualState'=>$state]),$values+$preview,$formulas,$replacements,$total));
   echo json_encode($response,JSON_THROW_ON_ERROR);exit;
  }
  if(in_array($body['action'],['edit-formula','undo-formula'],true)){
   $undo=$body['action']==='undo-formula';$ref=$body['ref']??null;
   if(!is_string($ref)||!base_report_formula_editable($l,$ref))throw new RuntimeException('Select an editable Excel formula cell.');
   if(isset($replacements[$ref])||array_key_exists($ref,$total)||array_key_exists($ref,$preview)||isset(($l['sqlManualState']??base_sql_manual_state($l))['overrides'][$ref]))throw new RuntimeException('This cell is managed by SQL Query Settings.');
   $before=$formulas[$ref]??null;
   $history=$_SESSION['baseManualFormulaUndo'][$scope]??[];
   if($undo){
    $token=$body['editToken']??null;
    $entry=is_string($token)?($history[$token]??null):null;
    if(!$entry||$entry['cell']!==$ref||$entry['after']!==$before)throw new RuntimeException('This formula edit can no longer be undone.');
    $after=$entry['before'];
   }else{
    if(($_SESSION['baseWorksheetUnlock']??null)!==$scope)throw new RuntimeException('Unlock Formulas before editing this worksheet.');
    if(!is_string($body['content']??null))throw new RuntimeException('Enter a number or supported Excel formula.');
    $after=trim($body['content']);
    if($after===$s['cells'][$ref]['metadata']['effectiveFormula'])$after=null;
    $token=bin2hex(random_bytes(16));
   }
   $next=$formulas;
   if($after===null)unset($next[$ref]);else $next[$ref]=$after;
   $calculation=base_report_calculate($l,$values+$preview,$next,$replacements,$total);
   if(!$undo&&$calculation['cells'][$ref]['error']!==null)throw new RuntimeException($ref.': '.$calculation['cells'][$ref]['error']);
   json_encode($calculation,JSON_THROW_ON_ERROR);
   $audit=base_report_formula_audit($l,$draft);
   if($before!==$after)$audit=base_report_append_formula_audit($l,$draft['revision'],$formulas,$next,$undo?'Undo manual formula edit':'Manual formula edit');
   $json=json_encode(['formulas'=>(object)$next,'calculation'=>$calculation,'changed'=>$before!==$after,'editToken'=>!$undo&&$before!==$after?$token:null,'formulaAudit'=>$audit],JSON_THROW_ON_ERROR);
   if($undo)unset($history[$token]);
   elseif($before!==$after)$history[$token]=['cell'=>$ref,'before'=>$before,'after'=>$after];
   $_SESSION['baseManualFormulaUndo'][$scope]=array_slice($history,-50,null,true);
   $_SESSION['baseRestoredFormulaGrants'][$scope][$ref]=$after;
   echo $json;exit;
  }
  if(in_array($body['action'],['restore-report','undo-restore'],true)){
   require_once __DIR__.'/lib/base-report-restore.php';
   $current=['draftRevision'=>$draft['revision'],'values'=>$values,'formulas'=>$formulas,'sqlReplacements'=>$replacements,
    'sqlSources'=>qs_verified_value_sources($l,$values,$body['sqlSources']??[]),'preview'=>$preview,'total'=>$total];
   $token=$body['undoToken']??null;
   echo base_report_restore($l,$draft,$current,$body['action']==='undo-restore',is_string($token)?$token:null,$snapshot!==null);exit;
  }
  $sameAsSaved=$snapshot&&$values===$snapshot['values']&&$formulas===$snapshot['formulas']&&
   $replacements===$snapshot['sqlReplacements']&&($context??null)===$snapshot['context']&&
   $preview===$snapshot['context']['preview']&&$total===$snapshot['context']['total'];
  $result=$sameAsSaved?monthly_snapshot_calculation($snapshot['calculation']):
   base_report_calculate($l,$values+$preview,$formulas,$replacements,$total);
  if($body['action']==='export'){
   require_once __DIR__.'/lib/base-report-export.php';
   $xlsx=base_report_export($l,$values+$preview,$formulas,$replacements,$result,$total);
   header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
   header('Content-Disposition: attachment; filename="PALECO-GenStat-'.$month.'.xlsx"');
   echo $xlsx;exit;
  }
  if($body['action']==='save'){
   if($working===null)throw new MonthlySnapshotError('Reopen the report before saving.');
   $context['preview']=$preview;$context['total']=$total;
   $saved=monthly_snapshot_save($l,$snapshotRevision,[
    'draftRevision'=>$draft['revision'],'values'=>$values,'formulas'=>$formulas,'sqlReplacements'=>$replacements,
    'sqlSources'=>qs_verified_value_sources($l,$values,$body['sqlSources']??[]),
    'formulaDefinitions'=>expanded_formulas($s),'calculation'=>$result,'context'=>$context,
    'effectiveTotals'=>base_sql_manual_effective($l,$total),
   ]);
   monthly_snapshot_update_working($l,$saved['revision'],$saved['context']);
   $result+=['workingId'=>$l['monthlyWorkingId'],'snapshotRevision'=>$saved['revision'],'savedAt'=>$saved['savedAt']];
  }
  if($reportSql!==null){
   $result['sqlTargets']=(object)$reportSql['sqlTargets'];$result['configuredRows']=$reportSql['configuredRows'];$result['coopSyncWarning']=$reportSql['coopSyncWarning'];
   $result['coopDiagnostics']=$reportSql['coopDiagnostics'];
   $result['warnings']=array_merge($result['warnings'],$reportSql['sqlWarnings']);
  }
  echo json_encode($result+base_sql_manual_public($l,$l['sqlManualState']??null)+['revision'=>$draft['revision'],'total'=>(object)$total,'previewToken'=>qs_period_preview_token($l,$preview,$total)],JSON_THROW_ON_ERROR);exit;
 }
 $effectiveTotal=base_sql_manual_effective($l,$total);
 $coopRefs=array_fill_keys(array_values($l['coopAreaTargets']),true);
 $soldUnresolved=in_array(null,array_diff_key($effectiveTotal,$coopRefs),true);
 $soldFallback=!$soldUnresolved&&in_array(null,array_diff_key($total,$coopRefs),true);
 unset($_SESSION['baseWorksheetUnlock']);
 $_SESSION['baseReportMonth']=$month;$monthLabel=base_report_month_label($month);
}catch(Throwable $e){
 http_response_code($e instanceof QuerySettingsError&&$e->getCode()===503?503:($e->getCode()===409?409:400));
 $message=!empty($loading)&&!($e instanceof QuerySettingsError)&&!($e instanceof MonthlySnapshotError)?'The report could not be loaded. Please try again.':$e->getMessage();
 if($_SERVER['REQUEST_METHOD']==='POST'){header('Content-Type: application/json');echo json_encode(['error'=>$message]);}else echo bh($message);exit;
}
$years=array_values(array_unique(array_map(fn($period)=>substr($period,0,4),$months)));$covered=[];$merges=[];$mergeEnds=[];foreach($s['merges'] as $merge){[$a,$b]=explode(':',$merge);[$ac,$ar]=cell_coordinates($a);[$bc,$br]=cell_coordinates($b);if(!range_contains($report['range'],$a)||!range_contains($report['range'],$b))continue;$merges[$a]=[$bc-$ac+1,$br-$ar+1];$mergeEnds[$a]=$b;for($r=$ar;$r<=$br;$r++)for($c=$ac;$c<=$bc;$c++)if(col_name($c).$r!==$a)$covered[col_name($c).$r]=true;}
$totalStart=cell_coordinates('Q1')[0];$areaHeaders=report_area_headers($l);
$renderedColumns=base_report_rendered_columns($report);
$spacerCandidates=base_report_empty_row_candidates($s,$report);
$emptyRows=base_report_empty_rows($spacerCandidates,$draft,$calc['cells'],$reportSql['configuredRows'],$renderedColumns);
$renderedRange='A'.$report['firstRow'].':'.col_name(max($renderedColumns)).$report['lastRow'];
$widths=[];$hiddenColumns=[];
foreach($renderedColumns as $c){
 $widths[$c]=$c===1?210:($c>=$totalStart?126:94);
 foreach($s['columns'] as $column)if($c>=(int)$column['min']&&$c<=(int)$column['max'])$hiddenColumns[$c]=($column['hidden']??'0')==='1';
}
$coordinateClass='excel-coordinate bg-slate-100 font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-200';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>PALECO GenStat — KWH report</title><script src="assets/report-appearance.js"></script><link rel="stylesheet" href="assets/tailwind.css"><link rel="stylesheet" href="assets/base-report.css"></head><body>
<header class="flex items-center border-b border-slate-200 bg-white dark:border-slate-600 dark:bg-slate-800"><strong>PALECO <span>GenStat</span></strong><label class="report-month">Year <select id="report-year"><?php foreach($years as $year):?><option value="<?=bh($year)?>" <?=$year===substr($month,0,4)?'selected':''?>><?=bh($year)?></option><?php endforeach;?></select></label>
<label class="report-month">Month <select id="report-month"><?php foreach(array_reverse($months) as $option):if(substr($option,0,4)!==substr($month,0,4))continue;?><option value="<?=bh($option)?>" <?=$option===$month?'selected':''?>><?=bh(strtok(base_report_month_label($option),' '))?></option><?php endforeach;?></select></label>
<span class="inline-flex shrink-0 items-center gap-1.5"><span id="report-period" aria-live="polite"><?=bh($monthLabel)?></span><span id="report-period-status" class="report-status-icon size-4" role="img">
 <?php foreach(['saved'=>'shield-check','unsaved'=>'cloud-download','pending'=>'circle-alert','loading'=>'spinner'] as $state=>$icon):?>
 <span data-report-icon="<?=$state?>" hidden><?=ui_icon($icon)?></span>
 <?php endforeach;?>
</span></span><div class="report-toolbar ml-auto flex shrink-0 items-center gap-1" role="group" aria-label="Report actions">
 <button id="report-export" type="button" class="report-icon inline-flex report-labeled-action h-9 items-center justify-center gap-2 rounded-lg font-medium transition-colors duration-150" aria-label="Export Excel" data-tooltip="Export Excel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 9v12m6-12v12"/></svg><span class="report-action-label">Export Excel</span></button>
 <span class="report-toolbar-divider" aria-hidden="true"></span>
 <button id="save" type="button" class="report-icon inline-flex report-labeled-action h-9 items-center justify-center gap-2 rounded-lg font-medium transition-colors duration-150" aria-label="Save monthly report" data-tooltip="Save monthly report"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 3h13l4 4v13a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm3 0v6h9V3m1 18v-8H7v8"/></svg><span class="save-spinner" aria-hidden="true"></span><span class="report-action-label">Save</span></button>
 <span class="report-toolbar-divider" aria-hidden="true"></span>
 <button id="recovered-sales-open" type="button" class="report-icon inline-flex report-labeled-action h-9 items-center justify-center gap-2 rounded-lg font-medium transition-colors duration-150" aria-label="Recovered Sales" data-tooltip="Recovered Sales" aria-haspopup="dialog"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M8 13h2m4 0h2m-8 4h2m4 0h2"/></svg><span class="report-action-label">Recovered Sales</span></button>
 <button id="coop-monitoring-open" type="button" class="report-icon inline-flex report-labeled-action h-9 items-center justify-center gap-2 rounded-lg font-medium transition-colors duration-150" aria-label="COOP Consumption" data-tooltip="COOP Consumption" aria-haspopup="dialog" aria-controls="coop-monitoring"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 10-12h-7z"/></svg><span class="report-action-label">COOP Consumption</span></button>
 <button id="undo-formula" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150" title="Undo SQL Cell Edit" aria-label="Undo SQL Cell Edit" data-tooltip="Undo SQL Cell Edit" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg></button>
 <button id="report-formula-history" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150" aria-label="Formula Edit History" title="Formula Edit History" data-tooltip="Formula Edit History" aria-haspopup="dialog"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 1 2.6 6.4M3 5v7h7m2-5v5l4 2"/></svg></button>
 <button id="report-theme-toggle" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150" aria-label="Switch to Dark Mode" data-tooltip="Switch to Dark Mode">
  <svg data-theme-icon="moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.9 13.35A9 9 0 0 1 10.65 3.1 9 9 0 1 0 20.9 13.35Z"/></svg>
  <svg data-theme-icon="sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
 </button>
 <button id="sql-settings-open" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150" aria-label="Settings" data-tooltip="Settings"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m9 3-1 3-3 1-2 3 2 2-1 4 3 1 2 3 3-1 3 1 2-3 3-1-1-4 2-2-2-3-3-1-1-3Z"/><circle cx="12" cy="12" r="3"/></svg></button>
</div></header>
<div class="formula-bar"><output id="selection">Select a cell</output><button id="restore-sql-value" type="button" class="rounded-md border border-slate-300 px-2 py-1 text-xs font-semibold dark:border-slate-600" hidden>Restore SQL Value</button><div class="report-formula-field relative flex-1"><input id="formula" aria-label="Selected cell formula or value" readonly><span id="report-formula-colors" class="pointer-events-none absolute overflow-hidden whitespace-pre" aria-hidden="true"></span></div><button id="unlock" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-blue-600 dark:border-slate-600" aria-label="Unlock Formulas" aria-pressed="false" title="Unlock Formulas" data-tooltip="Unlock Formulas"><svg data-lock-icon="closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 11h12v10H6V11Zm3 0V7a3 3 0 0 1 6 0v4m-3 4v2"/></svg><svg data-lock-icon="open" hidden viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 11h12v10H6V11Zm3 0V7a3 3 0 0 1 6 0m-3 8v2"/></svg></button>
<div class="report-toolbar formula-actions flex items-center gap-2" role="group" aria-label="Formula and totals actions">
 <button id="restore-sql" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150" aria-label="Restore Template Formula" aria-describedby="restore-sql-tooltip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg></button>
 <button id="total-group-toggle" type="button" class="report-icon inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors duration-150" aria-expanded="false" aria-controls="genstat-report-table" aria-label="Show Totals" data-tooltip="Show Totals"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M15 5v14"/><path class="total-chevron" d="m8 9 3 3-3 3"/></svg></button>
 <div id="restore-sql-tooltip" role="tooltip" class="pointer-events-none invisible absolute top-[calc(100%+6px)] right-0 z-[5] w-72 max-w-[calc(100vw-24px)] rounded-sm bg-slate-800 px-2 py-1 text-[11px]/[1.4] text-white dark:bg-slate-700">Restore original Excel formulas and reapply saved SQL and report formulas.</div>
</div><span id="report-reference-note" class="text-xs text-slate-600 dark:text-slate-300" role="status" hidden></span></div>
<main class="report-scroll" tabindex="0" aria-label="Scrollable KWH report"><table id="genstat-report-table" data-total-collapsed="true" data-configured-rows="<?=bh(json_encode($reportSql['configuredRows'],JSON_THROW_ON_ERROR))?>" aria-label="<?=bh($monthLabel)?> KWH purchased, sold and system losses"><colgroup><col class="excel-gutter"><?php foreach($widths as $column=>$w):?><col data-column="<?=col_name($column)?>" data-excel-column="<?=$column?>" <?=!empty($hiddenColumns[$column])?'hidden':''?> <?=$column>=$totalStart?'data-total-column':''?> style="width:<?=$w?>px"><?php endforeach;?></colgroup>
<thead><tr class="excel-column-heading" data-excel-heading><th class="<?=$coordinateClass?> excel-row-heading" aria-label="Excel row numbers"></th><?php foreach($widths as $column=>$w):$letter=col_name($column);?><th scope="col" class="<?=$coordinateClass?> <?=$column>=$totalStart?'total-column':''?>" data-excel-heading-column="<?=$letter?>" <?=!empty($hiddenColumns[$column])?'hidden':''?>><?=$letter?></th><?php endforeach;?></tr>
<?php for($r=$report['firstRow'];$r<=$report['lastRow'];$r++):if($r===$report['firstRow']+2)echo '</thead><tbody>';$description=$s['cells']['A'.$r]['value']??'';$hidden=($s['rows'][$r]['hidden']??'0')==='1'||base_report_row_hidden($description);$candidate=isset($spacerCandidates[$r]);$empty=isset($emptyRows[$r]);$spacer=$empty||(!$candidate&&base_report_row_spacer($s,$report,$r));?><tr data-excel-row="<?=$r?>" <?=$hidden?'data-explicitly-hidden':''?> <?=$candidate?'data-spacer-candidate':''?> <?=$empty?'data-empty-row':''?> <?=$hidden||$empty?'hidden':''?> class="<?=$spacer?'spacer-row ':''?><?=preg_match('/^(Total |Dist\. System Loss|System Loss in KWH|Rate of )/i',trim($description))?'total-row':''?>">
<th scope="row" class="<?=$coordinateClass?> excel-row-heading" data-excel-heading><?=$r?></th>
<?php foreach($renderedColumns as $c):$ref=col_name($c).$r;if(isset($covered[$ref])||($r===$report['firstRow']+1&&$c<$totalStart))continue;$cell=$s['cells'][$ref];$ref=$cell['metadata']['reference'];$css=cell_css($l,$cell['style']);if($css['text-align']==='general')$css['text-align']=is_numeric($cell['value'])?'right':'left';$css['vertical-align']=match($css['align-items']){'center'=>'middle','flex-start'=>'top',default=>'bottom'};unset($css['align-items']);$tag=$r<$report['firstRow']+2?'th':'td';$rowToggle=$tag==='td'&&$c===1&&!$hidden&&!$spacer&&trim($description)!=='';$span=$merges[$ref]??[1,1];
if($span!==[1,1]){foreach(['right'=>col_name($c+$span[0]-1).$r,'bottom'=>col_name($c).($r+$span[1]-1)] as $side=>$edge){$edgeCss=cell_css($l,$s['cells'][$edge]['style']);if(isset($edgeCss['border-'.$side]))$css['border-'.$side]=$edgeCss['border-'.$side];}}

$fullHeading=$r===$report['firstRow']&&$c<$totalStart;
if($fullHeading)$span[1]=2;
$visibleSpan=0;for($column=$c;$column<$c+$span[0];$column++)if(isset($widths[$column])&&empty($hiddenColumns[$column]))$visibleSpan++;
$headingText=$fullHeading?implode("\n",array_column($areaHeaders[$c]['fragments']??[['value'=>$cell['value']]],'value')):null;
?><<?=$tag?> data-ref="<?=$ref?>" <?=isset($mergeEnds[$ref])?'data-excel-range-end="'.bh($mergeEnds[$ref]).'"':''?> <?=$visibleSpan===0?'hidden':''?> data-classification="<?=bh($cell['classification'])?>" <?=base_report_formula_editable($l,$ref)?'data-original-formula-editable':''?> <?=!empty($calc['cells'][$ref]['error'])?'data-calculation-error':''?> <?=$rowToggle?'':'tabindex="0"'?> aria-readonly="<?=$cell['editable']?'false':'true'?>" colspan="<?=max(1,$visibleSpan)?>" rowspan="<?=$span[1]?>" class="<?=$c===1?'particulars ':''?><?=$c>=$totalStart?'total-column ':''?><?=$tag==='th'?'header-cell':''?>" style="<?=bh(css_text($css))?>" <?=$c===1?'aria-label="'.bh($cell['value']).'"':''?> title="<?=bh($ref.' · '.$cell['classification'].($c===1?' · '.$cell['value']:'').($cell['formula']!==null?' · '.(expanded_formulas($s)[$ref]??$cell['formula']):''))?>">

<?php if($fullHeading):?><span class="value"><?=bh($headingText)?></span><?php elseif($rowToggle):?><button type="button" class="report-row-toggle block w-full cursor-pointer" aria-pressed="false"><span class="value"><?=bh($calc['cells'][$ref]['display']??'')?></span></button><?php elseif($cell['editable']&&!property_exists($calc['recoveredSales'],$ref)):?><input <?=array_key_exists($ref,$total)?'readonly':''?> aria-label="<?=bh($ref.' '.$cell['classification'])?>" data-ref="<?=$ref?>" value="<?=bh(array_key_exists($ref,$total)?($total[$ref]??''):($draft['values'][$ref]??$preview[$ref]??($month!==BASE_REPORT_LEGACY_MONTH&&is_numeric($cell['value'])?'':$cell['value'])))?>"><span class="value"><?=bh($calc['cells'][$ref]['display']??'')?></span><?php else:?><span class="value"><?=bh($calc['cells'][$ref]['display']??'')?></span><?php endif;?></<?=$tag?>>
<?php endforeach;?></tr><?php endfor;?></tbody></table></main>
<footer class="flex items-center justify-between gap-2 w-full">
 <div class="min-w-0"><?=bh($s['name'].'!'.$renderedRange)?> · <span id="fit-status">Report table</span> · <span id="cell-kind">Formula cells protected</span></div>
 <div class="report-draft flex items-center justify-end gap-2 text-right text-xs text-slate-600 dark:text-slate-300"><div class="report-footer-notices flex min-w-0 flex-wrap items-center justify-end gap-2"><span id="coop-sync-status" role="status" class="text-red-700 dark:text-red-400"><?=bh($reportSql['coopSyncWarning']??'')?></span><span id="restore-notice" role="status" class="rounded-md bg-emerald-50 px-2 py-1 text-emerald-900 empty:absolute empty:p-0 data-[error]:bg-red-50 data-[error]:text-red-900 dark:bg-emerald-950 dark:text-emerald-100 dark:data-[error]:bg-red-950 dark:data-[error]:text-red-100"></span><button id="undo-restore" class="rounded-md border border-slate-300! px-2! py-1! font-semibold focus-visible:ring-2 focus-visible:ring-blue-600 dark:border-slate-600!" type="button" hidden>Undo Restore</button><button id="report-retry" type="button" hidden>Retry</button></div><div class="report-save-state flex min-w-0 flex-wrap items-center justify-end gap-x-2 gap-y-1">
  <span id="status" class="inline-flex items-center gap-1.5" role="status">
   <span class="report-status-icon size-3.5" aria-hidden="true">
    <?php foreach(['saved'=>'circle-check','unsaved'=>'sync','pending'=>'circle-alert','loading'=>'spinner'] as $state=>$icon):?>
    <span data-report-icon="<?=$state?>" hidden><?=ui_icon($icon)?></span>
    <?php endforeach;?>
   </span>
   <span id="report-status-primary" class="font-medium"></span>
   <span id="report-status-separator" aria-hidden="true" hidden>&middot;</span>
   <span id="report-status-secondary" class="text-slate-500 dark:text-slate-400"></span>
  </span>
  <time id="report-saved-at" class="shrink-0 text-slate-500 dark:text-slate-400" hidden></time>
  <span id="report-status-detail" role="status"><?=$soldUnresolved?'Total KWH Sold is unavailable.':($soldFallback?'Total KWH Sold uses the last valid SQL values.':'')?></span>
 </div></div>
 <div hidden><span id="report-warning-count"></span><span id="report-error-count" hidden></span><ul id="warnings"></ul></div>
</footer>
<div id="report-loading-overlay" class="fixed inset-0 flex items-center justify-center bg-black/60 backdrop-blur-sm" role="status" aria-live="polite" hidden>
 <div class="report-loading-card flex flex-col items-center rounded-2xl text-center shadow-2xl">
  <div class="report-loading-spinner animate-spin" aria-hidden="true"></div>
  <h2 id="loading-title" class="text-lg font-semibold">Loading GENSTAT Report</h2>
  <p id="loading-period"></p>
 </div>
</div>
<?php require __DIR__.'/partials/sql-settings.php';?>
<?php require __DIR__.'/partials/settings-security.php';?>
<script defer src="assets/settings-security.js"></script>
<?php require __DIR__.'/partials/recovered-sales.php'; require __DIR__.'/partials/coop-monitoring.php'; ?>
<dialog id="report-confirmation" class="fixed inset-0 m-auto w-[min(460px,92vw)] rounded-xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-black/60 dark:border-gs-border dark:bg-gs-surface dark:text-gs-text" aria-labelledby="report-confirmation-title" aria-describedby="report-confirmation-message report-confirmation-warning report-confirmation-detail">
 <form method="dialog">
  <h2 id="report-confirmation-title" class="m-0 text-lg font-semibold">Confirm report action</h2>
  <p id="report-confirmation-message" class="my-3"></p>
  <p id="report-confirmation-warning" class="my-3 items-start gap-2 rounded-md bg-amber-50 p-3 text-amber-900 not-hidden:flex dark:bg-amber-950 dark:text-amber-100" hidden><svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.8 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 3.8a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4m0 4h.01"/></svg><span>Any unsaved manual changes to affected cells will be replaced.</span></p>
  <p id="report-confirmation-detail" class="my-3" hidden></p>
  <dl id="report-confirmation-recovery" class="my-4 not-hidden:grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 rounded-md bg-slate-100 p-3 text-sm dark:bg-slate-700" hidden>
   <dt>Total KWH Used</dt><dd class="m-0 text-right tabular-nums"></dd>
   <dt>Total KWH Paid</dt><dd class="m-0 text-right tabular-nums"></dd>
   <dt>Total Remaining KWH</dt><dd class="m-0 text-right tabular-nums"></dd>
   <dt>Breakdown entries</dt><dd class="m-0 text-right tabular-nums"></dd>
  </dl>
  <div class="flex flex-wrap justify-end gap-2">
   <button value="cancel" class="h-9 rounded-md px-4! text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50" autofocus>Cancel</button>
   <button value="confirm" class="h-9 rounded-md border-transparent! bg-blue-700! dark:bg-[var(--gs-sql-bg)]! dark:text-gs-text! dark:enabled:hover:bg-[var(--gs-total-bg)]! dark:disabled:bg-[var(--gs-header)]! dark:disabled:text-[var(--gs-text-muted)]! dark:data-[restore]:bg-[var(--gs-error-bg)]! dark:data-[restore]:hover:bg-[var(--gs-error-bg)]! px-4! text-sm font-semibold disabled:opacity-50 text-white! transition-colors hover:bg-blue-800! focus-visible:ring-2 focus-visible:ring-blue-600 data-[restore]:bg-red-700! data-[restore]:hover:bg-red-800!">Continue</button>
  </div>
 </form>
</dialog>
<dialog id="report-formula-history-dialog" class="fixed inset-0 m-auto w-[min(540px,92vw)] rounded-xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-black/60 dark:border-gs-border dark:bg-gs-surface dark:text-gs-text" aria-labelledby="report-formula-history-title"><form method="dialog"><h2 id="report-formula-history-title" class="m-0 text-lg font-semibold">Formula Edit History</h2><p id="report-formula-history-empty">No manual formula changes have been recorded.</p><ol id="report-formula-history-list" class="space-y-3 break-words p-0"></ol><button autofocus class="rounded-md focus-visible:ring-2">Close</button></form></dialog>
<script type="application/json" id="report-data"><?=json_encode(['recoveredSales'=>$calc['recoveredSales'],'total'=>(object)$total,'sqlTargets'=>(object)$reportSql['sqlTargets'],'coopSyncWarning'=>$reportSql['coopSyncWarning'],'coopDiagnostics'=>$reportSql['coopDiagnostics']??null,'sqlSources'=>(object)qs_verified_value_sources($l,$draft['values'],$draft['sqlSources']),'preview'=>(object)$preview,'previewToken'=>qs_period_preview_token($l,$preview,$total),'workingId'=>$workingId,'snapshotRevision'=>$snapshotRevision,'savedAt'=>$snapshot['savedAt']??null,'periods'=>$months,'csrf'=>base_report_csrf($month),'month'=>$month,'hash'=>$l['sha256'],'revision'=>$draft['revision'],'values'=>(object)$draft['values'],'formulas'=>(object)$draft['formulas'],'sqlReplacements'=>(object)$draft['sqlReplacements'],'metadata'=>array_map(fn($c)=>$c['metadata'],$s['cells']),'formulaAudit'=>base_report_formula_audit($l,$draft),'warnings'=>$calc['warnings'],'errors'=>$calc['errors']]+base_sql_manual_public($l,$context['manual']),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?></script><script src="assets/formula-references.js"></script><script src="assets/base-reference-highlights.js"></script><script src="assets/edit-history.js"></script><script src="assets/worksheet-keys.js"></script><script src="assets/base-report.js"></script><script src="assets/sql-settings.js"></script><script src="assets/coop-registered-accounts.js"></script><script src="assets/coop-phase1.js"></script><script src="assets/recovered-sales.js"></script><script src="assets/coop-monitoring.js"></script></body></html>
