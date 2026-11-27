import fcntl, json, os, urllib.error, urllib.request, uuid
from pathlib import Path
os.chdir(Path(__file__).resolve().parent.parent)
env=dict(line.split('=',1) for line in Path('.env').read_text().splitlines() if '=' in line)
base='http://127.0.0.1:7071/api/visits?token='
def req(token,data=None):
    body=json.dumps(data).encode() if data is not None else None
    request=urllib.request.Request(base+token,data=body,headers={'Content-Type':'application/json','Accept':'application/json'} if body else {})
    try:
        with urllib.request.urlopen(request) as response: return response.status, json.load(response)
    except urllib.error.HTTPError as e: return e.code, None
name='TEST-'+uuid.uuid4().hex
log=Path('storage/app/visits.jsonl')
try:
    assert req('invalid',{'name':name})[0]==403
    assert req(env['FAMILY_TOKEN'])[0]==403
    assert req(env['FAMILY_TOKEN'],{'name':'   '})[0]==422
    assert req(env['FAMILY_TOKEN'],{'name':name})[0]==201
    status,data=req(env['ADMIN_TOKEN']); assert status==200 and any(v['name']==name and v['scope']=='family' and v['visited_at'] for v in data['visits'])
    print('PASS: visitor submission, validation, group, admin access and timestamps')
finally:
    if log.exists():
        with log.open('r+',encoding='utf8') as f:
            fcntl.flock(f,fcntl.LOCK_EX); lines=f.readlines(); f.seek(0); f.writelines(line for line in lines if json.loads(line).get('name')!=name); f.truncate(); fcntl.flock(f,fcntl.LOCK_UN)
