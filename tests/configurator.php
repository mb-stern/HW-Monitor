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

$buttons = $form['elements'][1]['items'];
assert(array_column($buttons,'download') === ['HWMonitor.ps1','hwmonitor.sh']);
assert(!str_contains(json_encode($buttons), 'ProgramData'));
assert($m->SetupDownload('../README.md') === 'Unbekannte Datei.');
$hashes=(new ReflectionClass($m))->getConstant('SETUP_HASHES');
foreach ($hashes as $name=>$sha) {
    assert(hash_file('sha256',__DIR__.'/../docs/setup/'.$name)===$sha);
}
echo "Downloads OK\n";
