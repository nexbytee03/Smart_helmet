const host=document.getElementById('emergency-assistance');
if(host){
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const phoneLink=phone=>'<a href="tel:'+esc(String(phone).replace(/[^+0-9]/g,''))+'">'+esc(phone)+'</a>';
 const sourceLink=url=>url?'<a class="small" href="'+esc(url)+'" target="_blank" rel="noopener">Source</a>':'';
 const facilityDetails=x=>{
  const official=(x.official_contacts||[]).filter(c=>c.phone);
  const phones=official.map(c=>'<div class="small">'+phoneLink(c.phone)+(c.source_url&&c.source_url!==x.source_url?' · '+sourceLink(c.source_url):'')+'</div>');
  if(x.phone&&!official.some(c=>c.phone===x.phone))phones.unshift('<div class="small">'+phoneLink(x.phone)+'</div>');
  const address=x.address?'<div class="small text-muted">'+esc(x.address)+'</div>':'';
  const directions='<a class="small" href="'+esc(x.map_url)+'" target="_blank" rel="noopener">Open map directions</a>';
  return address+(phones.join('')||'<div class="small text-muted">Phone number not listed.</div>')
   +'<div>'+directions+(x.source_url?' · '+sourceLink(x.source_url):'')+'</div>';
 };
 const list=(title,items)=>'<section class="mt-3"><h3 class="h6">'+title+'</h3>'+(items.length?'<ol class="ps-4 mb-0">'+items.map(x=>'<li class="mb-3"><div class="d-flex justify-content-between gap-3"><strong>'+esc(x.name)+'</strong><span class="text-nowrap">'+esc(x.distance_km)+' km</span></div>'+facilityDetails(x)+'</li>').join('')+'</ol>':('<p class="small text-muted">'+'No nearby listings in the current directory.'+'</p>'))+'</section>';
 const categories={hospitals:'Hospitals',ambulances:'Ambulances',fire_stations:'Fire stations',burn_units:'Burn units'};
 const serviceSections=(data,recommendations=[])=>data.service_order.map(category=>{
  const available=data[category];
  const byId=new Map(available.map(facility=>[facility.retrieval_id,facility]));
  const selected=recommendations.filter(item=>item.category===category)
   .map(item=>byId.get(item.retrieval_id)).filter(Boolean);
  return list(categories[category],(selected.length?selected:available).slice(0,3))+
(category==='fire_stations'?'<div class="mt-2 mb-3"><a href="https://objectstorage.ap-dcc-gazipur-1.oraclecloud15.com/n/axvjbnqprylg/b/V2Ministry/o/office-bcct/2024/12/ae54b502096c49ea8c9a79d1b955a454.pdf#page=1" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">View Dhaka Fire Station Contact Directory (PDF)</a></div>':'');
 }).join('');
 const hazardLabel=h=>{
  const badge=h.status==='active'?['danger','DANGER']:h.status==='no_active_flags'?['success','SAFE']:['secondary','UNKNOWN'];
  const detail=h.status==='active'?h.active_flags.join(', '):h.status==='no_active_flags'?'No active flags reported':'Current helmet hazard status unknown';
  return '<span class="badge text-bg-'+badge[0]+'">'+badge[1]+'</span> <span>'+esc(detail)+'</span>';
 };
 const contacts=items=>'<section class="mt-4"><h3 class="h6">Emergency contact numbers</h3>'+(items.length?'<ul class="list-group list-group-flush">'+items.map(x=>'<li class="list-group-item px-0"><strong>'+esc(x.name)+'</strong><div>'+esc(x.label)+': '+phoneLink(x.phone)+(x.source_url?' · '+sourceLink(x.source_url):'')+'</div></li>').join('')+'</ul>':'<p class="small text-muted">No verified emergency numbers are available.</p>')+'</section>';
 const out=host.querySelector('[data-emergency-results]');
 const button=host.querySelector('button');
 let activeFlags='';
 let request=null;
 async function search(){if(!activeFlags)return;request?.abort();const current=new AbortController();request=current;button.disabled=true;out.innerHTML='<p class="text-muted mb-0" role="status">Searching around the registered worksite…</p>';try{const url='/api/emergency_recommendations.php?worker_id='+encodeURIComponent(host.dataset.workerId);const r=await fetch(url,{cache:'no-store',signal:current.signal});const d=await r.json();if(current.signal.aborted)return;if(!r.ok)throw Error(d.error||'Emergency search failed.');const aiStatus=!d.gemini_enabled?'Gemini RAG is off. Add your key to config/local.php.':!d.vector_index_ready?'Gemini key is set; build the emergency vector index to enable RAG.':'Retrieving emergency records for Gemini RAG…';out.innerHTML='<div class="mb-2">'+esc(d.summary)+'</div><p data-ai-status class="small text-muted mb-0">'+aiStatus+'</p>'+'<p class="small mt-2 mb-0">'+hazardLabel(d.hazard)+(d.hazard.recorded_at?' · Latest reading: '+esc(d.hazard.recorded_at)+' UTC':'')+'</p>'+'<div data-emergency-services>'+serviceSections(d)+'</div>'+contacts(d.emergency_contacts)+'<p class="small text-muted mt-3 mb-0">'+esc(d.notice)+' <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors (ODbL)</a></p>';
 // The directory remains available immediately; RAG adds its recommendation afterward.
 const statusNode=out.querySelector('[data-ai-status]');
 fetch(url+'&summary=1',{cache:'no-store',signal:current.signal}).then(async ai=>{if(!ai.ok)throw Error('Summary unavailable');const result=await ai.json();if(!out.contains(statusNode))return;if(JSON.stringify([result.hazard.status,result.hazard.active_flags])!==JSON.stringify([d.hazard.status,d.hazard.active_flags])){statusNode.textContent='Helmet flags changed. Search again for an updated summary.';return;}const section=out.querySelector('[data-emergency-services]');const status=statusNode;if(result.ai_generated){section.innerHTML=serviceSections(result,result.summary_items||[]);status.textContent=result.rag_used?'Gemini RAG · '+result.ai_model+' · '+(result.retrieved_sources||[]).length+' records retrieved':'Gemini generated summary';}else if(status){status.textContent=!result.gemini_enabled?'Gemini RAG is off. Add a key to config/local.php.':!result.vector_index_ready?'Vector index missing. Set your Gemini key, then run ai_service/build_vector_index.py.':'Gemini did not return a RAG recommendation; directory results remain available.';}}).catch(()=>{if(out.contains(statusNode))statusNode.textContent='Gemini summary unavailable. Directory results remain available.';});
 }catch(e){if(!current.signal.aborted)out.innerHTML='<p class="text-danger mb-0" role="alert">'+esc(e.message)+'</p>';}finally{if(request===current)button.disabled=false;}}
 button.addEventListener('click',search);
 document.addEventListener('helmet-hazards',event=>{
  const next=event.detail.join(',');
  if(next===activeFlags)return;
  activeFlags=next;
  host.classList.toggle('d-none',!activeFlags);
  if(activeFlags)search();
  else{
   request?.abort();
   out.replaceChildren();
  }
 });
}
