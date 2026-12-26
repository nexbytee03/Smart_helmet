import json,unittest,urllib.request,urllib.error
from pathlib import Path
KEY=(Path(__file__).resolve().parent / '.api-key').read_text().strip()
class Overview(unittest.TestCase):
 def post(self,p):
  req=urllib.request.Request('http://127.0.0.1:8299/api/readings',data=json.dumps({'serial_number':'DEMO-H01',**p}).encode(),headers={'Content-Type':'application/json','X-API-Key':KEY})
  try:r=urllib.request.urlopen(req)
  except urllib.error.HTTPError as e:r=e
  return r.status,json.loads(r.read())
 def test_fields_persist_and_humidity_alert(self):
  status,d=self.post({'battery_percentage':82,'humidity_detected':True,'gas_detected':False,'temperature_detected':False})
  self.assertEqual(status,201,d);self.assertEqual(d['alerts_created'],1)
  d=json.load(urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8299/api/demo',headers={'X-API-Key':KEY})))
  self.assertEqual(float(d['battery_percentage']),82);self.assertEqual(int(d['humidity_detected']),1)
  self.assertEqual(d['safety_status'],'DANGER')
 def test_missing_flags_unknown(self):
  self.assertEqual(self.post({'temperature':29})[0],201)
  d=json.load(urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8299/api/demo',headers={'X-API-Key':KEY})));self.assertEqual(d['safety_status'],'UNKNOWN')
 def test_invalid(self):
  for p in [{'battery_percentage':101},{'battery_percentage':-1},{'humidity_detected':'yes'}]:self.assertEqual(self.post(p)[0],400)
 def test_safe(self):
  p={k:False for k in ['flame_detected','temperature_detected','humidity_detected','gas_detected','fall_detected','impact_detected','sos_pressed']};p['helmet_worn']=True
  self.assertEqual(self.post(p)[0],201)
  d=json.load(urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8299/api/demo',headers={'X-API-Key':KEY})));self.assertEqual(d['safety_status'],'SAFE')
if __name__=='__main__':unittest.main()
