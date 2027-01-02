<?php
// Run with php -d zend.assertions=1 -d assert.exception=1 tests/smoke.php
class IPSModuleStrict {
    public int $InstanceID = 1;
    public array $props = ['Mode'=>'local','DisplayName'=>'','ChartMinutes'=>60,'SSHCharts'=>'[]','LocalSensors'=>'[]','CheckLibre'=>false, 'IPAddress'=>'0.0.0.0','Port'=>8085,'SelectedSensors'=>'[]',
        'SSHKey'=>'','KnownHosts'=>'','SSHHostKey'=>'','SSHPort'=>22, 'SSHUser'=>'hwmonitor'];
    public array $values = [];
    public array $registered=[];
    public string $tile='';
    public function UpdateVisualizationValue($html){$this->tile=$html;}
    public function SetVisualizationType($type){$this->visualization=$type;}
    public int $visualization=0;
    public function RegisterPropertyBoolean(...$a){}
    public function RegisterPropertyString(...$a){}
    public function RegisterPropertyInteger(...$a){}
    public array $buffers = [];
    public function GetBuffer($k){return $this->buffers[$k] ?? '';}
    public function SetBuffer($k,$v){$this->buffers[$k]=$v;}
    public function RegisterVariableInteger(...$a){}
    public function RegisterVariableFloat(...$a){$this->registered[$a[0]]=$a[1];}
    public function RegisterVariableString(...$a){}
    public function RegisterVariableBoolean(...$a){}
    public function ReadPropertyBoolean($n){return $this->props[$n];}
    public function ReadPropertyString($n){ return $this->props[$n]; }
    public function ReadPropertyInteger($n){ return $this->props[$n]; }
    public function SetValue($k,$v){ $this->values[$k]=$v; }
    public function SendDebug($k,$v,$f){ echo "$k $v\n"; }
}
const INSTANCE_VISUALIZATION_TYPE_HTML=1;
function IPS_GetObjectIDByIdent($ident,$id){return $GLOBALS['testIDs'][$ident] ?? false;}
function IPS_VariableProfileExists($profile){return true;}
function IPS_GetVariableProfile($profile){return ['ProfileType'=>2];}
function IPS_GetKernelStartTime(){return time()-3661;}
function IPS_GetKernelVersion(){return $GLOBALS['kernelVersion'] ?? '8.1';}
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
function IPS_GetProperty($id,$key){if ($key==='DisplayName') return $GLOBALS['names'][$id] ?? '';if ($key==='IncludeOverview') return $id!==($GLOBALS['excluded'] ?? 0); return $key==='Mode' ? [1=>'local',2=>'linux',3=>'windows',4=>'overview'][$id] : 30;}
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
(new ReflectionMethod($m,'initView'))->invoke($m);
assert($m->visualization===1);
assert(!isset(array_column($form['elements'],null,'name')['Mode']));
$list=array_column($form['elements'],null,'name')['LocalSensors']['values'];
assert(count($list)>25);
assert($m->Update());
assert($m->values===[] && $m->registered===[]);
assert(!in_array(true,array_column($list,'variable'),true) && !in_array(false,array_column($list,'tile'),true));
$all=json_decode($m->Snapshot(),true)['metrics'];
assert(count($all)===count($list));
assert(substr_count($m->tile,'<h3>Arbeitsspeicher</h3>')===1 && substr_count($m->tile,'<h3>CPU-Kerne</h3>')===1);
assert(substr_count($m->tile,'<h3>Netzwerk · 10.0.1.7</h3>')===1 && str_contains($m->tile,'Empfang'));
assert(str_contains($m->tile,'35,0 %') && str_contains($m->tile,'75,0 %') && str_contains($m->tile,'01:01:01'));
foreach (['--accent-color','--content-color','--card-color','--chart-color','--font-size','--margin-top','--margin-side','--margin-bottom'] as $css) {
    assert(str_contains($m->GetVisualizationTile(),$css));
}
assert(!isset($m->values['Core0']));
$probe=new ReflectionMethod($m,'localMetrics');
assert($probe->invoke($m,false,'C:/')['Disk']['value']===75.0);
assert($probe->invoke($m,false,'/')['Disk']['value']===40.0);
assert($probe->invoke($m,false,'/')['Disk']['name']==='Systemlaufwerk /');
assert($probe->invoke($m,false,'C:/')['Disk']['name']==='Systemlaufwerk C:');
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
assert($m->values===['Core0'=>15.0]);
assert(substr_count($m->tile,'<article')===1);
assert(str_contains($m->tile,'Akku') && !str_contains($m->tile,'Symcon-Laufzeit'));
$m->props['Mode']='libre';
$m->buffers['ReleaseInfo']=json_encode(['latest'=>'0.9.6','at'=>time()]);
assert(!$m->Update());
assert(str_contains($m->tile,'IP-Adresse ist nicht gesetzt'));
$m->buffers['ReleaseInfo']=json_encode(['latest'=>'0.9.6','at'=>time()]);
$remember=new ReflectionMethod($m,'rememberLibre');
$remember->invoke($m,['Version'=>'0.9.5']);
assert($m->LibreVersion()==='0.9.5');
$remember->invoke($m,['Version'=>'0.9.10']);
assert($m->LibreVersion()==='0.9.10');
$remember->invoke($m,[]);
assert(str_contains($m->LibreVersion(),'Unbekannt'));
$m->props['Mode']='overview';
$m->InstanceID=4;
assert($m->Update());
$html=$m->tile;
assert(str_contains($html,'2 / 3 OK') && str_contains($html,'&lt;NAS&gt;') && str_contains($html,'veraltet'));
if (isset($argv[1])) file_put_contents($argv[1], '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:5%;background:#0b1320;color:white;font:14px system-ui"><p>HW Monitor 3.0 · Beispieldaten</p>'.$html);
$cmd=new ReflectionMethod($m,'probeCommand');
$m->props['IPAddress']='-oProxyCommand=bad';
try { $cmd->invoke($m,'linux'); throw new Exception('Invalid host accepted'); } catch (RuntimeException $e) {}
$m->props['IPAddress']='10.0.1.7';
$m->props['SSHKey']=$m->props['KnownHosts']=__FILE__;
if (!str_contains(__FILE__,' ')) {
    foreach (['linux','windows'] as $mode) {
        $args=$cmd->invoke($m,$mode);
        assert(in_array('StrictHostKeyChecking=yes',$args,true));
        assert(in_array('hwmonitor@10.0.1.7',$args,true));
        assert(str_contains(end($args),$mode==='windows' ? '-EncodedCommand' : '/bin/sh'));
    }
}
$pinned=$cmd->invoke($m,'windows','C:/Test Folder/host.tmp');
assert(in_array('GlobalKnownHostsFile=none',$pinned,true));
assert(in_array('UserKnownHostsFile="C:/Test Folder/host.tmp"',$pinned,true));
assert(in_array('StrictHostKeyChecking=yes',$pinned,true));
echo "Smoke OK\n";

