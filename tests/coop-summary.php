<?php
declare(strict_types=1);

// Run through tools/run-tests.cjs, which copies the workbook and uses empty storage.
$root=dirname(__DIR__);
if(!str_starts_with(basename($root),'genstat-test-runner-')||
   realpath(dirname($root))!==realpath(sys_get_temp_dir()))
 throw new RuntimeException('Run this test through the isolated standard test runner.');
require $root.'/lib/coop-phase1.php';
require $root.'/lib/coop-registered-accounts.php';
require $root.'/lib/base-report-restore.php';
require $root.'/lib/base-report-export.php';

// Substitute remote I/O only. Run report orchestration, storage, calculation and
// restore against the copied workbook and real temporary report files.
$source=file_get_contents($root.'/lib/coop-summary.php');
$source=strtr($source,[
 'qs_period_preview('=>'fixture_sql_preview(',
 'coop_secret_location('=>'fixture_secret_location(',
 'coop_read_settings('=>'fixture_settings(',
 "qs_db('writer')"=>'fixture_writer()',
 'coop_registered_month('=>'fixture_billing(',
 'coop_registered_areas('=>'fixture_areas(',
]);
file_put_contents($root.'/lib/coop-summary.php',$source);
require $root.'/lib/coop-summary.php';

const MONTH='202611';
const PRIOR='202610';
const COOP='coop-registered-accounts';

function fixture_sql_preview(array $layout,bool $onlyTotal,bool $strict): array {
 return ['total'=>[],'values'=>['B25'=>'7.25'],'sqlTargets'=>['B25'=>'adjustments'],
  'configuredRows'=>[25],'sqlWarnings'=>[],
  'matchedRows'=>[['changes'=>['B25'=>['value'=>'7.25','formulaReplacement'=>false]]]]];
}
function fixture_secret_location(): array {return ['fixture','fixture'];}
function fixture_settings(string $path,string $key): array {return ['connection'=>['type'=>'https']];}
function fixture_writer(): object {return new class {function close(): void {}};}
function fixture_areas(): array {return [1=>['name'=>'Main'],4=>['name'=>'Araceli'],20=>['name'=>'Dumaran']];}
function fixture_billing(object $db,array $connection,string $month,bool $verifyEmpty,bool $persist): array {
 if($month!==($GLOBALS['fixtureMonth']??MONTH))throw new LogicException('Unexpected request month.');
 return [$GLOBALS['fixtureAccounts'],false,$GLOBALS['fixtureBillingFailed']??false];
}

function same(string $id,mixed $actual,mixed $expected): void {
 if($actual!==$expected)
  throw new RuntimeException($id.' expected '.json_encode($expected).' but got '.json_encode($actual));
 echo 'PASS '.$id.' '.json_encode($actual,JSON_THROW_ON_ERROR).PHP_EOL;
}
function account(int $area,string $code,?string $amount,string $billing='',string $status=''): array {
 return ['ID'=>$code,'GenstatAreaID'=>$area,'AcctCode'=>$code,'AcctNo'=>'number-'.$code,'kwh'=>$amount,
  'status'=>$status,'billingStatus'=>$billing,'billingMonth'=>$amount===null?null:MONTH,
  'allowBillingFallback'=>true];
}
function mocked_month(array $items,array $changes=[]): array {
 return coop_https_month([],['A','B'],MONTH,function($connection,$body)use($items,$changes){
  if($body!==['action'=>'monthly_consumption','ReportMonth'=>MONTH,'accounts'=>['A','B']])
   throw new LogicException('Invalid request body.');
  return $changes+['success'=>true,'ReportMonth'=>MONTH,'data'=>$items];
 });
}
function verify_fallback(array $layout,array $accounts,string $reason): array {
 $GLOBALS['fixtureAccounts']=$accounts;
 $GLOBALS['fixtureBillingFailed']=true;
 $result=base_report_sql($layout);
 if(!str_contains($result['coopSyncWarning']??'',$reason))throw new RuntimeException('Missing failure reason.');
 $GLOBALS['fixtureBillingFailed']=false;
 return $result;
}

