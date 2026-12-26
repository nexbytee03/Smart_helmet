import unittest,importlib.util,json,copy,subprocess,os,secrets
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
class EmergencyTests(unittest.TestCase):
 def load(self):
  path=ROOT/'tools/emergency_directory.py'
  self.assertTrue(path.exists(),'Emergency directory validator must exist')
  spec=importlib.util.spec_from_file_location('directory',path);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
  return m,json.loads((ROOT/'datasets/emergency/dhaka_emergency_services.json').read_text())
 def test_directory_validation(self):
  m,rows=self.load();self.assertEqual(len(m.validate(rows)),4)
  for mutate in [lambda r:r.append(copy.deepcopy(r[0])),lambda r:r[0].update(latitude=23.8),lambda r:r[0].update(last_verified='2099-01-01'),lambda r:r[0]['contacts'][0].update(phone='made up'),lambda r:r[0].update(service_types=['invented']),lambda r:r[0].update(source_url='javascript:alert(1)')]:
   bad=copy.deepcopy(rows);mutate(bad)
   with self.assertRaises(ValueError):m.validate(bad)
 def test_import_repeat_and_conflict(self):
  m,rows=self.load();name='helmet_emergency_test_'+secrets.token_hex(5)
  def sql(q):return subprocess.run(['mysql','-u','root','-N','-B'],input=q,text=True,capture_output=True,check=True).stdout.strip()
  def run(data):return subprocess.run(['php',str(ROOT/'tools/import_emergency.php')],input=json.dumps(data),env=dict(os.environ,HELMET_DB_NAME=name),text=True,capture_output=True)
  try:
   sql('CREATE DATABASE '+name)
   a=run(rows);self.assertEqual(a.returncode,0,a.stderr);self.assertEqual(json.loads(a.stdout)['inserted'],4)
   b=run(rows);self.assertEqual(b.returncode,0,b.stderr);self.assertEqual(json.loads(b.stdout)['inserted'],0)
   bad=copy.deepcopy(rows);bad[-1]['name']='Changed without review';new=copy.deepcopy(rows[0]);new['institution_id']='TEST-ROLLBACK';bad.insert(0,new);r=run(bad);self.assertNotEqual(r.returncode,0)
   self.assertEqual(sql(f'USE {name}; SELECT COUNT(*) FROM emergency_institutions;'),'4')
   self.assertEqual(sql(f'USE {name}; SELECT COUNT(*) FROM emergency_service_categories;'),'8')
  finally:sql('DROP DATABASE IF EXISTS '+name)
if __name__=='__main__':unittest.main(verbosity=2)
