<?php

trait HWCharts
{
    private const STYLES = ['bar'=>'Balken','gauge'=>'Gauge','trend'=>'Verlauf','value'=>'Nur Wert'];
    private const SSH_LABELS = ['CPU'=>'CPU','RAM'=>'Arbeitsspeicher','Disk'=>'Systemlaufwerk','Uptime'=>'Betriebszeit'];

    private function configureTile(): void
    {
        $full = defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN')
            && version_compare(IPS_GetKernelVersion(),'9.1','>=');
        $this->SetVisualizationType($full ? constant('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') : INSTANCE_VISUALIZATION_TYPE_HTML);
    }

    private function endpointField(): array
    {
        return ['type'=>'ValidationTextBox','name'=>'DisplayName','caption'=>'Eigener Name des Rechners (optional)'];
    }

    private function aliasColumn(): array
    {
        return ['name'=>'alias','caption'=>'Eigener Name','width'=>'170px','save'=>true,
            'edit'=>['type'=>'ValidationTextBox']];
    }

    private function sensorName(array $row,string $fallback): string
    {
        $alias=trim((string)($row['alias'] ?? ''));
        return $alias!=='' ? $alias : $fallback;
    }

    private function styleColumn(): array
    {
        $options=[];
        foreach (self::STYLES as $value=>$caption) { $options[]=compact('caption','value'); }
        return ['name'=>'style','caption'=>'Darstellung','width'=>'135px','save'=>true,
            'edit'=>['type'=>'Select','options'=>$options]];
    }

    private function periodField(): array
    {
        return ['type'=>'Select','name'=>'ChartMinutes','caption'=>'Zeitraum für Verlauf','options'=>[
            ['caption'=>'15 Minuten','value'=>15],['caption'=>'1 Stunde','value'=>60],
            ['caption'=>'6 Stunden','value'=>360],['caption'=>'24 Stunden','value'=>1440]
        ]];
    }

    private function sshRows(): array
    {
        $saved=array_column(json_decode($this->ReadPropertyString('SSHCharts'),true) ?: [],null,'ident');
        $rows=[];
        $ids=array_unique(array_merge(array_keys($saved),array_keys(self::SSH_LABELS)));
        foreach ($ids as $ident) {
            if (!isset(self::SSH_LABELS[$ident])) { continue; }
            $label=self::SSH_LABELS[$ident];
            $alias=(string)($saved[$ident]['alias'] ?? '');
            $style=$saved[$ident]['style'] ?? ($ident==='Uptime' ? 'value' : 'bar');
            $rows[]=compact('ident','label','alias','style');
        }
        return $rows;
    }

    private function sshMetrics(array $values): array
    {
        $cards=[];
        foreach ($this->sshRows() as $r) {
            $id=$r['ident'];
            $n=$values[$id];
            $isTime=$id==='Uptime';
            $text=$isTime ? sprintf('%d T %02d h %02d min',intdiv($n,86400),intdiv($n,3600)%24,intdiv($n,60)%60) : $n;
            $cards[]=[$this->sensorName($r,$r['label']),$text,'',$r['style'],$n,$isTime?'s':'%',$id];
        }
        return $cards;
    }

