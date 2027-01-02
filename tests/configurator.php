<?php
class IPSModuleStrict
{
    public int $reloads=0;
    public array $updates=[];
    public function RegisterTimer(...$args){}
    public function SetTimerInterval(...$args){}
    public function UpdateFormField($field,$key,$value){$this->updates[$key]=$value;}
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
function HW_LibreVersion($id){return '0.9.4';}
function formFor($m){ return json_decode($m->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR); }
$m = new class extends HWMonitorConfigurator {
    public array $calls=[];
    protected function discoveryNetworks(): array {return [];}
    protected function fetchGlances(string $url,float $timeout): string {return $this->responses[$url] ?? '';}
    protected function queryBatch(array $requests): array {
        $out=[];
        foreach ($requests as $i=>[$ip,$mode,$api]) {
            if ($mode==='libre') { $out[$i]=[200,$this->responses['192.168.1.10:8085']]; }
            else { $out[$i]=$api===5 ? [404,''] : [200,'{"cpu":{"total":1},"mem":{"percent":2}}']; }
        }
        return $out;
    }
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
assert(str_ends_with($rows[0]['create']['name'],' · Lokal'));
assert($rows[3]['name']==='Server · Libre' && $rows[3]['create']['configuration']===['Mode'=>'libre','IPAddress'=>'192.168.1.10','Port'=>8085]);
assert($m->calls===['192.168.1.10:8085','192.168.1.103:8086','192.168.1.104:8085']);
assert(str_contains(json_encode($form),'192.168.1.104'));
assert(!preg_match('/ssh|koppeln|skripte|pairToken|known_hosts|hwmonitor\.ps1/i',json_encode($form)));
$m->props['LibreHosts']='1.1.1.1,192.168.1.22:65536';
$m->calls=[];
$m->responses=['127.0.0.1:8085'=>$sample];
$rows=formFor($m)['actions'][0]['values'];
assert($m->calls===['192.168.1.10:8085']);
assert(!in_array('127.0.0.1:8085',array_column($rows,'address'),true));
$m->props['GlancesHosts']='127.0.0.1';
foreach (['127.0.0.1','192.168.1.10'] as $host) {
    $m->responses["http://$host:61208/api/5/all"]='{"cpu":{"total":1},"mem":{"percent":2}}';
}
$m->buffers['Servers']='{"glances":{"127.0.0.1:61208":{"host":"127.0.0.1","port":61208}}}';
$addresses=array_column(formFor($m)['actions'][0]['values'],'address');
assert(!in_array('127.0.0.1:61208',$addresses,true));
assert(in_array('192.168.1.10:61208',$addresses,true));
echo "Libre discovery OK\n";

$m->responses['192.168.1.10:8085']=$sample;
$m->props['LibreHosts']='';
$m->props['GlancesHosts']='192.168.1.101:61208,192.168.1.101:61210';
foreach ([61208,61210] as $p) {
    $m->responses["http://192.168.1.101:$p/api/5/all"]='{"cpu":{"total":0},"mem":{"percent":50},"system":{"hostname":"DELL"}}';
}
$m->buffers['SearchQueue']='["192.168.1.101","192.168.1.115"]';
$m->RequestAction('Discover',0);
$rows=json_decode($m->updates['values'],true);
$addresses=array_column($rows,'address');
assert(count(array_keys($addresses,'192.168.1.101:8085'))===1);
assert(count(array_keys($addresses,'192.168.1.101:61208'))===1);
assert(in_array('192.168.1.115:8085',$addresses,true) && in_array('192.168.1.115:61208',$addresses,true));
assert($rows[array_search('192.168.1.101:61210',$addresses)]['create']['configuration']===
    ['Mode'=>'glances','IPAddress'=>'192.168.1.101','GlancesPort'=>61210]);
assert(array_column(formFor($m)['elements'],'caption')[0]==='Installation und Downloads');
assert(!preg_match('/LibreHosts|GlancesHosts/',json_encode(formFor($m))));
assert(substr_count(json_encode(formFor($m)),'"download"')===4);
$items=formFor($m)['elements'][0]['items'];
$links=array_values(array_filter($items,fn($item)=>!empty($item['link'])));
assert(count($links)===1 && $links[0]['onClick']==='echo "https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases";');
assert(!str_contains(json_encode($items),'0.9.4'));
assert($rows[array_search('192.168.1.101:61210',$addresses)]['create']['name']==='Dell · Glances');
assert($rows[array_search('192.168.1.115:8085',$addresses)]['create']['name']==='Server · Libre');
echo "Glances and parallel discovery OK\n";

// A running search can gain or lose a Libre version while the form stays open.
$GLOBALS['reloadTest']=[26524];
$m->responses=[];
$m->props['GlancesHosts']='';
$m->buffers['Servers']='[]';
$schema=formFor($m)['actions'][0]['columns'];
assert(array_column($schema,'name')===['display','kind','address','state']);
foreach ([true,false] as $visible) {
    $m->responses['192.168.1.10:8085']=$visible
        ? json_encode(['Version'=>'0.9.6']+json_decode($sample,true)) : '{}';
    $m->updates=[];
    $m->buffers['SearchQueue']='["192.168.1.115"]';
    $m->RequestAction('Discover',0);
    assert(!isset($m->updates['columns']));
    assert(formFor($m)['actions'][0]['columns']===$schema);
    $kinds=array_column(json_decode($m->updates['values'],true),'kind');
    assert(in_array('Libre 0.9.6',$kinds,true)===$visible);
}
$GLOBALS['reloadTest']=[26524,101];
assert(formFor($m)['actions'][0]['columns']===$schema);
echo "Stable configurator columns OK\n";