$GLOBALS['excluded']=2;
assert($m->Update());
assert(str_contains($m->tile,'1 / 2 OK') && !str_contains($m->tile,'NAS'));

assert(str_contains($m->GetVisualizationTile(),'function handleMessage('));
assert(str_contains($m->GetVisualizationTile(),$m->tile));
assert(!isset($m->values['Dashboard']));

// Stub only the transports in this CLI process. Exercise the real form and measurement paths.
class FixtureHTTP {
    public $context;
    private string $data='';
    private int $at=0;
    public static int $checks=0;
    public function stream_open($path,$mode,$options,&$opened_path) {
        if (str_starts_with($path,'https://api.github.com/')) {
            self::$checks++;
            $this->data='{"tag_name":"v0.9.6"}';
            return true;
        }
        if ($path!=='http://10.0.1.7:8085/data.json') {return false;}
        $this->data=json_encode(['Text'=>'Sensor','Version'=>'0.9.5','Children'=>[
            ['Text'=>'Test <PC>','Children'=>[
                ['SensorId'=>'/cpu/load/0','Text'=>'CPU Total','Value'=>'62,5 %','Min'=>'10 %','Max'=>'79 %','Type'=>'Load'],
                ['SensorId'=>'/cpu/temp/1','Text'=>'Kern','Value'=>'48 °C','Type'=>'Temperature']
            ]]
        ]]);
        return true;
    }
    public function stream_read($count){$data=substr($this->data,$this->at,$count);$this->at+=strlen($data);return $data;}
    public function stream_eof(){return $this->at>=strlen($this->data);}
    public function stream_stat(){return [];}
}
foreach (['http','https'] as $scheme) {
    if (in_array($scheme,stream_get_wrappers(),true)) { stream_wrapper_unregister($scheme); }
    stream_wrapper_register($scheme,FixtureHTTP::class);
}
$m=new HWMonitor();
$m->props['Mode']='libre';
$m->props['IPAddress']='10.0.1.7';
assert($m->Update() && !$m->registered && !$m->values);
assert(str_contains($m->tile,'Auslastung') && !str_contains($m->tile,'Kern'));
$form=json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
$fields=array_column($form['elements'],null,'name');
$list=$fields['SelectedSensors']['values'];
assert(count($list)===2 && !isset($fields['Mode']));
assert(!str_contains(json_encode($form),'SSH') && !str_contains(json_encode($form),'CheckLibre'));
assert($m->LibreVersion()==='0.9.5');
assert(count(array_filter(array_column($list,'tile')))===1);
assert(!array_filter(array_column($list,'active')));
foreach ($list as &$entry) { $entry['active']=$entry['type']==='Load'; unset($entry['tile']); }
unset($entry);
$m->props['SelectedSensors']=json_encode($list);
assert($m->Update());
assert(FixtureHTTP::$checks===0);
assert(count($m->registered)===1 && reset($m->values)===62.5);
assert(str_contains($m->tile,'62,5 %') && str_contains($m->tile,'&lt;PC&gt;'));
assert(!str_contains($m->tile,'Kern'));
$independent=new HWMonitor();
$independent->props=$m->props;
foreach ($list as &$entry) { $entry['tile']=!$entry['active']; }
unset($entry);
$independent->props['SelectedSensors']=json_encode($list);
assert($independent->Update() && count($independent->registered)===1);
assert(str_contains($independent->tile,'Kern') && !str_contains($independent->tile,'62,5 %'));
echo "Libre and SDK OK\n";

