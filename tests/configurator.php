<?php
class IPSModuleStrict
{
    public array $props = [];
    public function Create(): void {}
    public function RegisterPropertyInteger($k,$v){$this->props[$k]=$v;}
    public function RegisterPropertyString($k,$v){$this->props[$k]=$v;}
    public function ReadPropertyInteger($k){return $this->props[$k];}
    public function ReadPropertyString($k){return $this->props[$k];}
}
require __DIR__.'/../HW Monitor Configurator/module.php';
function IPS_GetInstanceListByModuleID($id){return [101,102,103];}
function IPS_GetName($id){return "Rechner $id";}
function IPS_GetProperty($id,$key){
    return ['Mode'=>$id===103?'linux':'libre','IPAddress'=>"192.168.1.$id",'Port'=>8085,'SSHPort'=>22][$key];
}
$m = new HWMonitorConfigurator();
$m->Create();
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
    assert($r[$i]['kind']==='Libre' && !isset($r[$i]['create']));
    assert($r[$i]['address']==='192.168.1.'.(101+$i).':8085');
}
assert($r[3]['create']['configuration']===['Mode'=>'local']);
assert($r[4]['create']['configuration']===['Mode'=>'overview']);
assert($r[5]['create']['configuration']['SSHKey']===$m->props['KeyPath']);
assert($r[6]['create']['configuration']['SSHKey']==='/srv/keys/nas');
echo "Configurator OK\n";
