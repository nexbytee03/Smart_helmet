import json, os, secrets, socket, subprocess, time, unittest, urllib.parse
from pathlib import Path
import test_portal
from test_portal import Client
ROOT=Path(__file__).resolve().parents[1]
MYSQL=os.environ.get('HELMET_TEST_MYSQL','mysql')
PHP=os.environ.get('HELMET_TEST_PHP','php')

class SupervisorRevision(unittest.TestCase):
 @classmethod
 def sql(cls,text):
  args=[MYSQL,'-u','root','-N','-B']
  if os.environ.get('HELMET_TEST_SOCKET'):args+=['--socket='+os.environ['HELMET_TEST_SOCKET']]
  return subprocess.check_output(args,input="SET time_zone='+00:00';\n"+text,text=True)
 @classmethod
 def setUpClass(cls):
  cls.name='helmet_revision_'+secrets.token_hex(5)
  cls.sql((ROOT/'config/schema.sql').read_text().replace('smart_helmet',cls.name))
  cls.addClassCleanup(lambda:cls.sql('DROP DATABASE `'+cls.name+'`'))
  hashed=subprocess.check_output([PHP,'-r',"echo password_hash('Revision-test-password', PASSWORD_DEFAULT);"],text=True)
  cls.sql(f"""USE {cls.name};
INSERT INTO users(user_id,name,email,password_hash,role) VALUES (1,'Supervisor One','one@example.invalid','{hashed}','supervisor'),(2,'Other Supervisor','two@example.invalid','{hashed}','supervisor'),(3,'Admin','admin@example.invalid','{hashed}','admin');
INSERT INTO workers(worker_id,name,supervisor_id,location_name) VALUES (1,'Alpha',1,'Site A'),(2,'Beta',1,'Site B'),(3,'Hidden',2,'Site A'),(4,'Unregistered',1,NULL);
INSERT INTO helmets(helmet_id,worker_id,serial_number) VALUES (1,1,'TEST-A'),(2,2,'TEST-B'),(3,3,'TEST-HIDDEN');
INSERT INTO sensor_data(helmet_id,temperature,humidity,gas_level,helmet_worn,flame_detected,temperature_detected,humidity_detected,gas_detected,fall_detected,impact_detected,sos_pressed) VALUES (1,31,60,400,1,0,0,0,1,0,0,0),(3,99,50,300,1,0,0,0,0,0,0,0);
INSERT INTO alerts(alert_id,helmet_id,alert_type,message) VALUES (1,1,'gas','Revision active hazard'),(2,3,'sos','Foreign alert');
""")
  with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
  cls.env=dict(os.environ,HELMET_DB_NAME=cls.name,HELMET_DB_HOST='localhost',HELMET_DB_USER='root',HELMET_DB_PASSWORD='',HELMET_DB_SOCKET=os.environ.get('HELMET_TEST_SOCKET','/tmp/mysql.sock'))
  cls.server=subprocess.Popen([PHP,'-S',f'127.0.0.1:{port}','router.php'],cwd=ROOT,env=cls.env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
  cls.addClassCleanup(cls.server.terminate)
  cls.previous=test_portal.BASE;test_portal.BASE=f'http://127.0.0.1:{port}'
  cls.addClassCleanup(setattr,test_portal,'BASE',cls.previous)
  for _ in range(80):
   try:Client().get('/');break
   except OSError:time.sleep(.05)
 @classmethod
 def client(cls,role='supervisor'):
  c=Client();s,b,url=c.login(role,'admin@example.invalid' if role=='admin' else 'one@example.invalid','Revision-test-password');assert s==200 and 'dashboard.php' in url,(s,url);return c
 def test_worksite_filter_and_authorization(self):
  c=self.client()
  d=json.loads(c.get('/api/get_worker_data.php?worksite=Site%20A')[1])
  self.assertEqual([int(w['worker_id']) for w in d['workers']],[1])
  self.assertEqual(json.loads(c.get('/api/get_worker_data.php?worksite=NoSite')[1])['workers'],[])
  self.assertEqual([int(w['worker_id']) for w in json.loads(c.get('/api/get_worker_data.php?unregistered=1')[1])['workers']],[4])
  self.assertEqual(c.get('/api/get_worker_data.php?worker_id=3')[0],404)
  self.assertIn('name="worksite"',c.get('/supervisor/supervisor_dashboard.php')[1])
 def test_alert_history_only_after_acknowledgment(self):
  c=self.client();url='/supervisor/worker_details.php?worker_id=1'
  self.assertNotIn('Revision active hazard',c.get('/supervisor/alert_history.php')[1])
  t=c.token(url)
  self.assertEqual(c.send('/actions/acknowledge_alert.php',{'csrf_token':t,'alert_id':2})[0],404)
  c.send('/actions/acknowledge_alert.php',{'csrf_token':t,'alert_id':1})
  d=json.loads(c.get('/api/get_worker_data.php?worker_id=1')[1])['worker']
  self.assertEqual(d['alerts'],[]);self.assertEqual(d['safety_status'],'DANGER')
  h=c.get('/supervisor/alert_history.php')[1]
  self.assertIn('Revision active hazard',h);self.assertNotIn('Foreign alert',h)
  self.assertNotIn('Revision active hazard',c.get('/supervisor/alert_history.php?worker_id=2')[1])
 def test_coordinates_removed_and_battery_hidden(self):
  columns=self.sql('USE '+self.name+'; SHOW COLUMNS FROM workers;')
  self.assertNotIn('latitude',columns);self.assertNotIn('longitude',columns)
  c=self.client();body=c.get('/supervisor/worker_details.php?worker_id=1')[1]
  self.assertNotIn('Coordinates',body);self.assertNotIn('Battery',body)
  d=json.loads(c.get('/api/get_worker_data.php?worker_id=1')[1])['worker']
  self.assertNotIn('latitude',d);self.assertNotIn('battery_percentage',d['helmets'][0]['reading'])
  self.assertNotIn('name="latitude"',self.client('admin').get('/admin/manage_workers.php')[1])
 def test_chart_history_order_and_scope(self):
  c=self.client();d=json.loads(c.get('/api/get_worker_data.php?worker_id=1')[1])['worker']
  self.assertIn('history',d['helmets'][0])
  points=d['helmets'][0]['history'];self.assertTrue(points)
  self.assertEqual([p['recorded_at'] for p in points],sorted(p['recorded_at'] for p in points))
  self.assertTrue(all(float(p['temperature'])!=99 for p in points))
  self.assertIn('chart.umd.min.js',c.get('/supervisor/worker_details.php?worker_id=1')[1])
 def test_migration_preserves_records_and_repeats(self):
  name='helmet_migration_'+secrets.token_hex(5)
  baseline='\n'.join((ROOT/p).read_text() for p in ['database/schema.sql','database/migrations/002_overview.sql','database/migrations/003_emergency_directory.sql'])
  self.sql(baseline.replace('smart_helmet',name))
  try:
   self.sql(f"USE {name}; INSERT INTO workers(name,latitude,longitude) VALUES ('Preserved',23.7,90.4);")
   migration=(ROOT/'database/migrations/004_remove_worker_coordinates.sql').read_text()
   for _ in range(2):self.sql('USE '+name+';'+migration)
   self.assertEqual(self.sql('USE '+name+';SELECT name FROM workers;').strip(),'Preserved')
   self.assertNotIn('latitude',self.sql('USE '+name+';SHOW COLUMNS FROM workers;'))
   self.assertIn('latitude',self.sql('USE '+name+';SHOW COLUMNS FROM emergency_institutions;'))
  finally:self.sql('DROP DATABASE '+name)
 def test_safe_requires_complete_recent_reading(self):
  code="require 'common/queries.php'; $r=array_fill_keys(array_keys(HAZARDS),0);$r['helmet_worn']=1;$r['reading_age_seconds']=0; $out=[state_for($r)];$r+=['temperature'=>30,'humidity'=>50,'gas_level'=>300];$out[]=state_for($r);$r['reading_age_seconds']=61;$out[]=state_for($r);echo json_encode($out);"
  states=json.loads(subprocess.check_output([PHP,'-r',code],cwd=ROOT,env=self.env))
  self.assertEqual([s['safety_status'] for s in states],['UNKNOWN','SAFE','OFFLINE'])
 def test_single_permanent_admin_in_database(self):
  statements=["INSERT INTO users(name,email,password_hash,role) VALUES ('Second','second@example.invalid','!','admin')", "DELETE FROM users WHERE role='admin'", "UPDATE users SET role='supervisor' WHERE role='admin'", "UPDATE users SET user_id=99 WHERE role='admin'"]
  for statement in statements:
   args=[MYSQL,'-u','root','-N','-B']
   if os.environ.get('HELMET_TEST_SOCKET'):args+=['--socket='+os.environ['HELMET_TEST_SOCKET']]
   result=subprocess.run(args,input='USE '+self.name+';'+statement,text=True,capture_output=True)
   self.assertNotEqual(result.returncode,0,statement)
  self.assertEqual(self.sql("USE "+self.name+";SELECT COUNT(*) FROM users WHERE role='admin';").strip(),'1')
 def test_admin_can_delete_unlinked_records(self):
  self.sql("USE "+self.name+";INSERT INTO users(user_id,name,email,password_hash,role) VALUES (50,'Disposable','disposable@example.invalid','!','supervisor');INSERT INTO workers(worker_id,name,supervisor_id) VALUES (50,'Disposable worker',50);")
  c=self.client('admin');token=c.token('/admin/manage_workers.php')
  self.assertEqual(c.send('/actions/delete_worker.php',{'id':50})[0],403)
  self.assertEqual(c.get('/actions/delete_worker.php?id=50')[0],405)
  self.assertIn('assigned helmet',c.send('/actions/delete_worker.php',{'csrf_token':token,'id':1})[1])
  self.assertIn('/actions/delete_worker.php',c.get('/admin/manage_workers.php')[1])
  self.assertIn('/actions/delete_supervisor.php',c.get('/admin/manage_supervisors.php')[1])
  self.assertIn('assigned workers',c.send('/actions/delete_supervisor.php',{'csrf_token':token,'id':50})[1])
  self.assertIn('Worker deleted',c.send('/actions/delete_worker.php',{'csrf_token':token,'id':50})[1])
  self.assertIn('Supervisor deleted',c.send('/actions/delete_supervisor.php',{'csrf_token':token,'id':50})[1])
  self.assertIn('Supervisor not found',c.send('/actions/delete_supervisor.php',{'csrf_token':token,'id':3})[1])
  self.assertEqual(self.sql('USE '+self.name+';SELECT COUNT(*) FROM workers WHERE worker_id=50;').strip(),'0')
  supervisor=self.client();token=supervisor.token('/supervisor/supervisor_dashboard.php')
  self.assertEqual(supervisor.send('/actions/delete_worker.php',{'csrf_token':token,'id':1})[0],403)
 def test_connection_states(self):
  code="require 'common/queries.php'; $r=array_fill_keys(array_keys(HAZARDS),0); $r['helmet_worn']=1;$r['reading_age_seconds']=61;$r['sos_pressed']=1; echo json_encode([state_for($r),state_for(null)]);"
  states=json.loads(subprocess.check_output([PHP,'-r',code],cwd=ROOT,env=self.env))
  self.assertEqual(states[0]['safety_status'],'OFFLINE');self.assertEqual(states[0]['last_known_status'],'DANGER')
  self.assertEqual(states[1]['safety_status'],'UNKNOWN')
if __name__=='__main__':unittest.main()