$_SESSION=['baseCsrf'=>'synthetic-test-csrf'];
$layout=base_report_layout();
$layout['reportMonth']=MONTH;
$layout['coopAreaTargets']=coop_summary_targets($layout);
$layout['recoveryState']=['records'=>[],'audit'=>[]];
$targets=$layout['coopAreaTargets'];
$sum=fn($accounts,$previous=[],$numbers=[])=>coop_summary_values($targets,$accounts,$previous,$numbers,MONTH);
$missing=account(1,'B',null,'No billing record');
$main=account(1,'A','100.00');
$zero=account(1,'A','0.00');
$areaFour=account(4,'37-0307-0071','146.00');
$areaTwenty=account(20,'41-0418-0055',null,'No billing record');

same('T01 positive sum',$sum([$main,account(1,'B','200.00')])[0]['B26'],'300.00');
same('T02 valid and missing',$sum([account(1,'A','146.00'),$missing])[0]['B26'],'146.00');
same('T03 two missing',$sum([$missing,account(1,'C',null,'No billing record')])[0]['B26'],'0.00');
$zeroAndMissing=$sum([$zero,$missing]);
same('T04 billed zero and missing',[$zeroAndMissing[0]['B26'],$zeroAndMissing[4]['B26']['zeroBillingAccounts'],
 $zeroAndMissing[4]['B26']['missingBillingAccounts']],['0.00',1,1]);
same('T05 missing between valid accounts',$sum([$main,$missing,account(1,'C','200.00')])[0]['B26'],'300.00');
same('T06 decimal sum',$sum([account(1,'A','100.25'),account(1,'B','200.35')])[0]['B26'],'300.60');
$syntheticMain=array_map(fn($n)=>account(1,'S'.$n,sprintf('%d.00',$n)),range(1,21));
$syntheticMain[]=$missing;
same('T07 synthetic 22-account Main',$sum($syntheticMain)[0]['B26'],'231.00');

$fixtureAccounts=[$areaFour,$areaTwenty];
$reproduction=base_report_sql($layout);
$area=$reproduction['coopDiagnostics']['areas']['J26'];
same('T08 November Araceli and Dumaran',[
 $reproduction['total']['J26'],$reproduction['sqlTargets']['J26'],$area['missingBillingAccounts'],
 $area['failedAccounts'],$area['calculationSuccessful'],$reproduction['coopSyncWarning'],$area['fallbackUsed'],
],['146.00',COOP,1,0,true,null,false]);

$priorLayout=array_replace($layout,['reportMonth'=>PRIOR]);
$fixtureMonth=PRIOR;
$fixtureAccounts=[array_replace($main,['kwh'=>'12345.00','billingMonth'=>PRIOR])];
base_report_sql($priorLayout);
$fixtureMonth=MONTH;
$fixtureAccounts=[account(1,'A',null,'No billing record')];
same('T09 October history not reused',base_report_sql($layout)['total']['B26'],'0.00');
$fixtureAccounts=[$main,$missing];
base_report_sql($layout);
$fixtureAccounts=[account(1,'A','25.00'),$missing];
same('T10 newly calculated area beats same-month history',base_report_sql($layout)['total']['B26'],'25.00');
same('T11 numeric billed zero',$sum([$zero])[0]['B26'],'0.00');
same('T12 all missing retains numeric zero',$sum([$missing])[0]['B26'],'0.00');
foreach(['T13'=>'Account not found','T14'=>'Multiple active account matches'] as $id=>$reason){
 $result=$sum([$main,account(1,'B',null,$reason,$reason)],['B26'=>'999.00'],['B26'=>['number-A','number-B']]);
 same($id.' resolution failure',[$result[0]['B26'],$result[4]['B26']['failures']], [null,[$reason=>1]]);
}

$one=['AcctCode'=>'A','AcctNo'=>'01','AccountName'=>null,'status'=>'ok','KWH'=>'100.00','BillMonth'=>MONTH];
$two=['AcctCode'=>'B','AcctNo'=>'02','AccountName'=>null,'status'=>'no_billing_record','KWH'=>null,'BillMonth'=>null];
same('T15 invalid numeric KWH',mocked_month([array_replace($one,['KWH'=>'invalid']),$two])[1],true);
same('T16 duplicate billing record',coop_registered_amount(['records'=>2,'validRecords'=>2,'kwh'=>'100.00']),
 [null,'Incomplete billing data']);
same('T17 null KWH is not missing billing',coop_registered_amount(['records'=>1,'validRecords'=>0,'kwh'=>null]),
 [null,'Incomplete billing data']);

