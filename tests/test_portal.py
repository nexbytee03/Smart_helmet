import json, re, unittest, urllib.request, urllib.error, urllib.parse, http.cookiejar, os
BASE=os.environ.get('HELMET_URL','http://127.0.0.1:8299')
class Client:
 def __init__(self): self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 def get(self,path): return self.send(path)
 def send(self,path,data=None):
  req=urllib.request.Request(BASE+path,data=urllib.parse.urlencode(data).encode() if data is not None else None)
  try:r=self.opener.open(req)
  except urllib.error.HTTPError as e:r=e
  with r:
   return r.status,r.read().decode(),r.url
 def token(self,path):
  status,body,_=self.get(path);assert status==200,(status,body)
  match=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body);assert match,'Missing CSRF field'
  return match.group(1)
 def login(self,role,email,password):
  token=self.token('/'+role+'/'+role+'_login.php')
  return self.send('/actions/login_process.php',dict(csrf_token=token,role=role,email=email,password=password))
class Portal(unittest.TestCase):
 def test_home(self):
  status,body,_=Client().get('/');self.assertEqual(status,200);self.assertIn('Supervisor Portal',body);self.assertIn('Admin Portal',body)
 def test_guard(self):
  c=Client();self.assertIn('supervisor_login.php',c.get('/supervisor/supervisor_dashboard.php')[2])
  self.assertEqual(c.get('/api/get_worker_data.php?worker_id=7')[0],401)
 def test_secrets_blocked(self):
  for path in ['/api/.api-key','/config/schema.sql','/database/schema.sql','/config/db.php']:
   self.assertIn(Client().get(path)[0],[403,404])
 def test_login_requires_csrf(self):
  self.assertEqual(Client().send('/actions/login_process.php',{'email':'nobody@example.invalid','password':'x','role':'supervisor'})[0],403)
if __name__=='__main__':unittest.main()
