import json, os, urllib.request, urllib.error, zipfile, io
from pathlib import Path
os.chdir(Path(__file__).resolve().parent.parent)
env=dict(line.strip().split('=',1) for line in Path('.env').read_text().splitlines() if '=' in line)
base='http://127.0.0.1:7071/api/'
def req(path,token='',data=None):
    url=base+path+('?' if '?' not in path else '&')+'token='+token
    body=json.dumps(data).encode() if data is not None else None
    r=urllib.request.Request(url,data=body,headers={'Content-Type':'application/json'} if body else {})
    try:
        with urllib.request.urlopen(r) as res:return res.status,res.read()
    except urllib.error.HTTPError as e:return e.code,e.read()
a=env['ADMIN_TOKEN']; f=env['FAMILY_TOKEN']; t=env['FRIENDS_TOKEN']
status, raw=req('photos',a); assert status==200,(status,raw[:500]); photos=json.loads(raw)['photos']; assert photos
p=photos[0]['id']
try:
 assert req('photos','bad')[0]==403
 assert len(json.loads(req('photos',f)[1])['photos'])==0
 assert req('file/'+p,f)[0]==404
 assert req('permissions/'+p,f,{'group':'family','enabled':True})[0]==403
 assert req('permissions/'+p,a,{'group':'family','enabled':True})[0]==200
 assert len(json.loads(req('photos',f)[1])['photos'])==1
 assert len(json.loads(req('photos',t)[1])['photos'])==0
 assert req('file/'+p+'?size=thumb',f)[0]==200
 assert req('file/'+p,t)[0]==404
 status, z=req('download',f,{'ids':[p]}); assert status==200
 with zipfile.ZipFile(io.BytesIO(z)) as archive:
  assert archive.testzip() is None and len(archive.namelist())==1
 assert req('download',t,{'ids':[p]})[0]==404
 print('PASS: authorization, independent visibility, thumbnail and ZIP download')
finally:
 req('permissions/'+p,a,{'group':'family','enabled':False})
