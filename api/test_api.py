import json, os, unittest, urllib.request, urllib.error
from pathlib import Path
BASE = os.environ.get('HELMET_URL', 'http://127.0.0.1:8299')
KEY = os.environ.get('HELMET_API_KEY') or Path(__file__).with_name('.api-key').read_text().strip()
class API(unittest.TestCase):
    def post(self, data, key=KEY):
        body = data if isinstance(data, bytes) else json.dumps(data).encode()
        req=urllib.request.Request(BASE+'/api/readings',data=body,headers={'Content-Type':'application/json','X-API-Key':key})
        try: response=urllib.request.urlopen(req)
        except urllib.error.HTTPError as error: response=error
        return response.status, response.read()
    def test_invalid_requests(self):
        for payload in [b'{', [], {}, {'serial_number':'DEMO-H01','humidity':101}, {'serial_number':'DEMO-H01','gas_level':-1}, {'serial_number':'DEMO-H01','sos_pressed':'yes'}, {'serial_number':'DEMO-H01','temperature':float('nan')}, {'serial_number':'DEMO-H01','typo':1}]:
            with self.subTest(payload=payload): self.assertEqual(self.post(payload)[0],400)
    def test_auth(self): self.assertEqual(self.post({'serial_number':'DEMO-H01','temperature':28},'wrong')[0],401)
    def test_unknown_helmet(self): self.assertEqual(self.post({'serial_number':'UNKNOWN-TEST-HELMET','temperature':28})[0],404)
    def test_valid_normal(self):
        status, body=self.post({'serial_number':'DEMO-H01','temperature':28.5,'humidity':60,'gas_level':410,'helmet_worn':True,'sos_pressed':False})
        self.assertEqual(status,201,body)
        self.assertEqual(json.loads(body)['alerts_created'],0)
    def test_valid_multiple_alerts(self):
        status,body=self.post({'serial_number':'DEMO-H01','temperature':29.5,'humidity':65,'gas_level':420,'helmet_worn':True,'sos_pressed':True,'flame_detected':1})
        self.assertEqual(status,201,body)
        self.assertEqual(json.loads(body)['alerts_created'],2)
if __name__=='__main__': unittest.main()