$outage=account(1,'A',null,'Unable to retrieve data','Unable to retrieve data');
$outage['failureReason']='API request timed out.';
$freshWithMissing=account(1,'B',null,'No billing record');
$fallback=verify_fallback($layout,[$outage,$freshWithMissing],'API request timed out.');
same('T18 verified same-month fallback during timeout',[$fallback['total']['B26'],
 $fallback['coopDiagnostics']['areas']['B26']['fallbackUsed']],[ '25.00',true]);
$validatedFailure=array_replace($outage,['allowBillingFallback'=>false,
 'failureReason'=>'API billing data belongs to a different reporting month.']);
$unavailable=verify_fallback($layout,[$validatedFailure,$freshWithMissing],'different reporting month');
same('validation failure cannot reuse history',[$unavailable['total']['B26'],
 str_contains($unavailable['coopSyncWarning'],'Using verified values')],[null,false]);
$failedLayout=monthly_snapshot_layout($layout,monthly_snapshot_context($layout,$unavailable,$layout['recoveryState']));
$failedCalculation=base_report_calculate($failedLayout,[],[],[],$unavailable['total']);
same('unresolved COOP error propagates to the consolidated total',$failedCalculation['cells']['Q26']['error'],'#N/A');
$auth=coop_https_month([],['A'],MONTH,fn()=>coop_https_response(401,'{}'));
same('T19 authentication error retained',[$auth[1],$auth[0]['A']['failureReason']],
 [true,'Invalid API key or access denied.']);
same('T20 malformed JSON rejected',coop_https_month([],['A'],MONTH,fn()=>coop_https_response(200,'{'))[1],true);
same('T21 wrong envelope rejected',mocked_month([$one,$two],['ReportMonth'=>PRIOR])[1],true);
same('T22 wrong item period rejected',mocked_month([array_replace($one,['BillMonth'=>PRIOR]),$two])[1],true);
same('T23 missing batch item rejected',mocked_month([$one])[1],true);
same('T24 duplicate batch item rejected',mocked_month([$one,$one])[1],true);
$ambiguous=$two;
unset($ambiguous['status'],$ambiguous['BillMonth']);
same('T25 legacy ambiguous null is rejected',mocked_month([$one,$ambiguous])[1],true);
[$legacy,$legacyFailed]=mocked_month([array_diff_key($one,['BillMonth'=>true]),$two]);
same('legacy contract still supports explicit missing billing',[$legacyFailed,$legacy['B']['billingStatus']],
 [false,'No billing record']);
$unverified=account(1,'A','100.00');
unset($unverified['billingMonth']);
same('legacy numeric result is usable but not fallback eligible',[$sum([$unverified])[0]['B26'],
 isset($sum([$unverified])[3]['B26'])],['100.00',false]);

$current=['draftRevision'=>0,'values'=>[],'formulas'=>[],'sqlReplacements'=>[],'sqlSources'=>[],
 'preview'=>[],'total'=>[]];
$draft=base_report_read_draft($layout);
$fixtureAccounts=[$areaFour,$areaTwenty,$missing];
$restored=json_decode(base_report_restore($layout,$draft,$current,false,null),true,512,JSON_THROW_ON_ERROR);
same('T26 strict restore with missing bills',[$restored['total']['J26'],$restored['total']['B26'],$restored['coopSyncWarning']],
 ['146.00','0.00',null]);
$fixtureAccounts=[$outage];$fixtureBillingFailed=true;
$draft=base_report_read_draft($layout);
try{
 base_report_restore($layout,$draft,$current,false,null);
 throw new RuntimeException('Strict restore accepted a retrieval failure.');
}catch(QuerySettingsError $e){
 same('T27 strict restore still rejects API failure',str_contains($e->getMessage(),'API request timed out.'),true);
}
$fixtureBillingFailed=false;
same('T28 calculated zero is an SQL target',[$restored['sqlTargets']['B26'],
 $restored['sqlLatest']['B26'],$restored['calculation']['cells']['B26']['display']],[COOP,'0.00','0.00']);

$context=['total'=>$restored['total'],'sqlTargets'=>$restored['sqlTargets'],'coopDiagnostics'=>$restored['coopDiagnostics'],
 'manual'=>base_sql_manual_state($layout),'recovery'=>$layout['recoveryState']];
$working=monthly_snapshot_layout($layout,$context);
$working['monthlySnapshotWorking']=true;
$calculate=fn($manual)=>base_report_calculate(array_replace($working,['sqlManualState'=>$manual]),[],[],[],$restored['total']);
$edit=base_sql_manual_edit($working,'edit-sql-manual','B26',['content'=>'12.50'],COOP,'0.00',$calculate);
same('T29 manual override',[$edit['calculation']['cells']['B26']['display'],$edit['sqlManualOverrides']->B26['period']],
 ['12.50',MONTH]);
