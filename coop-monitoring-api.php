<?php
declare(strict_types=1);
require_once __DIR__.'/lib/coop-summary.php';
require_once __DIR__.'/lib/settings-security.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try{
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
  header('Allow: POST');
  throw new RuntimeException('Use POST.',405);
 }
 settings_session_start();
 $raw=file_get_contents('php://input',false,null,0,4097);
 if($raw===false||strlen($raw)>4096)throw new RuntimeException('Invalid report context.',400);
 $body=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 if(!is_array($body)||array_diff(array_keys($body),['month','csrf','hash','workingId','snapshotRevision']))
  throw new RuntimeException('Invalid report context.',400);
 $month=$body['month']??null;
 if(!base_report_valid_month($month)||$month!==($_SESSION['baseReportMonth']??null)||
    empty($_SESSION['baseCsrf'])||!is_string($body['csrf']??null)||!hash_equals(base_report_csrf($month),$body['csrf']))
  throw new RuntimeException('Invalid report context.',403);
 $layout=base_report_layout();
 $layout['reportMonth']=$month;
 if(!is_string($body['hash']??null)||!hash_equals($layout['sha256'],$body['hash']))
  throw new RuntimeException('Reopen the reporting period.',409);
 $working=monthly_snapshot_get_working($layout,$body['workingId']??null);
 if($working===null)
  throw new RuntimeException('Invalid report context.',403);
 session_abort();
 $snapshot=monthly_snapshot_read($month,$layout);
 if(($body['snapshotRevision']??null)!==$working['revision']||$working['revision']!==($snapshot['revision']??0))
  throw new RuntimeException('Reopen the reporting period.',409);
 $layout['coopAreaTargets']=coop_summary_targets($layout);
 echo json_encode(coop_monitoring_response($layout,$working,$snapshot),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(Throwable $e){
 if(session_status()===PHP_SESSION_ACTIVE)session_abort();
 $status=(int)$e->getCode();
 if(!in_array($status,[400,403,405,409],true))$status=400;
 http_response_code($status);
 echo json_encode(['error'=>'COOP Consumption details could not be verified.']);
}