$cfg=new ReflectionMethod($m,'configureTile');
$GLOBALS['kernelVersion']='10.0';
$cfg->invoke($m);
assert($m->visualization===1);
define('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN',2);
foreach (['8.1'=>1,'9.0'=>1,'9.1'=>2,'10.0'=>2] as $version=>$expected) {
    $GLOBALS['kernelVersion']=$version;
    $cfg->invoke($m);
    assert($m->visualization===$expected);
}
function AC_GetLoggingStatus($archive,$id){return $id===77;}
function AC_GetLoggedValues($archive,$id,$from,$to,$limit){
    return [['TimeStamp'=>$to-60,'Value'=>7],['TimeStamp'=>$to-120,'Value'=>4]];
}
$series=new ReflectionMethod($m,'attachTrends');
$draw=new ReflectionMethod($m,'sensorHTML');
$point=['CPU',0.0,'','trend',0.0,'%','CPU'];
$first=$series->invoke($m,[$point],100000)[0];
assert(str_contains($draw->invoke($m,$first),'zweiten Messwert'));
$point[1]=$point[4]=55.0;
$second=$series->invoke($m,[$point],100030)[0];
assert(count($second[8][0])===2 && str_contains($draw->invoke($m,$second),'<polyline'));
$next=$series->invoke($m,[$point],105000)[0];
assert(count($next[8][0])===1);
$GLOBALS['testIDs']['RAM']=77;
$point[6]='RAM';
$history=$series->invoke($m,[$point],105030)[0];
assert(count($history[8][0])===3);
assert(str_contains($draw->invoke($m,['RAM',64.0,'','gauge',64,'%','RAM']),'stroke-dasharray="64 100"'));
assert(str_contains($draw->invoke($m,['A','700 RPM','','bar',700,'RPM','A']),'class="rail"'));
assert(!str_contains($draw->invoke($m,['PC','Büro','','gauge',null,'','PC']),'<svg'));
$m->props['Mode']='windows';
$m->props['SSHCharts']='[{"ident":"CPU","style":"gauge"}]';
$ssh=sshCards($m,['CPU'=>50,'RAM'=>25,'Disk'=>70,'Uptime'=>10000]);
assert($ssh[0][3]==='gauge' && $ssh[1][3]==='bar');
$m->props['Mode']='libre';
$list=json_decode($m->props['SelectedSensors'],true);
foreach ($list as &$entry) { $entry['style']='gauge'; }
unset($entry);
$m->props['SelectedSensors']=json_encode($list);
assert($m->Update() && str_contains($m->tile,'class="dial"'));
$m->props['Mode']='local';
$m->props['LocalSensors']='[{"ident":"CPU","style":"trend","tile":true,"variable":true}]';
assert($m->Update());
assert(str_contains($m->tile,'reading trend'));
assert(str_contains($m->GetVisualizationTile(),'--accent-color'));
echo "Charts and fullscreen OK\n";