$working['sqlManualState']['overrides']=(array)$edit['sqlManualOverrides'];
$undo=base_sql_manual_edit($working,'undo-sql-manual','B26',['editToken'=>$edit['editToken']],null,null,$calculate);
same('T30 undo reveals latest calculated SQL zero',[$undo['calculation']['cells']['B26']['display'],(array)$undo['sqlManualOverrides']],
 ['0.00',[]]);
same('T31 consolidated total',$restored['calculation']['cells']['Q26']['value'],146);
$working['sqlManualState']['overrides']=(array)$undo['sqlManualOverrides'];
$export=base_report_export($working,$restored['values'],[],[],$restored['calculation'],$restored['total']);
$part=$layout['sheets'][0]['path'];
$exportPath=$root.'/storage/test-coop-export.xlsx';
file_put_contents($exportPath,$export);
$exportDocument=xml_doc(zip_text(zip_read($exportPath),$part));
$exported=xml_path($exportDocument);
same('T31 Excel export retains numeric COOP zero and total',[
 $exported->evaluate('string(//s:c[@r="B26"]/s:v)'),$exported->evaluate('string(//s:c[@r="Q26"]/s:v)'),
 $exported->evaluate('count(//s:c[@r="Q26"]/s:f)'),
],['0.00','146',1.0]);

$snapshotState=['draftRevision'=>$draft['revision'],'values'=>[],'formulas'=>[],'sqlReplacements'=>[],'sqlSources'=>[],
 'formulaDefinitions'=>[],'calculation'=>$restored['calculation'],'context'=>$context];
foreach(['T32'=>$priorLayout,'T33'=>$layout] as $id=>$savedLayout){
 $month=$savedLayout['reportMonth'];
 $state=$snapshotState;
 if($id==='T32')unset($state['context']['coopDiagnostics']);
 $snapshot=monthly_snapshot_save($savedLayout,0,$state);
 $file=monthly_snapshot_path($month);
 $hash=hash_file('sha256',$file);
 $GLOBALS['fixtureMonth']='never-called-for-snapshot';
 [$savedContext,$calculation]=monthly_snapshot_load($savedLayout,[],monthly_snapshot_read($month,$savedLayout));
 same($id.' snapshot replay unchanged',[$calculation['cells']['J26']['display'],hash_file('sha256',$file)===$hash],['146.00',true]);
 same($id.' legacy cache compatibility is limited to older saved contexts',
  monthly_snapshot_layout($savedLayout,$savedContext,true)['legacyCoopSnapshot'],$id==='T32');
}
$fixtureMonth=MONTH;
same('T34 switching periods rejects a working ID from October',monthly_snapshot_get_working(
 $layout,monthly_snapshot_start_working($priorLayout,1,$context)),null);
same('T35 no enrollments preserves area zero',$sum([])[0]['J26'],'0.00');
same('T36 inactive account is excluded',$sum([account(1,'Z',null,'No active account','No active account')])[4]['B26']['inactiveAccounts'],1);
same('T37 exact decimals without rounding',$sum([account(1,'A','9007199254740992.25'),account(1,'B','0.35')])[0]['B26'],
 '9007199254740992.60');
$allAreas=array_map(fn($id)=>account($id,'AREA-'.$id,null,'No billing record'),array_keys($targets));
same('T38 all mapped cells apply the same rule',count(array_filter($sum($allAreas)[0],fn($value)=>$value==='0.00')),15);
$fixtureAccounts=$allAreas;
same('T39 missing-only has no warning',base_report_sql($layout)['coopSyncWarning'],null);
same('T40 unrelated SQL row restored and calculated',[$restored['sqlTargets']['B25'],$restored['values']['B25']],
 ['adjustments','7.25']);

$stale=['latest'=>['B26'=>['value'=>'12345.00','source'=>COOP]],'overrides'=>[]];
$working['sqlManualState']=$stale;
same('generic latest cannot override a fresh zero',base_sql_manual_effective($working,['B26'=>'0.00']),['B26'=>'0.00']);
same('generic latest cannot fill an unavailable COOP cell',base_sql_manual_effective($working,['B26'=>null]),['B26'=>null]);
