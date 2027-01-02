<?php
// Einmalig als PHP-Skript in der Symcon-Konsole auf dem Raspberry Pi ausführen.
// Nur lesend. Keine Änderungen an Instanzen, Variablen oder Systemeinstellungen.
echo 'System: ', PHP_OS_FAMILY, ' / ', php_uname('m'), ', PHP ', PHP_VERSION, PHP_EOL;
if (function_exists('IPS_GetKernelVersion')) {
    echo 'Symcon: ', IPS_GetKernelVersion(), PHP_EOL;
}
if (PHP_OS_FAMILY !== 'Linux') {
    echo "Bitte auf der Linux-Testinstallation ausführen.\n";
    return;
}
$readPi = static function (string $path): string {
    return trim((string) @file_get_contents($path, false, null, 0, 256));
};
$model = $readPi('/proc/device-tree/model');
echo 'Modell: ', $model ?: 'nicht gemeldet', PHP_EOL;
foreach (['Sys_GetCPUInfo'=>'CPU','Sys_GetMemoryInfo'=>'RAM','Sys_GetHardDiskInfo'=>'Laufwerke',
          'Sys_GetNetworkInfo'=>'Netzwerk','Sys_GetProcessInfo'=>'Prozesse'] as $fn=>$group) {
    try {
        $result = function_exists($fn) ? @$fn() : null;
        echo $group, ': ', is_array($result) && $result ? count($result).' Einträge' : 'keine Daten', PHP_EOL;
    } catch (Throwable $e) {
        echo $group, ": nicht verfügbar\n";
    }
}
$zone = '/sys/class/thermal/thermal_zone0/';
$temp = $readPi($zone.'temp');
echo 'Temperatur (', $readPi($zone.'type') ?: 'Zone 0', '): ',
    is_numeric($temp) ? round((float)$temp / 1000, 1).' °C' : 'nicht lesbar', PHP_EOL;
$freq = $readPi('/sys/devices/system/cpu/cpu0/cpufreq/scaling_cur_freq');
echo 'Angeforderter CPU-Takt: ', is_numeric($freq) ? round((float)$freq / 1000, 1).' MHz' : 'nicht lesbar', PHP_EOL;
$uptime = explode(' ', $readPi('/proc/uptime'))[0];
echo 'Systemlaufzeit: ', is_numeric($uptime) ? round((float)$uptime / 3600, 2).' h' : 'nicht lesbar', PHP_EOL;
foreach (['gesamt'=>'disk_total_space','frei'=>'disk_free_space'] as $label=>$fn) {
    $bytes = function_exists($fn) ? @$fn('/') : false;
    echo 'Dateisystem / ', $label, ': ', is_numeric($bytes) ? round($bytes / 1073741824, 2).' GiB' : 'nicht lesbar', PHP_EOL;
}
// Nur einen bereits laufenden lokalen Webserver abfragen, keine Weiterleitungen.
$context = stream_context_create(['http'=>['timeout'=>2,'follow_location'=>0,'max_redirects'=>0]]);
$json = @file_get_contents('http://127.0.0.1:8085/data.json', false, $context, 0, 4194304);
$data = json_decode((string)$json, true, 48);
$counts = [];
$walk = static function (array $node) use (&$walk, &$counts): void {
    if (is_string($node['SensorId'] ?? null) && array_key_exists('Value', $node)) {
        $key = explode('/', trim($node['SensorId'], '/'))[0];
        $counts[$key] = ($counts[$key] ?? 0) + 1;
    }
    foreach (is_array($node['Children'] ?? null) ? $node['Children'] : [] as $child) {
        if (is_array($child)) { $walk($child); }
    }
};
if (is_array($data)) { $walk($data); }
echo 'Libre lokal (optional): ', $counts ? json_encode($counts) : 'keine Sensoren über localhost:8085. Für lokale PHP-Messungen nicht erforderlich.', PHP_EOL;
