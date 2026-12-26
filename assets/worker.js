const charts=new Map();
let lastDashboardRefresh=null;
const container=document.getElementById('helmet-readings');const workerId=container.dataset.workerId;
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const flag=v=>v==null?'Unknown':Number(v);const value=(v,unit='')=>v==null?'Unknown':esc(v)+unit;
const badge=s=>'<span class="badge text-bg-'+({SAFE:'success',DANGER:'danger',UNKNOWN:'secondary',OFFLINE:'secondary',new:'danger',acknowledged:'warning',resolved:'success'}[s]||'secondary')+'">'+esc(s)+'</span>';
const hazardFields={Fire:'flame_detected',Temperature:'temperature_detected',Gas:'gas_detected',Fall:'fall_detected',Impact:'impact_detected',SOS:'sos_pressed'};
function updateEmergencyHazards(helmets){
 const active=Object.values(hazardFields).filter(field=>helmets.some(helmet=>(helmet.pending_hazards||[]).includes(field)||(helmet.status==='active'&&!helmet.is_stale&&Number(helmet.reading?.[field])===1)));
 document.dispatchEvent(new CustomEvent('helmet-hazards',{detail:active}));
}
async function refreshWorker(){try{const r=await fetch('/api/get_worker_data.php?worker_id='+workerId,{cache:'no-store'});if(r.status===401){location.href='/supervisor/supervisor_login.php';return}if(r.status===404){location.href='/supervisor/supervisor_dashboard.php';return}if(!r.ok)throw Error('Unavailable');const {worker:w,csrf_token:csrf}=await r.json();document.getElementById('worker-state').innerHTML=badge(w.safety_status);
updateEmergencyHazards(w.helmets);
container.innerHTML=w.helmets.map(h=>{const d=h.reading||{};return '<section class="card card-body mb-3"><div class="d-flex justify-content-between"><h2 class="h5">'+esc(h.serial_number)+'</h2>'+'<span data-helmet-safety data-last-known="'+esc(h.last_known_status)+'">'+badge(h.safety_status)+'</span></div><p class="small text-muted">Helmet assignment: '+esc(h.status)+'</p><dl class="row"><dt class="col-sm-4">Connection status</dt><dd class="col-sm-8"><strong data-connection>'+(!h.reading?'UNKNOWN':h.is_stale?'OFFLINE':'ONLINE')+'</strong><div class="small text-muted" data-connection-note>'+(!h.reading?'No sensor reading received.':h.is_stale?'No valid reading within the last 60 seconds.':'Sensor data received within the last 60 seconds.')+'</div></dd><dt class="col-sm-4">Last sensor update (UTC)</dt><dd class="col-sm-8" data-sensor-update>'+esc(d.recorded_at||'No reading received')+'</dd></dl><p class="small text-muted" data-safety-note>'+(h.pending_hazards?.length?'Hazard awaiting supervisor acknowledgment.':h.is_stale&&h.reading?'Last known safety: '+esc(h.last_known_status)+'. Displayed measurements are historical.':'Connection freshness and worker safety are assessed separately.')+'</p><div class="row g-3 mb-3">'+[['Temperature',value(d.temperature,' °C')],['Humidity',value(d.humidity,' %')],['Gas (raw ADC)',value(d.gas_level)]].map(([k,v])=>'<div class="col-6 col-lg-3"><div class="small text-muted">'+k+'</div><div class="metric">'+v+'</div></div>').join('')+'</div><div>'+Object.entries(hazardFields).filter(([k,f])=>f!=='impact_detected').map(([k,f])=>'<span class="flag '+((h.pending_hazards||[]).includes(f)||Number(d[f])===1?'active':'')+'">'+k+': '+((h.pending_hazards||[]).includes(f)?'1':flag(d[f]))+'</span>').join('')+'</div><p class="small mt-3 mb-0">Helmet worn: '+(d.helmet_worn==null?'Unknown':Number(d.helmet_worn)?'Yes':'No')+'</p></section>'}).join('')||'<div class="card card-body">No helmet assigned.</div>';
document.getElementById('alert-list').innerHTML='<div class="card table-responsive"><table class="table mb-0"><thead><tr><th>Helmet / hazard</th><th>Time (UTC)</th><th>Status</th><th>Action</th></tr></thead><tbody>'+w.alerts.map(a=>'<tr><td>'+esc(a.serial_number)+'<br><strong>'+esc(a.alert_type.toUpperCase())+'</strong><div class="small text-muted">'+esc(a.message)+'</div></td><td>'+esc(a.triggered_at)+'</td><td>'+badge(a.status)+'</td><td>'+(a.status==='new'?'<form method="post" action="/actions/acknowledge_alert.php"><input type="hidden" name="csrf_token" value="'+esc(csrf)+'"><input type="hidden" name="alert_id" value="'+esc(a.alert_id)+'"><button class="btn btn-sm btn-outline-success">Acknowledge</button></form>':'—')+'</td></tr>').join('')+(w.alerts.length?'':'<tr><td colspan="4">No unacknowledged alerts.</td></tr>')+'</tbody></table></div>';
updateCharts(w.helmets);lastDashboardRefresh=new Date().toISOString();document.getElementById('sync-status').textContent='Dashboard refreshed: '+lastDashboardRefresh+' (UTC). This is the browser refresh time, not a new helmet reading.';}catch(e){
 updateEmergencyHazards([]);
 document.getElementById('sync-status').textContent='Server unreachable — current helmet connection and safety cannot be verified. Dashboard last refreshed: '+(lastDashboardRefresh||'Never')+'. Displayed readings are historical.';
 document.getElementById('worker-state').innerHTML=badge('UNKNOWN');
 container.querySelectorAll('[data-connection]').forEach(el=>el.textContent='UNKNOWN');
 container.querySelectorAll('[data-connection-note]').forEach(el=>el.textContent='Cannot verify while the server is unreachable.');
 container.querySelectorAll('[data-helmet-safety]').forEach(el=>{const old=el.dataset.lastKnown; if(old!=='UNKNOWN')el.closest('section').querySelector('[data-safety-note]').textContent='Last displayed safety: '+old+'. Current safety is unknown.';el.innerHTML=badge('UNKNOWN');});
}}refreshWorker().finally(()=>setTimeout(pollWorker,5000));
async function pollWorker(){await refreshWorker();setTimeout(pollWorker,5000)}

