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
    public int $calls=0;
    protected function discoverOffers(): string { $this->calls++; return ''; }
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

$buttons = $form['elements'][0]['items'];
assert(!$form['elements'][0]['expanded']);
assert(!in_array('Erweitert',array_column($form['elements'],'caption'),true));
assert(!in_array('Erweitert',array_column($buttons,'caption'),true));
assert(array_column($buttons,'download') === ['HWMonitor.ps1','hwmonitor.sh']);
assert(!str_contains(json_encode($buttons), 'ProgramData'));
assert($m->SetupDownload('../README.md') === 'Unbekannte Datei.');
$hashes=(new ReflectionClass(HWMonitorConfigurator::class))->getConstant('SETUP_HASHES');
foreach ($hashes as $name=>$sha) {
    assert(hash_file('sha256',__DIR__.'/../docs/setup/'.$name)===$sha);
}
echo "Downloads OK\n";


$temp=tempnam(__DIR__,'hw');
try {
    $m->props['KeyPath']=$temp;
    $blob=base64_encode(pack('N',11).'ssh-ed25519'.pack('N',32).str_repeat('x',32));
    $pub='ssh-ed25519 '.$blob;
    file_put_contents($temp.'.pub',$pub.' user@server');
    $nonce=str_repeat('a',32);
    $method=new ReflectionMethod($m,'readOffer');
    $id="\x01\x02";
    $peer='192.168.1.18:5353';
    $prefix=$id.pack('n*',0x8400,1,1,0,2)."\x0a_hwmonitor\x04_udp\x05local\0\0\x0c\0\x01";
    foreach (['windows','linux'] as $mode) {
        $txt="HWM1|$mode|DELL|$nonce|$blob";
        $packet=$prefix.hex2bin('c00c000c000100000005002320').$nonce.hex2bin('c00cc0330021000100000005002e00000000c24920')
            .$nonce."\x05local\0".hex2bin('c0330010000100000005').pack('nC',strlen($txt)+1,strlen($txt)).$txt;
        $pc=$method->invoke($m,$packet,$id,$peer);
        assert($method->invoke($m,$packet,$id,'192.168.1.18:49737')===$pc);
        assert($pc['mode']===$mode && $pc['name']==='DELL' && $pc['key']===$pub);
        assert(!$method->invoke($m,$packet,'xx',$peer));
        assert(!$method->invoke($m,$packet,$id,'8.8.8.8:5353'));
        assert(!$method->invoke($m,$packet."\n",$id,$peer));
        $m->SetBuffer('Offers',json_encode([$nonce=>$pc]));
        $captions=array_column(formFor($m)['elements'],'caption');
        assert($m->calls>0 && !in_array('Rechner suchen (mDNS)',$captions,true));
        assert(str_contains(implode(' ',array_column($buttons,'caption')),'„Zulassen“'));
        $found=formFor($m);
        $rows=$found['actions'][0]['values'];
        $device=end($rows);
        assert($device['name']==='DELL' && $device['state']==='Gefunden' && !isset($device['create']));
        assert($device['pairToken']===$nonce && $device['address']==='192.168.1.18:22');
        assert($found['actions'][1]['caption']==='Verbinden' && str_contains($found['actions'][1]['onClick'],'$Devices["pairToken"]'));
        assert(!str_contains(json_encode($found['elements']),'DELL'));
        assert(str_contains($m->PairDevice(''),'Gefunden'));
        $m->props['Ignore']=$pc['ip'];
        assert(!str_contains(json_encode(formFor($m)),'DELL'));
        $m->props['Ignore']='';
        $m->SetBuffer('Pending',json_encode([$pc['ip']=>$pc+['pub'=>$pub,'code'=>'ABC123456789']]));
        $rows=formFor($m)['actions'][0]['values'];
        $row=end($rows);
        assert($row['state']==='Prüfcode ABC123456789' && $row['pendingIP']===$pc['ip']);
        assert(count(array_keys(array_column($rows,'name'),'DELL'))===1);
        assert($row['instanceID']===0 && $row['create']['configuration']['Mode']===$mode);
        assert($row['create']['configuration']['SSHHostKey']===$pub);
        $m->DiscardPair($pc['ip']);
        assert(json_decode($m->GetBuffer('Pending'),true)===[]);
        if (getenv('HW_PACKET')) {file_put_contents(getenv('HW_PACKET').$mode,$packet);}
    }
    assert($m->PairDevice('missing')==='Server-Schlüssel prüfen und erneut suchen.');
} finally {unlink($temp);unlink($temp.'.pub');}
echo "Discovery OK\n";
