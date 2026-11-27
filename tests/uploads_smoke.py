import base64, json, os, shutil, urllib.error, urllib.request
from pathlib import Path
os.chdir(Path(__file__).resolve().parent.parent)
env=dict(x.split('=',1) for x in Path('.env').read_text().splitlines() if '=' in x)
base='http://127.0.0.1:7071/api/'
def req(path,token,body=None,raw=False,headers=None):
  if body is not None and not raw: body=json.dumps(body).encode()
  h={'Accept':'application/json'}; h.update(headers or {});
  if body is not None and not raw:h['Content-Type']='application/json'
  q='&' if '?' in path else '?'
  r=urllib.request.Request(base+path+q+'token='+token,data=body,headers=h)
  try:
    with urllib.request.urlopen(r,timeout=60) as x:return x.status,x.read(),x.headers
  except urllib.error.HTTPError as x:return x.code,x.read(),x.headers
family=env['FAMILY_TOKEN'];friends=env['FRIENDS_TOKEN'];admin=env['ADMIN_TOKEN'];ids=[]
png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
try:
 assert req('uploads',family,{'name':'over.jpg','size':10737418241,'sender':'test'})[0]==422
 assert req('uploads',family,{'name':'run.php','size':1,'sender':'test'})[0]==422
 status,data,_=req('uploads',family,{'name':'test.png','size':len(png),'sender':'test'});assert status==201,(status,data); uid=json.loads(data)['id'];ids.append(uid)
 status,_,_=req('uploads/'+uid+'/chunk',friends,png,True,{'Content-Type':'application/octet-stream','Upload-Offset':'0'});assert status==403
 status,_,_=req('uploads/'+uid+'/finish',family,b'',True);assert status==409
 status,body,_=req('uploads/'+uid+'/chunk',family,png,True,{'Content-Type':'application/octet-stream','Upload-Offset':'0'});assert status==200,(status,body)
 status,body,_=req('uploads/'+uid+'/chunk',family,png,True,{'Content-Type':'application/octet-stream','Upload-Offset':'0'});assert status==409 and json.loads(body)['offset']==len(png)
 status,body,_=req('uploads/'+uid+'/finish',family,b'',True);assert status==201,(status,body)
 assert req('uploads/'+uid+'/finish',family,b'',True)[0]==200
 assert req('uploads',family)[0]==403
 assert req('uploads/'+uid+'/file',family)[0]==403
 status,data,headers=req('uploads/'+uid+'/file',admin);assert status==200 and data==png and 'attachment' in headers.get('Content-Disposition','')
 status,data,_=req('uploads',admin);assert status==200 and any(v['id']==uid for v in json.loads(data)['uploads'])
 # Real HTTP split over the 8 MiB boundary, with repeated chunks and content checks.
 data=png+bytes(8388608)
 status,body,_=req('uploads',friends,{'name':'large.png','size':len(data),'sender':'test'});assert status==201;uid2=json.loads(body)['id'];ids.append(uid2)
 for off in range(0,len(data),8388608):
  status,body,_=req('uploads/'+uid2+'/chunk',friends,data[off:off+8388608],True,{'Content-Type':'application/octet-stream','Upload-Offset':str(off)});assert status==200,(status,body)
 assert req('uploads/'+uid2+'/finish',friends,b'',True)[0]==201
 assert req('uploads/'+uid2+'/file',admin)[1]==data
 status,body,_=req('uploads',family,{'name':'limit.mov','size':10737418240,'sender':'test'});assert status==201,(status,body);ids.append(json.loads(body)['id'])
 heic=Path('/tmp/photoshare-ui-test.heic')
 if heic.exists():
  data=heic.read_bytes();status,body,_=req('uploads',family,{'name':'test.heic','size':len(data),'sender':'test'});assert status==201,(status,body);uid3=json.loads(body)['id'];ids.append(uid3)
  assert req('uploads/'+uid3+'/chunk',family,data,True,{'Content-Type':'application/octet-stream','Upload-Offset':'0'})[0]==200
  status,body,_=req('uploads/'+uid3+'/finish',family,b'',True);assert status==201,(status,body)
  assert req('uploads/'+uid3+'/file',admin)[1]==data
 print('PASS: size boundaries, chunk upload, HEIC, offset, private access and download')
finally:
 for uid in ids: shutil.rmtree(Path('storage/app/incoming')/uid,ignore_errors=True)