$m->props['DisplayName']='  Büro <West>  ';
$m->props['LocalSensors']='[{"ident":"CPU","style":"gauge","tile":true,"variable":true,"alias":"Rechenlast"}]';
assert($m->Update());
assert(str_contains($m->tile,'Büro &lt;West&gt;') && str_contains($m->tile,'Rechenlast'));
assert(str_contains($m->tile,'class="dial"'));
assert(str_contains($m->GetConfigurationForm(),'Rechenlast'));
$m->props['Mode']='linux';
$m->props['SSHCharts']='[{"ident":"CPU","style":"bar","alias":"SSH-Last"}]';
$ssh=sshCards($m,['CPU'=>50,'RAM'=>25,'Disk'=>70,'Uptime'=>10000]);
assert($ssh[0][0]==='SSH-Last' && $ssh[1][0]==='Arbeitsspeicher');
$m->props['Mode']='libre';
$entries=json_decode($m->props['SelectedSensors'],true);
foreach ($entries as &$r) { $r['alias']='Server & Last'; }
unset($r);
$m->props['SelectedSensors']=json_encode($entries);
assert($m->Update() && str_contains($m->tile,'Server &amp; Last'));
assert(str_contains($m->GetConfigurationForm(),'Server & Last'));
$m->props['DisplayName']='   ';
foreach ($entries as &$r) { $r['alias']=''; }
unset($r);
$m->props['SelectedSensors']=json_encode($entries);
assert($m->Update() && str_contains($m->tile,'Test &lt;PC&gt;') && str_contains($m->tile,'Symcon · Windows'));
$GLOBALS['names'][1]='Server am Fenster';
$m->props['Mode']='overview';
$m->InstanceID=4;
assert($m->Update() && str_contains($m->tile,'Server am Fenster'));
echo "Names OK\n";

