import io,contextlib,json,pathlib,types,os,glob,platform,time,builtins
from unittest.mock import patch
probe=(pathlib.Path(__file__).resolve().parents[1]/"docs/setup/hwmonitor.sh").read_text(encoding="utf8").split("<<'SENSORS'\n")[1].split("\nSENSORS")[0]
counter=iter([0,1])
def fake(path,**opts):
    if path=='/proc/stat':
        i=next(counter)
        return io.StringIO(("cpu %d 0 0 %d 0\ncpu0 %d 0 0 %d 0\n")%(20+i,50+i,20+i,50+i))
    if path.endswith('/size'):return io.StringIO('2097152')
    return io.StringIO({'/proc/uptime':'42 21','/proc/meminfo':'MemTotal: 100 kB\nMemFree: 25 kB\n','/proc/self/mountinfo':''.join(f'1 1 8:1 / /disk{x} rw - ext4 /dev/sd{x}1 rw\n' for x in 'abcd')}.get(path,''))
def fixtures(path):return ['/sys/class/block/sd'+k for k in 'abcd'] if path=='/sys/class/block/*' else []
out=io.StringIO()
platform.machine()
with patch.object(builtins,'open',fake),patch.object(glob,'glob',fixtures),patch.object(os,'getloadavg',lambda:[1,1,1],create=True),patch.object(os,'statvfs',lambda p:types.SimpleNamespace(f_blocks=100,f_frsize=4096,f_bavail=30),create=True),contextlib.redirect_stdout(out):
    exec(probe,{})
data=json.loads(out.getvalue())
assert data['CPU']==50 and data['RAM']==75 and data['Disk']==70
assert len([r for r in data['Sensors'] if r[0].startswith('dev.')])==4
assert len([r for r in data['Sensors'] if r[0].startswith('fs.')])==16
print('Linux mock OK',len(data['Sensors']))
