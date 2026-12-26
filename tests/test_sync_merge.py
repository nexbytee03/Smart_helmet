import importlib.util,unittest
from pathlib import Path
p=Path(__file__).resolve().parents[1]/'tools/sync/engine.py'
class MergeTests(unittest.TestCase):
 def setUp(self):
  self.assertTrue(p.exists(),'Sync engine has not been implemented')
  spec=importlib.util.spec_from_file_location('engine',p);self.m=importlib.util.module_from_spec(spec);spec.loader.exec_module(self.m)
 def test_one_sided_add_update_delete(self):
  b={'users':{'1':{'name':'Old'}}}
  self.assertEqual(self.m.merge(b,{'users':{}},b),{'users':{}})
  self.assertEqual(self.m.merge(b,b,{'users':{'1':{'name':'New'},'2':{'name':'Added'}}}),{'users':{'1':{'name':'New'},'2':{'name':'Added'}}})
 def test_conflicting_edits_and_insert_collision(self):
  for base in [{'users':{}},{'users':{'1':{'name':'Before'}}}]:
   with self.assertRaises(self.m.Conflict):self.m.merge(base,{'users':{'1':{'name':'Left'}}},{'users':{'1':{'name':'Right'}}})
 def test_delete_vs_edit_conflicts(self):
  with self.assertRaises(self.m.Conflict):self.m.merge({'users':{'1':{'name':'Before'}}},{'users':{}},{'users':{'1':{'name':'After'}}})
 def test_identical_change(self):
  a={'users':{'1':{'name':'After'}}};self.assertEqual(self.m.merge({'users':{}},a,a),a)
 def test_conflict_message_hides_values(self):
  try:self.m.merge({'users':{}},{'users':{'1':{'password_hash':'private-left'}}},{'users':{'1':{'password_hash':'private-right'}}})
  except self.m.Conflict as e:self.assertNotIn('private',str(e));self.assertIn('users',str(e))
if __name__=='__main__':unittest.main()