function orderedList($instance,$key) {
    $form=json_decode($instance->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
    $list=array_column($form['elements'],null,'name')[$key];
    assert($list['changeOrder'] && !isset($list['sort']));
    return $list['values'];
}
$m->InstanceID=1;
$m->props['Mode']='libre';
$rows=array_reverse(orderedList($m,'SelectedSensors'));
foreach ($rows as &$r) { $r['active']=true; $r['tile']=true; }
unset($r);
$m->props['SelectedSensors']=json_encode($rows);
$reloaded=orderedList($m,'SelectedSensors');
assert(array_column($reloaded,'uid')===array_column($rows,'uid'));
assert(array_column($reloaded,'pos')===array_column($rows,'pos'));
assert($m->Update());
$names=array_column(json_decode($m->Snapshot(),true)['metrics'],0);
foreach ($rows as $i=>$r) { assert(str_contains($r['caption'],$names[$i])); }
$m->props['Mode']='local';
$m->props['LocalSensors']='[{"ident":"RAM","alias":"Zuerst","tile":true},{"ident":"CPU","alias":"Danach","tile":true}]';
assert(array_slice(array_column(orderedList($m,'LocalSensors'),'ident'),0,2)===['RAM','CPU']);
assert($m->Update());
assert(array_slice(array_column(json_decode($m->Snapshot(),true)['metrics'],0),0,2)===['Zuerst','Danach']);
foreach (['windows','linux'] as $mode) {
    $m->props['Mode']=$mode;
    $m->props['SSHCharts']='[{"ident":"Disk","alias":"SSD","style":"gauge"},{"ident":"RAM"}]';
    $rows=orderedList($m,'SSHCharts');
    assert(array_column($rows,'ident')===['Disk','RAM','CPU','Uptime']);
    $cards=sshCards($m,['CPU'=>50,'RAM'=>25,'Disk'=>70,'Uptime'=>10000]);
    assert($cards[0][0]==='SSD' && $cards[0][3]==='gauge' && $cards[0][1]===70);
}
echo "Sensor order OK\n";

function sshCards($m,$values) {
    $metrics=(new ReflectionMethod($m,'decodeProbe'))->invoke($m,json_encode($values));
    (new ReflectionMethod($m,'acceptSSH'))->invoke($m,$metrics);
    return json_decode($m->Snapshot(),true)['metrics'];
}
$base=['CPU'=>40,'RAM'=>50,'Disk'=>70,'Uptime'=>80];
foreach (['windows','linux'] as $mode) {
    $m=new HWMonitor();
    $m->props['Mode']=$mode;
    $sensors=[];
    foreach (range(0,3) as $n) {
        $sensors[]=["disk.$n.size","Disk $n",'GiB',100+$n];
        $sensors[]=["disk.$n.model","Model $n",'','Same SSD'];
    }
    $sensors[]=['bad','bad','invalid',9];
    $sensors[]=['temp','Temp','C',-3.2];
    assert(count(sshCards($m,$base+['Sensors'=>$sensors]))===4);
    $rows=orderedList($m,'SSHCharts');
    assert(count($rows)===13 && count(array_unique(array_column($rows,'ident')))===13);
    assert($rows[12]['reading']==='-3,2 °C');
    foreach ($rows as &$r) { $r['variable']=false; $r['tile']=false; }
    unset($r);
    $rows[4]['variable']=true;
    $rows[6]['tile']=true;
    $rows[6]['alias']='SSD 2';
    $rows[6]['style']='trend';
    $rows[5]['variable']=true;
    $m->props['SSHCharts']=json_encode($rows);
    $m->values=[];
    $cards=sshCards($m,$base+['Sensors'=>array_reverse($sensors)]);
    assert(count($cards)===1 && $cards[0][0]==='SSD 2' && $cards[0][3]==='trend');
    assert($m->values[$rows[4]['ident']]===100.0 && $m->values[$rows[5]['ident']]==='Same SSD');
    assert(!isset($m->values['CPU']) && !isset($m->values[$rows[6]['ident']]));
    $cards=sshCards($m,$base);
    assert($cards[0][1]==='—' && $m->values[$rows[4]['ident']]===100.0);
}
foreach (['HWMonitor.ps1','hwmonitor.sh'] as $filename) {
    $setup=str_replace("\r",'',file_get_contents(__DIR__.'/../docs/setup/'.$filename));
    $probe=str_replace("\r",'',file_get_contents(__DIR__.'/../HW Monitor/Probe.php'));
    $marker=$filename==='HWMonitor.ps1'?'PS':'PY';
    $script=explode("\n".$marker.';',explode("<<<'".$marker."'\n",$probe)[1])[0];
    assert(strlen($script)>4000 && str_contains($setup,$script));
}
echo "SSH sensor selection and setup parity OK\n";

$g=new class extends HWMonitor {
    public array $api=[];
    protected function fetchGlances(string $url,float $timeout): string {
        return json_encode($this->api[basename(dirname($url))] ?? []);
    }
};
$g->props=array_replace($g->props,['Mode'=>'glances','IPAddress'=>'192.168.1.20','GlancesPort'=>61208,'GlancesSensors'=>'[]']);
$g->api[4]=['cpu'=>['total'=>0],'mem'=>['percent'=>60],'uptime'=>'2 days, 1:00:03',
    'fs'=>array_map(fn($drive)=>['mnt_point'=>$drive.':\\','percent'=>50,'size'=>1073741824],['c','D','E','f']),
    'sensors'=>[['label'=>'Core','value'=>43,'unit'=>'C']]];
assert($g->Update() && $g->values===[] && $g->registered===[]);
$metrics=json_decode($g->Snapshot(),true)['metrics'];
assert(str_contains($g->tile,'<h3>Laufwerk C:</h3>') && str_contains($g->tile,'<h3>Laufwerk F:</h3>'));
assert(count($metrics)===12 && substr_count($g->tile,'<h3>Laufwerk ')===4);
assert(substr_count($g->tile,'<article')===12 && str_contains($g->tile,'2 T 01:00:03'));
$rows=array_column(json_decode($g->GetConfigurationForm(),true)['elements'],null,'name')['GlancesSensors']['values'];
assert(count(array_filter($rows,fn($r)=>str_contains($r['label'],'Belegung')))===4);
assert(!in_array(true,array_column($rows,'variable'),true));
assert(!in_array(false,array_column($rows,'tile'),true));
$last=end($rows);
$last['tile']=true;
$last['variable']=true;
$last['alias']='Raspi';
$rows[0]['tile']=false;
$rows[0]['variable']=true;
$rows[1]['style']='gauge';
$g->props['GlancesSensors']=json_encode([$last,$rows[0],$rows[1]]);
$g->api[5]=['cpu'=>['total'=>42],'mem'=>['percent'=>60],'uptime'=>['seconds'=>62],
    'fs'=>['data'=>[['mnt_point'=>'/','percent'=>30]]],'sensors'=>['data'=>$g->api[4]['sensors']]];
unset($g->api[4]);
assert($g->Update() && $g->values[$last['ident']]===43.0 && $g->values['CPU']===42.0 && str_contains($g->tile,'Raspi'));
assert(count($g->values)===2 && !str_contains($g->tile,'Auslastung') && str_contains($g->tile,'class="dial"'));
$g->api[5]['network']['data']=[['interface_name'=>'LAN <1>','bytes_recv'=>1024,'bytes_sent'=>2048]];
assert($g->Update() && substr_count($g->tile,'Netzwerk · LAN &lt;1&gt;')===1);
assert(str_contains($g->tile,'Empfang') && str_contains($g->tile,'Senden'));
$GLOBALS['testIDs']['Available']=99;
$g->api=[];
assert(!$g->Update() && !$g->values['Available'] && $g->buffers['GlancesReadings']==='');
echo "Glances API 4/5 OK\n";

$g->props['GlancesSensors']='[]';
$g->api[5]=['cpu'=>['total'=>15],'mem'=>['percent'=>42],
    'system'=>['hr_name'=>'Debian GNU/Linux 13 64bit / Linux 6.18.50+rpt-rpi-v8'],
    'diskio'=>['data'=>array_map(fn($d)=>['disk_name'=>$d,'read_bytes'=>1024,'write_bytes'=>0],['loop0','loop7','mmcblk0','zram0','sda'])],
    'fs'=>['data'=>array_map(fn($m)=>['mnt_point'=>$m,'size'=>1073741824,'percent'=>50,'device_name'=>$m==='/mnt/image'?'/dev/loop1':'/dev/mmcblk0p2'],
        ['/','/boot/firmware','/var/lib/private/hwmonitor-glances','/var/tmp','/mnt/image','/mnt/data'])],
    'network'=>['data'=>array_map(fn($n)=>['interface_name'=>$n,'bytes_recv'=>100,'is_up'=>$n!=='wlan0'],['lo','wlan0','eth0'])],
    'sensors'=>['data'=>[['label'=>'cpu_thermal 0','value'=>42,'unit'=>'C']]]];
assert($g->Update());
$byName=array_column(orderedList($g,'GlancesSensors'),null,'label');
foreach (['loop0 · Lesen','mmcblk0 · Schreiben','sda · Lesen','Laufwerk /boot/firmware · Gesamt',
    'Laufwerk /var/tmp · Belegung','Laufwerk /mnt/image · Gesamt','lo · Empfang','wlan0 · Empfang'] as $label) {
    assert($byName[$label]['tile']===false && $byName[$label]['variable']===false);
}
assert(!str_contains($g->tile,'Datenträger') && !str_contains($g->tile,'hwmonitor-glances'));
foreach (['Laufwerk / · Belegung','Laufwerk /mnt/data · Gesamt','eth0 · Empfang','cpu_thermal 0'] as $label) {
    assert($byName[$label]['tile']===true);
}
$g->props['GlancesSensors']=json_encode([array_replace($byName['mmcblk0 · Lesen'],['tile'=>true])]);
assert($g->Update() && str_contains($g->tile,'mmcblk0') && !str_contains($g->tile,'Schreiben'));
$g->props['GlancesSensors']='[]';
$g->api[5]['system']=['os_name'=>'Windows'];
$g->api[5]['diskio']['data']=[['disk_name'=>'PhysicalDrive3','read_bytes'=>1024]];
assert($g->Update() && str_contains($g->tile,'PhysicalDrive3'));
echo "Linux, Raspberry Pi and Windows storage defaults OK\n";

$g->api[5]['cpu']=['total'=>20,'user'=>12,'system'=>8,'idle'=>80,'iowait'=>0];
$g->api[5]['mem']=['percent'=>25,'total'=>4000,'used'=>1000,'available'=>3000,'free'=>2000,'cached'=>1000];
assert($g->Update() && str_contains($g->tile,'I/O-Wartezeit') && str_contains($g->tile,'Cache'));
$g->api[5]['system']=['hr_name'=>'Debian GNU/Linux 13'];
assert($g->Update());
$rows=orderedList($g,'GlancesSensors');
foreach (['CPU · '=>4,'RAM · '=>5] as $prefix=>$expected) {
    assert(count(array_filter($rows,fn($r)=>$r['tile'] && str_starts_with($r['label'],$prefix)))===$expected);
}
$byName=array_column($rows,null,'label');
foreach (['CPU · I/O-Wartezeit','RAM · Cache'] as $label) {
    assert(!$byName[$label]['tile']);
}
assert($byName['RAM · Verfügbar']['tile'] && $byName['RAM · Frei']['tile']);
$g->props['GlancesSensors']=json_encode([array_replace($byName['RAM · Cache'],['tile'=>true])]);
assert($g->Update() && str_contains($g->tile,'Cache'));
unset($g->api[5]['mem']['available']);
assert($g->Update() && array_column(orderedList($g,'GlancesSensors'),null,'label')['RAM · Frei']['tile']);
echo "Compact Linux CPU and RAM OK\n";
