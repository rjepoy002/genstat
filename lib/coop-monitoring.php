<?php
declare(strict_types=1);

function coop_monitoring_status(string $reason): string {
 return match(true){
  str_contains(strtolower($reason),'different reporting month')=>'Period Error',
  $reason==='Account not found'=>'Account Not Found',
  in_array($reason,['Multiple active account matches','Canonical account already registered'],true)=>'Account Error',
  $reason==='Duplicate billing records.'=>'Billing Error',
  in_array($reason,['Incomplete billing data','Invalid billing data.','Invalid COOP billing source.'],true)=>'Invalid Billing',
  default=>'Retrieval Error',
 };
}

function coop_monitoring_dataset(string $month,array $rows,array $areas,array $diagnostics,bool $billingFailed): array {
 foreach($rows as &$row)$row['area']=$areas[$row['areaId']]['name']??null;
 unset($row);
 return ['month'=>$month,'rows'=>$rows,'complete'=>!$billingFailed&&!array_filter($diagnostics,fn($area)=>!$area['calculationSuccessful']),
  'fallbackCells'=>array_keys(array_filter($diagnostics,fn($area)=>$area['fallbackUsed']))];
}

function coop_monitoring_response(array $layout,array $working,?array $snapshot): array {
 $context=$working['context'];
 $data=$context['coopMonitoring']??null;
 $month=base_report_month($layout);
 if(($data['month']??null)!==$month)$data=null;
 $saved=$snapshot!==null&&$data===($snapshot['context']['coopMonitoring']??null);
 $refs=array_fill_keys(array_values($layout['coopAreaTargets']),true);
 return ['month'=>$month,'dataset'=>$data,'saved'=>$saved,
  'manual'=>array_keys(array_intersect_key($context['manual']['overrides']??[],$refs))];
}
