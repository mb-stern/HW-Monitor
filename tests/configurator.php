<?php
class IPSModuleStrict
{
    public int $reloads=0;
    public function ApplyChanges(): void {}
    public function ReloadForm(): void { $this->reloads++; }
    public int $InstanceID=12345;
    public array $buffers=[];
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
function IPS_GetInstanceListByModuleID($id){return $GLOBALS['reloadTest'] ?? [101,102,103];}
function IPS_GetName($id){return "Rechner $id";}
function IPS_GetConfiguration($id){
    if ($id===26524) {
        if ($GLOBALS['starting']) {
            trigger_error('InstanceInterface is not available',E_USER_WARNING);
            return false;
        }
        return '{"Mode":"local","DisplayName":"Symcon-Server","UpdateInterval":30}';
    }
    return json_encode(['DisplayName'=>$id===101?'Wohnzimmer':'','UpdateInterval'=>30,'Mode'=>$id===103?'linux':'libre','IPAddress'=>"192.168.1.$id",'DeviceMAC'=>'','Port'=>8085,'SSHPort'=>22]);
}
function HW_Snapshot($id){ return json_encode(['at'=>time(),'error'=>$id===101?'Keine Sensoren gewählt':'']); }
function HW_LibreVersion($id){return '0.9.5 → Update 0.9.6';}
function formFor($m){ return json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR); }
$m = new class extends HWMonitorConfigurator {
    public array $calls=[];
    public array $responses=[];
    protected function localAddresses(): array {return ['192.168.1.10','127.0.0.1'];}
    protected function fetchLibre(string $ip,int $port,float $timeout): string {
        $this->calls[]="$ip:$port";
        return $this->responses["$ip:$port"] ?? '';
    }
};
$m->Create();
$m->ApplyChanges();
assert($m->reloads===0);
$GLOBALS['reloadTest']=[26524];
$GLOBALS['starting']=true;
ob_start();
$loading=formFor($m);
$warnings=ob_get_clean();
assert($warnings==='');
$rows=$loading['actions'][0]['values'];
assert(count($rows)===1 && $rows[0]['instanceID']===26524 && !isset($rows[0]['create']));
assert($rows[0]['kind']!=='Libre' && $loading['actions'][1]['items'][0]['values']===[]);
$GLOBALS['starting']=false;
$rows=formFor($m)['actions'][0]['values'];
assert(count($rows)===1 && $rows[0]['instanceID']===26524 && $rows[0]['kind']==='Lokal');
$m->ApplyChanges();
assert($m->reloads===1);
unset($GLOBALS['reloadTest']);
echo "Reload OK\n";

$sample=json_encode(['Text'=>'Sensor','Children'=>[['Text'=>'SERVER','Children'=>[
    ['Text'=>'Drive','Children'=>[['Text'=>'Temp','Value'=>'36 °C','SensorId'=>'/hdd/4/temperature/0']]]
]]]]);
$m->responses=['192.168.1.10:8085'=>$sample,'127.0.0.1:8085'=>$sample,
    '192.168.1.103:8086'=>$sample,'192.168.1.104:8085'=>'{"Children":[{"Text":"wrong"}]}'];
$m->props['LibreHosts']='192.168.1.101,192.168.1.103:8086,192.168.1.104,192.168.1.103:8086';
$m->calls=[];
$form=formFor($m);
$rows=$form['actions'][0]['values'];
assert(array_column($rows,'address')===['—','192.168.1.101:8085','192.168.1.102:8085','192.168.1.10:8085','192.168.1.103:8086']);
assert($rows[1]['display']==='Wohnzimmer' && $rows[1]['state']==='Sensoren auswählen');
assert($rows[3]['name']==='SERVER · Libre' && $rows[3]['create']['configuration']===['Mode'=>'libre','IPAddress'=>'192.168.1.10','Port'=>8085]);
assert($m->calls===['192.168.1.10:8085','192.168.1.103:8086','192.168.1.104:8085']);
assert(str_contains(json_encode($form),'192.168.1.104'));
assert(!preg_match('/ssh|koppeln|skripte|pairToken|known_hosts|hwmonitor\.ps1/i',json_encode($form)));
$m->props['LibreHosts']='1.1.1.1,192.168.1.22:65536';
$m->calls=[];
$m->responses=['127.0.0.1:8085'=>$sample];
$rows=formFor($m)['actions'][0]['values'];
assert($m->calls===['192.168.1.10:8085','127.0.0.1:8085']);
assert(end($rows)['address']==='127.0.0.1:8085');
echo "Libre discovery OK\n";
