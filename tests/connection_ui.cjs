// Run against the isolated SupervisorRevision fixture, never production.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try {
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(process.env.TEST_URL+'/supervisor/supervisor_login.php');
  await page.locator('[name=email]').fill('one@example.invalid');await page.locator('[name=password]').fill('Revision-test-password');
  await page.locator('form button').click();await page.waitForURL('**/supervisor_dashboard.php');
  const response=await page.request.get(process.env.TEST_URL+'/api/get_worker_data.php?worker_id=1');const payload=await response.json();
  let fail=false;
  await page.route('**/api/get_worker_data.php?worker_id=1',route=>fail?route.abort():route.fulfill({json:payload}));
  await page.goto(process.env.TEST_URL+'/supervisor/worker_details.php?worker_id=1');
  await page.waitForFunction(()=>document.querySelector('[data-connection]')?.textContent==='ONLINE');
  const timestamp=payload.worker.helmets[0].reading.recorded_at;
  assert((await page.locator('[data-sensor-update]').textContent()).includes(timestamp));
  assert((await page.locator('#sync-status').textContent()).includes('Dashboard refreshed:'));
  const h=payload.worker.helmets[0];h.is_stale=true;h.safety_status='OFFLINE';h.last_known_status='DANGER';payload.worker.safety_status='OFFLINE';
  await page.evaluate(()=>refreshWorker());assert.equal(await page.locator('[data-connection]').textContent(),'OFFLINE');
  assert((await page.locator('#helmet-readings').textContent()).includes('Last known safety: DANGER'));
  fail=true;await page.evaluate(()=>refreshWorker());
  assert.equal(await page.locator('[data-connection]').textContent(),'UNKNOWN');assert((await page.locator('#sync-status').textContent()).includes('Server unreachable'));
  assert((await page.locator('[data-safety-note]').textContent()).includes('DANGER'));
  assert((await page.locator('[data-sensor-update]').textContent()).includes(timestamp));
  fail=false;h.reading=null;h.safety_status='UNKNOWN';payload.worker.safety_status='UNKNOWN';await page.evaluate(()=>refreshWorker());
  assert.equal(await page.locator('[data-connection]').textContent(),'UNKNOWN');assert.equal(await page.locator('[data-sensor-update]').textContent(),'No reading received');
  h.reading={recorded_at:timestamp};h.is_stale=false;await page.evaluate(()=>refreshWorker());
  assert.equal(await page.locator('[data-connection]').textContent(),'ONLINE');assert((await page.locator('#worker-state').textContent()).includes('UNKNOWN'));
  assert.deepEqual(errors,[]);console.log('Connection UI passed: fresh, stale danger, server failure, never-seen, incomplete and recovery.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
