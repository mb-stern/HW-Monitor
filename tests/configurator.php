<?php
class IPSModuleStrict
{
    public array $props = [];
    public function Create(): void {}
    public function RegisterPropertyBoolean($k,$v){$this->props[$k]=$v;}
    public function ReadPropertyBoolean($k){return $this->props[$k];}
    public function RegisterPropertyInteger($k,$v){$this->props[$k]=$v;}
    public function RegisterPropertyString($k,$v){$this->props[$k]=$v;}
    public function ReadPropertyInteger($k){return $this->props[$k];}
    public function ReadPropertyString($k){return $this->props[$k];}
}
require __DIR__.'/../HW Monitor Configurator/module.php';
function IPS_GetInstanceListByModuleID($id){return [101,102,103];}
function IPS_GetName($id){return "Rechner $id";}
function IPS_GetProperty($id,$key){
    return ['Mode'=>$id===103?'linux':'libre','IPAddress'=>"192.168.1.$id",'DeviceMAC'=>'','Port'=>8085,'SSHPort'=>22][$key];
}
$m = new HWMonitorConfigurator();
$m->Create();
$m->props['Neighbours']=false;
$m->props['HostFile']='';
$m->props['Hosts'] = json_encode([
    ['os'=>'windows','host'=>'office','label'=>'Büro'],
    ['os'=>'linux','host'=>'192.168.1.103'],
    ['os'=>'windows','host'=>'OFFICE'],
    ['os'=>'linux','host'=>'nas','keyfile'=>'/srv/keys/nas'],
    ['os'=>'linux','host'=>'-invalid']
]);
$form=json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
$r=$form['actions'][0]['values'];
assert(count($r)===7);
assert(array_column($r,'instanceID')===[101,102,103,0,0,0,0]);
foreach ([0,1] as $i) {
    assert($r[$i]['kind']==='Libre' && $r[$i]['create']['configuration']['Port']===8085);
    assert($r[$i]['address']==='192.168.1.'.(101+$i).':8085');
}
assert($r[3]['create']['configuration']===['Mode'=>'local']);
assert($r[4]['create']['configuration']===['Mode'=>'overview']);
assert($r[5]['create']['configuration']['SSHKey']===$m->props['KeyPath']);
assert($r[6]['create']['configuration']['SSHKey']==='/srv/keys/nas');
echo "Configurator OK\n";

function IPS_VariableExists($id){return $id===42;}
function GetValueString($id){return $GLOBALS['input'];}
function devices($m) {
    $form=json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
    return array_column($form['actions'][0]['values'],null,'address');
}
$map=[];
$parse=new ReflectionMethod($m,'parseNeighbours');
$parse->invokeArgs($m,[&$map,"  192.168.0.22  02-bb-cc-dd-ee-01 dynamic\n10.0.0.2 0x1 0x2 00:11:22:33:44:55 * eth0\n224.0.0.1 01-00-5e-00-00-01 static\n10.1.1.1 0x1 0x0 00:00:00:00:00:00 * eth0\n"]);
assert(count($map)===2 && $map['192.168.0.22']['mac']==='02:BB:CC:DD:EE:01');
$m->props['InventoryVariable']=42;
$input='[{"ip":"10.1.2.3","mac":"02:aa:bb:cc:dd:ee","services":["linux","libre"]},{"ip":"10.1.2.4","online":false},{"ip":"192.168.1.103","services":["linux","libre"]}]';
$a=devices($m);
assert(count($a['10.1.2.3']['create'])===2);
assert(count($a['10.1.2.4']['create'])===3);
assert($a['192.168.1.103']['create']['configuration']['Mode']==='libre');
$m->props['ShowOffline']=false;
$m->props['Ignore']='02-aa-bb-cc-dd-ee,192.168.1.101';
$a=devices($m);
assert(!isset($a['10.1.2.4']) && !isset($a['10.1.2.3']) && !isset($a['192.168.1.101:8085']));
$m->props['ShowIgnored']=true;
assert(isset(devices($m)['10.1.2.3']));
$input='<List><Item><IPAddress>10.1.2.8</IPAddress><HostName>Home</HostName><Active>1</Active></Item></List>';
assert(devices($m)['10.1.2.8']['name']==='Home');
$input='invalid';
assert(isset(devices($m)['192.168.1.101:8085']));
$file=tempnam(sys_get_temp_dir(),'hwm');
try {
    file_put_contents($file,"10.0.0.3 ssh-ed25519 SAMPLE\n# HWMonitor 10.0.0.3 linux SAMPLE\n10.0.0.4 ssh-ed25519 TEST\n# HWMonitor 10.0.0.4 windows REPLACED\n");
    $m->props['HostFile']=$file;
    $a=devices($m);
    assert($a['10.0.0.3']['create']['configuration']['Mode']==='linux');
    assert(count($a['10.0.0.4']['create'])===2);
} finally { unlink($file); }
echo "Inventory OK\n";
