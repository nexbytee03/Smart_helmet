#!/usr/bin/env python3
"""Private, journaled three-way synchronization. No third-party Python dependencies."""
import argparse, copy, fcntl, json, os, subprocess, time
from pathlib import Path

class Conflict(Exception):
    pass

def merge(base, left, right):
    result={}
    if set(base)!=set(left) or set(base)!=set(right):
        raise Conflict('Table mismatch')
    for table in base:
        rows={}
        for key in sorted(set(base[table])|set(left[table])|set(right[table])):
            b,l,r=(state[table].get(key) for state in (base,left,right))
            if l==r: value=l
            elif l==b: value=r
            elif r==b: value=l
            else: raise Conflict(f'Conflicting changes: {table} record {key}')
            if value is not None: rows[key]=value
        result[table]=rows
    return result

def sync_directory(folder):
    fd=os.open(folder,os.O_RDONLY)
    try:os.fsync(fd)
    finally:os.close(fd)

def save(path, data):
    temp=path.with_suffix('.tmp')
    fd=os.open(temp,os.O_WRONLY|os.O_CREAT|os.O_TRUNC,0o600)
    with os.fdopen(fd,'w') as f:
        json.dump(data,f);f.flush();os.fsync(f.fileno())
    os.replace(temp,path)
    sync_directory(path.parent)

def read(path):
    return json.loads(path.read_text())

def transport(config, side, mode, payload=None):
    result=subprocess.run(config[side]+[mode],input=json.dumps(payload) if payload else '',text=True,capture_output=True,timeout=45)
    if result.returncode:
        raise Conflict(f'{side}: database unavailable, changed concurrently, or rejected a constraint. No automatic overwrite.')
    return json.loads(result.stdout)

def cycle(config, folder, call=transport):
    baseline=folder/'baseline.json';journal=folder/'journal.json'
    if journal.exists():
        job=read(journal)
        for side in ('local','remote'):
            current=call(config,side,'snapshot')
            if current==job['desired']: continue
            if current!=job[side]:raise Conflict(f'{side}: pending synchronization meets a new edit; review required')
            call(config,side,'apply',{'expected':current,'desired':job['desired']})
        save(baseline,job['desired']);journal.unlink();sync_directory(folder)
    left=call(config,'local','snapshot');right=call(config,'remote','snapshot')
    if left['schema']!=right['schema'] or left['admin_id']!=right['admin_id']:
        raise Conflict('Schema or fixed admin identity mismatch')
    if not baseline.exists():
        if left!=right:raise Conflict('Initial databases differ; review before establishing baseline')
        save(baseline,left);return
    base=read(baseline)
    if base['schema']!=left['schema'] or base['admin_id']!=left['admin_id']:
        raise Conflict('Schema changed since baseline; review required')
    desired=copy.deepcopy(left);desired['tables']=merge(base['tables'],left['tables'],right['tables'])
    if left==right==desired:
        save(baseline,desired);return
    save(journal,{'local':left,'remote':right,'desired':desired})
    # Journal is durable before either endpoint changes. Retry is idempotent.
    for side,current in [('local',left),('remote',right)]:
        if current!=desired:call(config,side,'apply',{'expected':current,'desired':desired})
    save(baseline,desired);journal.unlink();sync_directory(folder)

def main():
    parser=argparse.ArgumentParser();parser.add_argument('--config',required=True);parser.add_argument('--once',action='store_true');args=parser.parse_args()
    config=read(Path(args.config));folder=Path(config['state_dir']);folder.mkdir(parents=True,exist_ok=True,mode=0o700)
    with (folder/'lock').open('w') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:return
        while True:
            try:
                cycle(config,folder);status={'ok':True,'checked_at':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())}
            except (Conflict,subprocess.SubprocessError,OSError,ValueError,KeyError) as exc:
                # Transport errors can contain paths, but never include returned database rows.
                status={'ok':False,'checked_at':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'message':str(exc) if isinstance(exc,Conflict) else type(exc).__name__+'; sync paused'}
            save(folder/'status.json',status)
            if args.once:
                print(json.dumps(status));return 0 if status['ok'] else 1
            time.sleep(config.get('interval_seconds',15))
if __name__=='__main__':raise SystemExit(main())
