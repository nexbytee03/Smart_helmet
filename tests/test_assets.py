"""Asset delivery regression checks; isolated PHP server, no database required."""
import hashlib,os,socket,subprocess,time,unittest,urllib.request,urllib.error
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
class Assets(unittest.TestCase):
 @classmethod
 def setUpClass(cls):
  with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
  cls.base=f'http://127.0.0.1:{port}'
  cls.server=subprocess.Popen([os.environ.get('HELMET_TEST_PHP','php'),'-S',f'127.0.0.1:{port}','router.php'],cwd=ROOT,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
  cls.addClassCleanup(cls.server.wait);cls.addClassCleanup(cls.server.terminate)
  for _ in range(60):
   try:
    with socket.create_connection(('127.0.0.1',port),timeout=.2):return
   except OSError:time.sleep(.05)
  raise RuntimeError('PHP server did not start')
 def test_css_is_cacheable_and_matches_source(self):
  for path in ['assets/style.css','assets/vendor/tabler/tabler.min.css']:
   with urllib.request.urlopen(self.base+'/'+path+'?v=test') as r:
    self.assertEqual(r.headers.get_content_type(),'text/css');self.assertEqual(r.headers.get('X-Content-Type-Options'),'nosniff')
    self.assertIn('max-age=86400',r.headers.get('Cache-Control',''));self.assertEqual(r.read(),(ROOT/path).read_bytes())
 def test_versioned_url_tracks_content(self):
  helper=ROOT/'common/assets.php';self.assertTrue(helper.exists())
  code="require 'common/assets.php';echo asset_url('/assets/style.css');"
  value=subprocess.check_output([os.environ.get('HELMET_TEST_PHP','php'),'-r',code],cwd=ROOT,text=True)
  self.assertEqual(value,'/assets/style.css?v='+hashlib.sha256((ROOT/'assets/style.css').read_bytes()).hexdigest()[:16])
 def test_private_paths_stay_blocked(self):
  for path in ['/config/local.php','/tools/sync/bridge.php','/assets/unknown.css']:
   with self.assertRaises(urllib.error.HTTPError) as e:urllib.request.urlopen(self.base+path)
   self.assertEqual(e.exception.code,404);e.exception.close()
if __name__=='__main__':unittest.main()
