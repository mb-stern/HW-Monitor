<?php
// Run with php -d zend.assertions=1 -d assert.exception=1 tests/smoke.php
class IPSModuleStrict {
    public int $InstanceID = 1;
    public array $props = ['Mode'=>'local','LocalSensors'=>'[]','CheckLibre'=>false, 'IPAddress'=>'0.0.0.0','Port'=>8085,'SelectedSensors'=>'[]',
        'SSHKey'=>'','KnownHosts'=>'','SSHPort'=>22, 'SSHUser'=>'hwmonitor'];
    public array $values = [];
    public array $buffers = [];
    public function GetBuffer($k){return $this->buffers[$k] ?? '';}
    public function SetBuffer($k,$v){$this->buffers[$k]=$v;}
    public function RegisterVariableInteger(...$a){}
    public function RegisterVariableFloat(...$a){}
    public function RegisterVariableString(...$a){}
    public function RegisterVariableBoolean(...$a){}
    public function ReadPropertyBoolean($n){return $this->props[$n];}
    public function ReadPropertyString($n){ return $this->props[$n]; }
    public function ReadPropertyInteger($n){ return $this->props[$n]; }
    public function SetValue($k,$v){ $this->values[$k]=$v; }
    public function SendDebug($k,$v,$f){ echo "$k $v\n"; }
}
function IPS_GetKernelStartTime(){return time()-3661;}
function IPS_GetKernelVersion(){return '8.1';}
function IPS_GetKernelDirSpace(){return ['Total'=>1000,'Free'=>600,'Available'=>555];}
function Sys_GetCPUInfo(){return ['CPU_0'=>15,'CPU_1'=>55,'CPU_AVG'=>91];}
function Sys_GetMemoryInfo(){return ['TOTALPHYSICAL'=>8000,'AVAILPHYSICAL'=>2000];}
function Sys_GetProcessInfo(){return ['IPS_NUMTHREADS'=>18,'PROCESSCOUNT'=>32];}
function Sys_GetHardDiskInfo(){return [
    ['LETTER'=>'/tmp','TOTAL'=>0,'FREE'=>0],
    ['LETTER'=>'c:/','TOTAL'=>200,'FREE'=>50],
    ['LETTER'=>'/','TOTAL'=>500,'FREE'=>300],
    'NUMDRIVES'=>3
];}
function Sys_GetNetworkInfo(){return [['IP'=>'10.0.1.7','MAC'=>'01:02:03:04:05:06','InTotal'=>$GLOBALS['inBytes'] ?? 12345,'OutTotal'=>9999]];}
function Sys_GetBattery(){return ['HasBattery'=>true,'BatteryLevel'=>88,'BatteryRemainingTime'=>-1];}
function IPS_GetProperty($id,$key){if ($key==='IncludeOverview') return $id!==($GLOBALS['excluded'] ?? 0); return $key==='Mode' ? [1=>'local',2=>'linux',3=>'windows',4=>'overview'][$id] : 30;}
function IPS_GetName($id){return [1=>'Symcon · Windows',2=>'Linux <NAS>',3=>'Büro-PC'][$id];}
function IPS_GetInstanceListByModuleID($id){return [1,2,3,4];}
function HW_Snapshot($id){
    return json_encode(['at'=>time()-($id===3?200:1),'error'=>'','metrics'=>[
        ['CPU', $id*12.5], ['RAM', 33+$id*9], ['Systemlaufwerk', 94-$id*3], ['Betriebszeit','4 T 03 h 07 min']
    ]]);
}
require __DIR__.'/../HW Monitor/module.php';
$m = new HWMonitor();
$form = json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
assert(count(array_column($form['elements'],null,'name')['Mode']['options'])===5);
$list=array_column($form['elements'],null,'name')['LocalSensors']['values'];
assert(count($list)>25);
assert($m->Update());
assert($m->values['CPU']===35.0 && $m->values['RAM']===75.0 && $m->values['Uptime']===3661);
assert(!isset($m->values['Core0']));
$probe=new ReflectionMethod($m,'localMetrics');
assert($probe->invoke($m,false,'C:/')['Disk']['value']===75.0);
assert($probe->invoke($m,false,'/')['Disk']['value']===40.0);
$net=json_decode($m->buffers['NetCounters'],true);
$net['time']=microtime(true)-10;
$m->buffers['NetCounters']=json_encode($net);
$GLOBALS['inBytes']=1262345;
$metrics=$probe->invoke($m,false);
assert(!isset($metrics['BatteryRemainingTime']));
assert(abs($metrics[array_values(preg_grep('/InTotalRate$/',array_keys($metrics)))[0]]['value']-1)<0.02);
foreach ($list as &$item) {
    $item['variable']=$item['ident']==='Core0';
    $item['tile']=$item['ident']==='BatteryLevel';
}
unset($item);
$m->props['LocalSensors']=json_encode($list);
assert($m->Update());
assert($m->values['Core0']===15.0 && !isset($m->values['BatteryLevel']));
assert(str_contains($m->values['Dashboard'],'Akku') && !str_contains($m->values['Dashboard'],'Symcon-Laufzeit'));
$m->props['Mode']='libre';
$m->buffers['LastLibreInfo']=(string)time();
assert(!$m->Update());
assert(str_contains($m->values['Dashboard'],'Sensoren auswählen'));
$m->buffers['ReleaseInfo']=json_encode(['latest'=>'0.9.6','at'=>time()]);
$remember=new ReflectionMethod($m,'rememberLibre');
$remember->invoke($m,['Version'=>'0.9.5']);
assert(str_contains($m->LibreVersion(),'Update 0.9.6'));
$remember->invoke($m,['Version'=>'0.9.10']);
assert(str_contains($m->LibreVersion(),'aktuell'));
$remember->invoke($m,[]);
assert(str_contains($m->LibreVersion(),'Unbekannt'));
$m->props['Mode']='overview';
$m->InstanceID=4;
assert($m->Update());
$html=$m->values['Dashboard'];
assert(str_contains($html,'2 / 3 OK') && str_contains($html,'&lt;NAS&gt;') && str_contains($html,'veraltet'));
if (isset($argv[1])) file_put_contents($argv[1], '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:5%;background:#0b1320;color:white;font:14px system-ui"><p>HW Monitor 3.0 · Beispieldaten</p>'.$html);
$cmd=new ReflectionMethod($m,'probeCommand');
foreach (['127.0.0.1','localhost','10.0.1.7'] as $self) {
    $m->props['IPAddress']=$self;
    try { $cmd->invoke($m,'windows'); throw new Exception('Local SSH accepted'); }
    catch (RuntimeException $e) { assert(str_contains($e->getMessage(),'Symcon-Server')); }
}
$m->props['IPAddress']='-oProxyCommand=bad';
try { $cmd->invoke($m,'linux'); throw new Exception('Invalid host accepted'); } catch (RuntimeException $e) {}
$m->props['IPAddress']='nas.home';
$m->props['SSHKey']=$m->props['KnownHosts']=__FILE__;
if (!str_contains(__FILE__,' ')) {
    foreach (['linux','windows'] as $mode) {
        $args=$cmd->invoke($m,$mode);
        assert(in_array('StrictHostKeyChecking=yes',$args,true));
        assert(in_array('hwmonitor@nas.home',$args,true));
        assert(str_contains(end($args),$mode==='windows' ? '-EncodedCommand' : '/bin/sh'));
    }
}
echo "Smoke OK\n";

$GLOBALS['excluded']=2;
assert($m->Update());
assert(str_contains($m->values['Dashboard'],'1 / 2 OK') && !str_contains($m->values['Dashboard'],'NAS'));
