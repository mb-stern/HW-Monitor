<?php
// Run with php -d zend.assertions=1 -d assert.exception=1 tests/smoke.php
class IPSModuleStrict {
    public int $InstanceID = 1;
    public array $props = ['Mode'=>'local', 'IPAddress'=>'0.0.0.0','Port'=>8085,'SelectedSensors'=>'[]',
        'SSHKey'=>'','KnownHosts'=>'','SSHPort'=>22, 'SSHUser'=>'hwmonitor'];
    public array $values = [];
    public function ReadPropertyString($n){ return $this->props[$n]; }
    public function ReadPropertyInteger($n){ return $this->props[$n]; }
    public function SetValue($k,$v){ $this->values[$k]=$v; }
    public function SendDebug($k,$v,$f){ echo "$k $v\n"; }
}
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
$m->props['Mode']='overview';
$m->InstanceID=4;
assert($m->Update());
$html=$m->values['Dashboard'];
assert(str_contains($html,'2 / 3 OK') && str_contains($html,'&lt;NAS&gt;') && str_contains($html,'veraltet'));
if (isset($argv[1])) file_put_contents($argv[1], '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:5%;background:#0b1320;color:white;font:14px system-ui"><p>HW Monitor 3.0 · Beispieldaten</p>'.$html);
$cmd=new ReflectionMethod($m,'probeCommand');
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
