import copy,json,subprocess,unittest
from pathlib import Path
import test_supervisor_revision as fixtures
PHP=fixtures.PHP
ROOT=Path(__file__).resolve().parents[1]
class BridgeTests(unittest.TestCase):
 def test_transaction_guards_and_reset(self):
  bridge=ROOT/'tools/sync/bridge.php';self.assertTrue(bridge.exists(),'Database bridge not implemented')
  fixture=fixtures.SupervisorRevision;fixture.setUpClass()
  try:
   def call(mode,payload=None,ok=True):
    r=subprocess.run([PHP,str(bridge),mode],input=json.dumps(payload) if payload is not None else '',text=True,capture_output=True,env=fixture.env)
    if ok:self.assertEqual(r.returncode,0,r.stderr);return json.loads(r.stdout)
    self.assertNotEqual(r.returncode,0);return r
   original=call('snapshot');self.assertEqual(len(original['tables']['users']),2)
   admin_before=fixture.sql('USE '+fixture.name+";SELECT CONCAT(email,':',password_hash) FROM users WHERE role='admin';")
   desired=copy.deepcopy(original);key=next(k for k,v in desired['tables']['workers'].items() if v['worker_id']=='1');desired['tables']['workers'][key]['name']='SQL edited worker'
   call('apply',{'expected':original,'desired':desired});self.assertEqual(call('snapshot'),desired)
   # A second apply with an obsolete expected snapshot must not overwrite concurrent edits.
   fixture.sql('USE '+fixture.name+";UPDATE workers SET name='Concurrent edit' WHERE worker_id=1;")
   call('apply',{'expected':original,'desired':desired},ok=False)
   current=call('snapshot');self.assertEqual(current['tables']['workers'][key]['name'],'Concurrent edit')
   bad=copy.deepcopy(current);u=next(iter(bad['tables']['users']));bad['tables']['users'][u]['role']='admin'
   call('apply',{'expected':current,'desired':bad},ok=False)
   # A FK failure after an earlier successful INSERT rolls back the whole batch.
   invalid=copy.deepcopy(current)
   new_user=copy.deepcopy(next(iter(invalid['tables']['users'].values())))
   new_user.update(user_id='999',email='rollback@example.invalid')
   invalid['tables']['users']['["999"]']=new_user
   invalid['tables']['workers'][key]['supervisor_id']='999999'
   call('apply',{'expected':current,'desired':invalid},ok=False)
   self.assertEqual(call('snapshot'),current)
   call('--reset-keep-admin')
   empty=call('snapshot');self.assertTrue(all(not rows for rows in empty['tables'].values()))
   self.assertEqual(admin_before,fixture.sql('USE '+fixture.name+";SELECT CONCAT(email,':',password_hash) FROM users WHERE role='admin';"))
  finally:fixture.doClassCleanups()
if __name__=='__main__':unittest.main()