function updateCharts(helmets){
 const host=document.getElementById('sensor-charts');
 if(typeof Chart==='undefined'){host.textContent='Sensor charts could not load.';return;}
 const ids=new Set(helmets.map(h=>String(h.helmet_id)));
 for(const [id,entry] of charts){if(!ids.has(id)){entry.charts.forEach(c=>c.destroy());entry.section.remove();charts.delete(id);}}
 for(const h of helmets){
  const id=String(h.helmet_id);let entry=charts.get(id);
  if(!entry){
   const section=document.createElement('section');section.className='card card-body mb-3';
   const heading=document.createElement('h2');heading.className='h5';heading.textContent=h.serial_number+' · Sensor history';section.append(heading);
   const note=document.createElement('p');note.className='text-muted small';note.textContent='Latest 60 readings · UTC · missing values leave gaps · gas is raw ADC, not ppm';section.append(note);
   entry={section,charts:[]};host.append(section);
   for(const [key,label,color] of [['temperature','Temperature (°C)','#e8590c'],['humidity','Humidity (%)','#1971c2'],['gas_level','Gas (raw ADC)','#6741d9']]){
    const wrap=document.createElement('div');wrap.style.height='220px';wrap.className='mb-3';const canvas=document.createElement('canvas');canvas.setAttribute('role','img');canvas.setAttribute('aria-label',label+' history for '+h.serial_number);wrap.append(canvas);section.append(wrap);
    const chart=new Chart(canvas,{type:'line',data:{labels:[],datasets:[{label,data:[],borderColor:color,spanGaps:false,tension:0.15}]},options:{responsive:true,maintainAspectRatio:false,animation:false,scales:{x:{ticks:{maxTicksLimit:6}},y:{title:{display:true,text:label}}}}});chart.metric=key;entry.charts.push(chart);
   }charts.set(id,entry);
  }
  const rows=h.history||[];
  for(const chart of entry.charts){chart.data.labels=rows.map(p=>p.recorded_at+' UTC');chart.data.datasets[0].data=rows.map(p=>p[chart.metric]==null?null:Number(p[chart.metric]));chart.update('none');}
 }
}
