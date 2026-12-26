import copy,importlib.util,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
p=Path(__file__).resolve().parents[1]/'tools/sync/engine.py'
spec=importlib.util.spec_from_file_location('engine',p);engine=importlib.util.module_from_spec(spec);spec.loader.exec_module(engine)
class RecoveryTests(unittest.TestCase):
 def test_journal_save_flushes_file_then_directory(self):
  with tempfile.TemporaryDirectory() as d:
   events=[];real_fsync=engine.os.fsync;real_replace=engine.os.replace
   def fsync(fd):events.append('fsync');return real_fsync(fd)
   def replace(a,b):events.append('replace');return real_replace(a,b)
   with patch.object(engine.os,'fsync',fsync),patch.object(engine.os,'replace',replace):
    engine.save(Path(d)/'journal.json',{'pending':True})
   self.assertEqual(events,['fsync','replace','fsync'])

 def test_partial_apply_recovers_without_losing_baseline(self):
  with tempfile.TemporaryDirectory() as d:
   folder=Path(d);base={'admin_id':'11','schema':{},'tables':{'users':{}}}
   state={'local':copy.deepcopy(base),'remote':copy.deepcopy(base)}
   engine.save(folder/'baseline.json',base)
   state['local']['tables']['users']['1']={'name':'Local'}
   state['remote']['tables']['users']['2']={'name':'Remote'}
   failed=[False]
   def call(config,side,mode,payload=None):
    if mode=='snapshot':return copy.deepcopy(state[side])
    if side=='remote' and not failed[0]:failed[0]=True;raise engine.Conflict('Disconnected')
    self.assertEqual(state[side],payload['expected']);state[side]=copy.deepcopy(payload['desired']);return {'applied':True}
   with self.assertRaises(engine.Conflict):engine.cycle({},folder,call)
   self.assertTrue((folder/'journal.json').exists());self.assertEqual(engine.read(folder/'baseline.json'),base)
   engine.cycle({},folder,call)
   self.assertEqual(state['local'],state['remote']);self.assertEqual(len(state['local']['tables']['users']),2);self.assertFalse((folder/'journal.json').exists())
 def test_new_edit_during_recovery_pauses(self):
  with tempfile.TemporaryDirectory() as d:
   folder=Path(d);old={'admin_id':'11','schema':{},'tables':{'users':{}}};desired=copy.deepcopy(old);desired['tables']['users']['1']={'name':'Pending'}
   engine.save(folder/'journal.json',{'local':old,'remote':old,'desired':desired})
   changed=copy.deepcopy(old);changed['tables']['users']['1']={'name':'New edit'}
   def call(config,side,mode,payload=None):
    self.assertEqual(mode,'snapshot');return changed
   with self.assertRaises(engine.Conflict):engine.cycle({},folder,call)
   self.assertTrue((folder/'journal.json').exists());self.assertFalse((folder/'baseline.json').exists())
if __name__=='__main__':unittest.main()
