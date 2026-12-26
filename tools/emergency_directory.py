"""Validate the reviewed directory, export CSV, or import via the PHP DB connection."""
import argparse,csv,datetime,json,re,subprocess
from pathlib import Path
from urllib.parse import urlparse
ROOT=Path(__file__).resolve().parents[1]
SOURCE=ROOT/'ai_service/dhaka_emergency_services.json'
TYPES={'emergency_hospital','ambulance','trauma_care','fire_service','burn_care','emergency_dispatch'}
def validate(rows):
 if not isinstance(rows,list) or not rows:raise ValueError('Expected a nonempty directory')
 seen=set()
 def require(ok,msg):
  if not ok:raise ValueError(msg)
 def url(s):return isinstance(s,str) and urlparse(s).scheme=='https' and bool(urlparse(s).hostname)
 for r in rows:
  require(isinstance(r,dict),'Invalid record')
  needed={'institution_id','name','record_kind','city','coverage','area','address','latitude','longitude','service_types','contacts','description','source_url','last_verified','verification_method','availability_status'}
  require(set(r)==needed,'Unexpected or missing fields')
  id=r['institution_id'];require(isinstance(id,str) and re.fullmatch(r'[A-Z0-9-]{1,64}',id) and id not in seen,'Invalid/duplicate ID');seen.add(id)
  for k,limit in [('name',200),('coverage',100),('description',4000)]:require(isinstance(r[k],str) and 0<len(r[k].strip())<=limit,'Invalid '+k)
  for k,limit in [('city',100),('area',100),('address',500)]:require(r[k] is None or isinstance(r[k],str) and 0<len(r[k])<=limit,'Invalid '+k)
  require(r['record_kind'] in {'facility','dispatch'},'Invalid kind')
  require(r['record_kind']!='facility' or bool(r['city']) and bool(r['address']),'Facility needs city/address')
  lat,lon=r['latitude'],r['longitude'];require((lat is None)==(lon is None),'Coordinate pair missing')
  if lat is not None:
   require(type(lat) in (int,float) and type(lon) in (int,float) and -90<=lat<=90 and -180<=lon<=180,'Invalid coordinates')
  require(r['record_kind']!='dispatch' or lat is None,'Dispatch is not a proximity candidate')
  types=r['service_types'];require(isinstance(types,list) and types and all(isinstance(t,str) and t in TYPES for t in types) and len(set(types))==len(types),'Invalid service types')
  require(url(r['source_url']) and len(r['source_url'])<=1000,'Invalid source URL')
  date=datetime.date.fromisoformat(r['last_verified']);require(date<=datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=6))).date(),'Future verification date')
  require(r['verification_method']=='official_website_review','Unsupported verification method')
  require(r['availability_status']=='unknown','Cannot infer real-time availability')
  require(isinstance(r['contacts'],list),'Invalid contacts')
  for c in r['contacts']:
   require(isinstance(c,dict) and set(c)=={'label','phone','source_url'},'Invalid contact')
   require(isinstance(c['label'],str) and 0<len(c['label'])<=200 and url(c['source_url']),'Missing contact source/label')
   require(c['phone'] is None or isinstance(c['phone'],str) and re.fullmatch(r'(?:\d{3,5}|0\d{9,10}|\+880\d{9,10})',c['phone']),'Invalid phone')
 return rows

def main():
 parser=argparse.ArgumentParser();parser.add_argument('--apply',action='store_true');parser.add_argument('--export-csv',action='store_true');args=parser.parse_args()
 rows=validate(json.loads(SOURCE.read_text()))
 if args.export_csv:
  target=SOURCE.with_suffix('.csv')
  with target.open('w',newline='',encoding='utf-8') as f:
   w=csv.DictWriter(f,fieldnames=list(rows[0]));w.writeheader()
   for row in rows:w.writerow({k:json.dumps(v,ensure_ascii=False) if isinstance(v,list) else v for k,v in row.items()})
  print('CSV export: '+str(target))
 if args.apply:
  r=subprocess.run(['php',str(ROOT/'tools/import_emergency.php')],input=json.dumps(rows),text=True,capture_output=True)
  if r.returncode:raise SystemExit(r.stderr)
  print(r.stdout,end='')
 else:print(json.dumps({'validated_records':len(rows),'mode':'dry-run','coordinate_records':sum(r['latitude'] is not None for r in rows)}))
if __name__=='__main__':main()
