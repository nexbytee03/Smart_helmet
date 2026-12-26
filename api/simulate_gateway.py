"""Send one labeled demo reading: python3 simulate_gateway.py --event sos"""
import argparse,json,urllib.request,urllib.error
from pathlib import Path
parser=argparse.ArgumentParser()
parser.add_argument('--event',choices=['normal','sos','fall','flame','gas','temperature','humidity','combined'],default='sos')
args=parser.parse_args()
payload={'serial_number':'DEMO-H01','battery_percentage':82,'humidity_detected':False,'temperature':29.5,'humidity':65,'gas_level':420,'acceleration_x':0.1,'acceleration_y':0.2,'acceleration_z':9.81,'gyro_x':0,'gyro_y':0,'gyro_z':0,'helmet_worn':True,'fall_detected':False,'impact_detected':False,'flame_detected':False,'sos_pressed':False,'gas_detected':False,'temperature_detected':False}
flags={'sos':'sos_pressed','fall':'fall_detected','flame':'flame_detected','gas':'gas_detected','temperature':'temperature_detected','humidity':'humidity_detected'}
if args.event=='combined':payload.update(sos_pressed=True,flame_detected=True)
elif args.event in flags:payload[flags[args.event]]=True
key=Path(__file__).with_name('.api-key').read_text().strip()
req=urllib.request.Request('http://127.0.0.1:8299/api/readings',data=json.dumps(payload).encode(),headers={'Content-Type':'application/json','X-API-Key':key})
try:
    with urllib.request.urlopen(req,timeout=10) as response:print(response.status,response.read().decode())
except urllib.error.HTTPError as error:
    print(error.code,error.read().decode());raise SystemExit(1)
