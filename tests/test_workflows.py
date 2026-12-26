import os, json, time, unittest, subprocess, urllib.request
from pathlib import Path
from test_portal import Client
ROOT=Path(__file__).resolve().parents[1]
class Workflows(unittest.TestCase):
 @classmethod
 def setUpClass(cls):
  cls.tag='PortalTest'+str(time.time_ns())
  cls.fixture=json.loads(subprocess.check_output(['php',str(ROOT/'tests/fixture.php'),cls.tag]))
  cls.credentials=json.loads(Path(os.environ.get('HELMET_TEST_CREDENTIALS',str(ROOT/'.local-credentials.json'))).read_text())
 @classmethod
 def tearDownClass(cls):subprocess.run(['php',str(ROOT/'tests/fixture.php'),cls.tag,'cleanup'],check=True)
 def admin(self):
  c=Client();d=self.credentials['admin'];s,b,u=c.login('admin',d['email'],d['password']);self.assertEqual(s,200);self.assertIn('admin_dashboard.php',u);return c
 def supervisor(self):
  c=Client();d=self.credentials['supervisor'];s,b,u=c.login('supervisor',d['email'],d['password']);self.assertEqual(s,200);self.assertIn('supervisor_dashboard.php',u);return c
 def test_wrong_credentials_and_wrong_role(self):
  c=Client();s,b,u=c.login('supervisor',self.credentials['supervisor']['email'],'wrong');self.assertIn('Invalid email or password',b)
  d=self.credentials['admin'];s,b,u=c.login('supervisor',d['email'],d['password']);self.assertIn('supervisor_login.php',u)
 def test_assignment_isolation(self):
  c=self.supervisor();f=self.fixture
  self.assertEqual(c.get('/supervisor/worker_details.php?worker_id='+str(f['worker_id']))[0],404)
  self.assertEqual(c.get('/api/get_worker_data.php?worker_id='+str(f['worker_id']))[0],404)
  data=json.loads(c.get('/api/get_worker_data.php')[1]);self.assertNotIn(f['worker_id'],[int(w['worker_id']) for w in data['workers']])
  token=c.token('/supervisor/supervisor_dashboard.php');self.assertEqual(c.send('/actions/acknowledge_alert.php',{'csrf_token':token,'alert_id':f['alert_id']})[0],404)
  self.assertEqual(c.get('/admin/manage_workers.php')[0],403)
  self.assertEqual(c.send('/actions/save_worker.php',{'csrf_token':token,'name':'unauthorized'})[0],403)
 def test_acknowledge_logout_and_csrf(self):
  c=Client();f=self.fixture;c.login('supervisor',f['email'],f['password'])
  path='/supervisor/worker_details.php?worker_id='+str(f['worker_id']);token=c.token(path)
  self.assertEqual(c.send('/actions/acknowledge_alert.php',{'alert_id':f['alert_id']})[0],403)
  self.assertEqual(c.get('/actions/acknowledge_alert.php?alert_id='+str(f['alert_id']))[0],405)
  self.assertEqual(c.send('/actions/acknowledge_alert.php',{'csrf_token':token,'alert_id':f['alert_id']})[0],200)
  data=json.loads(c.get('/api/get_worker_data.php?worker_id='+str(f['worker_id']))[1]);self.assertEqual(data['worker']['alerts'],[]);self.assertIn('SOS',c.get('/supervisor/alert_history.php')[1])
  token=c.token(path);c.send('/actions/logout.php',{'csrf_token':token});self.assertEqual(c.get('/api/get_worker_data.php')[0],401)
 def test_admin_create_edit_and_validation(self):
  c=self.admin();t=self.tag
  token=c.token('/admin/manage_supervisors.php')
  s,b,u=c.send('/actions/save_supervisor.php',{'csrf_token':token,'name':t+' managed','email':t+'-managed@example.invalid','password':'Portal-test-password-123'})
  self.assertEqual(s,200);self.assertIn('Supervisor saved',b)
  token=c.token('/admin/manage_workers.php');bad={'csrf_token':token,'name':t+' managed','location_name':'x'*256}
  self.assertIn('Check location_name',c.send('/actions/save_worker.php',bad)[1])
  payload={'csrf_token':token,'name':t+' managed','department':'Tests','supervisor_id':self.fixture['supervisor_id'],'phone':'','location_name':'Test site'}
  self.assertIn('Worker saved',c.send('/actions/save_worker.php',payload)[1])
  sc=Client();sc.login('supervisor',self.fixture['email'],self.fixture['password']);workers=json.loads(sc.get('/api/get_worker_data.php')[1])['workers'];worker=next(w for w in workers if w['name']==t+' managed')
  payload.update(id=worker['worker_id'],location_name='Edited test location');self.assertIn('Worker saved',c.send('/actions/save_worker.php',payload)[1])
  token=c.token('/admin/manage_helmets.php');p={'csrf_token':token,'serial_number':t+'-managed','worker_id':worker['worker_id'],'status':'active'}
  self.assertIn('Helmet saved',c.send('/actions/save_helmet.php',p)[1]);self.assertIn('already registered',c.send('/actions/save_helmet.php',p)[1])
  d=json.loads(sc.get('/api/get_worker_data.php?worker_id='+str(worker['worker_id']))[1])['worker'];self.assertEqual(d['location_name'],'Edited test location');self.assertEqual(d['safety_status'],'UNKNOWN')
 def test_demo_endpoint_protected(self):self.assertEqual(Client().get('/api/demo')[0],401)
if __name__=='__main__':unittest.main()
