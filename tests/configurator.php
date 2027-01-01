<?php
class IPSModuleStrict
{
    public int $InstanceID=12345;
    public array $buffers=[];
    public function RegisterHook($path){return $path==='hwmonitor-12345';}
    public function SetBuffer($name,$value){$this->buffers[$name]=$value;}
    public function GetBuffer($name){return $this->buffers[$name] ?? '';}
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
    return ['DisplayName'=>$id===101?'Wohnzimmer':'','UpdateInterval'=>30,'Mode'=>$id===103?'linux':'libre','IPAddress'=>"192.168.1.$id",'DeviceMAC'=>'','Port'=>8085,'SSHPort'=>22][$key];
}
function HW_Snapshot($id){ return json_encode(['at'=>time(),'error'=>$id===101?'Keine Sensoren gewählt':'']); }
function HW_LibreVersion($id){return '0.9.5 → Update 0.9.6';}
function formFor($m){ return json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR); }
$m = new HWMonitorConfigurator();
$m->Create();
$m->props['Neighbours']=true;
$m->props['Fritz']=true;
$m->props['InventoryVariable']=42;
$m->props['Hosts']='[{"host":"10.0.0.8","os":"windows"}]';
$file=tempnam(__DIR__,'hw');
try {
    $m->props['HostFile']=$file;
    file_put_contents($file,implode("\n",[
        '10.0.0.1 ssh-ed25519 FIRST',
        '10.0.0.2 ssh-ed25519 SECOND',
        '# HWMonitor 10.0.0.2 windows SECOND',
        '# HWMonitor 10.0.0.3 linux OLD',
        '10.0.0.3 ssh-ed25519 NEW',
        '# HWMonitor 10.0.0.4 linux MISSING',
        '# HWMonitor 192.168.1.103 linux THIRD',
        '192.168.1.103 ssh-ed25519 THIRD',
        '10.0.0.5 ssh-ed25519 FOURTH',
        '# HWMonitor 10.0.0.5 linux FOURTH'
    ]));
    $form=formFor($m);
    $rows=$form['actions'][0]['values'];
    assert(array_column($rows,'instanceID')===[0,101,102,103,0,0]);
    assert(array_column($rows,'address')===['—','192.168.1.101:8085','192.168.1.102:8085','192.168.1.103:22','10.0.0.2:22','10.0.0.5:22']);
    assert($rows[1]['create']['configuration']['Mode']==='libre');
    assert($rows[4]['create']['configuration']['Mode']==='windows');
    assert($rows[5]['create']['configuration']['Mode']==='linux');
    assert($form['actions'][1]['items'][0]['values'][0]['create']['configuration']['Mode']==='overview');
    $m->props['Ignore']='10.0.0.2,192.168.1.102';
    assert($rows[1]['display']==='Wohnzimmer' && $rows[2]['display']==='Rechner 102');
    assert($rows[1]['state']==='Sensoren auswählen' && str_contains($rows[1]['version'],'0.9.6'));
    assert(count(formFor($m)['actions'][0]['values'])===4);
    $m->props['HostFile']='';
    assert(count(formFor($m)['actions'][0]['values'])===3);
} finally { unlink($file); }
echo "Configurator OK\n";

$buttons = $form['elements'][2]['items'];
assert(array_column($buttons,'download') === ['HWMonitor.ps1','hwmonitor.sh']);
assert(!str_contains(json_encode($buttons), 'ProgramData'));
assert($m->SetupDownload('../README.md') === 'Unbekannte Datei.');
$hashes=(new ReflectionClass($m))->getConstant('SETUP_HASHES');
foreach ($hashes as $name=>$sha) {
    assert(hash_file('sha256',__DIR__.'/../docs/setup/'.$name)===$sha);
}
echo "Downloads OK\n";

function Sys_GetNetworkInfo(){return [['IP'=>'192.168.1.1'],['IP'=>'127.0.0.1']];}
class TestEnrollment extends HWMonitorConfigurator {
    public function SetupDownload(string $filename): string {
        return 'data:text/plain;base64,'.base64_encode(file_get_contents(__DIR__.'/../docs/setup/'.$filename));
    }
}
$device=new TestEnrollment();
$device->Create();
$temp=tempnam(__DIR__,'hw');
try {
    $device->props['KeyPath']=$temp;
    $pub='ssh-ed25519 '.base64_encode(pack('N',11).'ssh-ed25519'.pack('N',32).random_bytes(32));
    file_put_contents($temp.'.pub',$pub.' user@server');
    assert(formFor($device)['elements'][2]['download']==='HWMonitor-PC.ps1');
    $script=base64_decode(explode(',',$device->WindowsSetup('192.168.1.1'),2)[1]);
    assert(str_contains($script,$pub) && !str_contains($script,'user@server'));
    assert(str_contains($script,'http://192.168.1.1:3777/hook/hwmonitor-12345'));
    assert(!str_contains($script,'# HW_PAIR'));
    if (getenv('HW_TEST_PS')) {file_put_contents(getenv('HW_TEST_PS'),$script);}
    $invite=json_decode($device->GetBuffer('Invite'),true);
    $method=new ReflectionMethod($device,'enroll');
    $ip='192.168.1.18';
    $message="$ip|DELL|$pub";
    $sign=fn($text)=>base64_encode(hash_hmac('sha256',$text,$invite['secret'],true));
    $payload=['ip'=>$ip,'name'=>'DELL','hostkey'=>$pub,'mac'=>$sign($message)];
    assert($method->invoke($device,$payload,'192.168.1.2')==='');
    assert($method->invoke($device,['mac'=>'wrong']+$payload,$ip)==='');
    $device->SetBuffer('Invite',json_encode(['expires'=>1]+$invite));
    assert($method->invoke($device,$payload,$ip)==='');
    $device->SetBuffer('Invite',json_encode($invite));
    assert($method->invoke($device,$payload,$ip)===$sign('ok|'.$message));
    assert($method->invoke($device,$payload,$ip)==='');
    $rows=formFor($device)['actions'][0]['values'];
    $pc=end($rows);
    assert($pc['name']==='DELL' && $pc['instanceID']===0 && $pc['create']['configuration']['SSHHostKey']===$pub);
    $device->props['Ignore']=$ip;
    assert(count(formFor($device)['actions'][0]['values'])===count($rows)-1);
} finally {unlink($temp);unlink($temp.'.pub');}
echo "Enrollment OK\n";