    private function archiveSeed(string $ident,int $from,int $now): array
    {
        if (!function_exists('AC_GetLoggedValues')) { return []; }
        try {
            $id=@IPS_GetObjectIDByIdent($ident,$this->InstanceID);
            if (!$id) { return []; }
            foreach (IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}') as $archive) {
                if (!@AC_GetLoggingStatus($archive,$id)) { continue; }
                $raw=@AC_GetLoggedValues($archive,$id,$from,$now,1000);
                return is_array($raw) ? array_reverse($raw) : [];
            }
        } catch (Throwable $e) {
            $this->SendDebug('Verlauf','Archiv nicht verfügbar, verwende laufende Messungen.',0);
        }
        return [];
    }

    // Store at most one real reading per time slot, plus the newest reading.
    private function attachTrends(array $metrics,int $now): array
    {
        $minutes=$this->ReadPropertyInteger('ChartMinutes');
        $span=in_array($minutes,[15,60,360,1440],true) ? 60*$minutes : 3600;
        $width=max(1,intdiv($span,120));
        $start=$now-$span;
        $old=json_decode($this->GetBuffer('Trends'),true) ?: [];
        $next=[];
        foreach ($metrics as &$metric) {
            if (($metric[3] ?? '')!=='trend' || !is_numeric($metric[4] ?? null)) { continue; }
            $key=($metric[7] ?? $metric[6]).'|'.$metric[5].'|'.$span;
            $series=$old[$key] ?? [];
            if (!$series) {
                foreach ($this->archiveSeed($metric[6],$start,$now) as $r) {
                    $t=(int)($r['TimeStamp'] ?? 0);
                    if ($t>=$start && $t<=$now && is_numeric($r['Value'] ?? null)) {
                        $series[intdiv($t,$width)]=[$t,(float)$r['Value']];
                    }
                }
            }
            foreach ($series as $slot=>$pair) {
                if ($pair[0]<$start || $pair[0]>$now) { unset($series[$slot]); }
            }
            $slot=intdiv($now,$width);
            $pair=[$now,(float)$metric[4]];
            $series[$slot] ??= $pair;
            $next[$key]=$series;
            if ($series[$slot][0]!==$now) { $series[]=$pair; }
            $metric[8]=[array_values($series),$start,$now];
        }
        unset($metric);
        if ($next || $old) { $this->SetBuffer('Trends',json_encode($next)); }
        return $metrics;
    }

    private function scaleLimit(float $v): float
    {
        if ($v<=0) { return 1; }
        $step=10 ** floor(log10($v));
        return ceil($v/$step)*$step;
    }

    private function trendSVG(array $history): string
    {
        [$series,$start,$end]=$history;
        if (count($series)<2) { return '<div class="wait">Warte auf zweiten Messwert …</div>'; }
        $vals=array_column($series,1);
        $lo=min($vals);
        $hi=max($vals);
        $xy=[];
        foreach ($series as [$time,$v]) {
            $x=round(2+296*($time-$start)/max(1,$end-$start),2);
            $y=$hi>$lo ? round(55-48*($v-$lo)/($hi-$lo),2) : 31;
            $xy[]="$x,$y";
        }
        $points=implode(' ',$xy);
        $first=explode(',',$xy[0])[0];
        $title='Min '.str_replace('.',',',(string)round($lo,3)).' · Max '.str_replace('.',',',(string)round($hi,3));
        return '<svg class="curve" viewBox="0 0 300 64" preserveAspectRatio="none" role="img" aria-label="'.$title.'"><title>'.$title.'</title>'
            .'<path d="M0 8H300 M0 31H300 M0 55H300" stroke="currentColor" stroke-dasharray="3 5" opacity=".19"/>'
            .'<polygon points="'.$first.',62 '.$points.' '.$x.',62" fill="currentColor" opacity=".12"/>'
            .'<polyline points="'.$points.'" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round" stroke-linecap="round" fill="none" vector-effect="non-scaling-stroke"/>'
            .'<circle cx="'.$x.'" cy="'.$y.'" r="2.7" fill="currentColor"/></svg>'
            .'<div class="axis"><span>'.date('H:i',$start).'</span><span>'.$title.'</span><span>'.date('H:i',$end).'</span></div>';
    }

    private function sensorHTML(array $m): string
    {
        $esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $parts=explode(' › ',(string)$m[0]);
        $label=$esc(array_pop($parts));
        $group=$esc(implode(' › ',$parts));
        $percent=is_int($m[1]) || is_float($m[1]);
        $text=$percent ? number_format($m[1],1,',','').' %' : $esc($m[1]);
        $v=$m[4] ?? ($percent ? $m[1] : null);
        $style=$m[3] ?? ($percent ? 'bar' : 'value');
        if (!isset(self::STYLES[$style]) || !is_numeric($v) || !is_finite((float)$v)) { $style='value'; }
        $unit=$m[5] ?? ($percent ? '%' : '');
        $visual='';
        $axis='';
        if ($style==='trend') {
            $visual=isset($m[8]) ? $this->trendSVG($m[8]) : '';
        } elseif ($style==='bar' || $style==='gauge') {
            $max=$unit==='%' ? 100 : $this->scaleLimit(max((float)$v,(float)($m[9] ?? 0)));
            $min=$v<0 ? -$this->scaleLimit(abs((float)$v)) : 0;
            $ratio=round(max(0,min(100,100*($v-$min)/($max-$min))),2);
            $axis='<div class="axis"><span>'.str_replace('.',',',(string)$min).'</span><span>'.str_replace('.',',',(string)$max).' '.$esc($unit).'</span></div>';
            if ($style==='gauge') {
                $visual='<svg class="dial" viewBox="0 0 180 100" aria-hidden="true"><path class="track" d="M12 89A78 78 0 0 1 168 89"/>'
                    .'<path d="M12 89A78 78 0 0 1 168 89" pathLength="100" stroke-dasharray="'.$ratio.' 100" opacity="'.($ratio>0?1:0).'"/></svg>';
            } else {
                $visual='<div class="rail"><div style="width:'.$ratio.'%"></div></div>';
            }
        }
        $size=$style==='gauge' && strlen($text)>9 ? ' class="long"' : '';
        $context=$group===''?'':'<small class="context">'.$group.'</small>';
        $detail=empty($m[2])?'':'<small class="detail">'.$esc($m[2]).'</small>';
        return '<article class="reading '.$style.'"><div class="label" title="'.$esc($m[0]).'">'.$label.'</div>'.$context
            .'<div class="display"><strong'.$size.'>'.$text.'</strong>'.$visual.'</div>'.$axis.$detail.'</article>';
    }
}
