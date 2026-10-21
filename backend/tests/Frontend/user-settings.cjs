const assert=require('node:assert/strict'),path=require('node:path');
const {chromium}=require(process.argv[2]||'playwright-core');
(async()=>{
 const browser=await chromium.launch({headless:true}),context=await browser.newContext({viewport:{width:1440,height:1400}}),page=await context.newPage(),errors=[],requests=[];
 page.on('pageerror',error=>errors.push(error.message));await context.addInitScript(()=>sessionStorage.setItem('traffic_api_token','settings-browser-test'));
 let user={id:9,name:'Jamie Rivera',username:'jamie',email:'jamie@example.test',role:'user'},prefs={default_area_id:4,date_range:'7',compact_rows:true,show_grid:true,reduced_motion:false},failSave=false,hasPhoto=false;
 const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64');
 await page.route('**/api/**',async route=>{
  const req=route.request(),url=new URL(req.url()),p=url.pathname;requests.push({path:p,method:req.method(),query:url.search});assert.equal(req.headers().authorization,'Bearer settings-browser-test');let data;
  if(p==='/api/me')data={user};
  else if(p==='/api/user-dashboard/settings'&&req.method()==='GET')data={user,preferences:prefs,system:{version:'1.0',model:'yolov8n.pt',processing:'Python / OpenCV',database:'SQLite'},has_photo:hasPhoto};
  else if(p==='/api/user-dashboard/settings'&&req.method()==='PATCH'){
   if(failSave)return route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{email:['This email is already registered.']}})});
   const body=req.postDataJSON();user={...user,name:body.name,email:body.email};prefs=body.preferences;data={user,preferences:prefs,message:'Profile and preferences saved. Dashboard defaults apply next time you open it.'};
  }else if(p.endsWith('/monitoring-areas'))data=[{id:4,name:'East gate',is_active:true},{id:5,name:'Closed gate',is_active:false}];
  else if(p.endsWith('/summary'))data={total_uploads:0,completed_analyses:0,processing_analyses:0,filtered_uploads:0,recent_analyses:[],latest_completed_id:null};
  else if(p.endsWith('/settings/password'))data={message:'Password changed. Other sessions have been signed out.'};
  else if(p.endsWith('/settings/photo')&&req.method()==='POST'){hasPhoto=true;data={message:'Photo saved.'};}
  else if(p.endsWith('/settings/photo'))return route.fulfill({status:200,contentType:'image/png',body:png});
  else throw new Error('Unexpected request '+p);
  return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(data)});
 });
 await page.goto((process.env.AERIS_TEST_URL||'http://127.0.0.1:8000')+'/user-dashboard');await page.locator('#dashboard-content').waitFor({state:'visible'});
 assert.equal(await page.locator('#area-filter').inputValue(),'4');assert.ok(requests.some(r=>r.path.endsWith('/summary')&&r.query.includes('date_from=')));assert.equal(await page.locator('#history-range').inputValue(),'last7');
 await page.locator('#sidebar [data-section=settings]').click();await page.evaluate(()=>document.fonts.ready);
 assert.equal(await page.locator('#settings-name').inputValue(),'Jamie Rivera');assert.equal(await page.locator('#settings-role').inputValue(),'User');assert.equal(await page.locator('#settings-default-area option').count(),2);
 const fonts=await page.evaluate(()=>['.settings-overview h2','.settings-heading h2','#settings-name'].map(selector=>{const s=getComputedStyle(document.querySelector(selector));return {family:s.fontFamily,size:s.fontSize,weight:s.fontWeight,loaded:document.fonts.check(s.fontWeight+' '+s.fontSize+' '+s.fontFamily)};}));assert.ok(fonts[0].family.includes('Orbitron'));assert.equal(fonts[0].weight,'500');assert.equal(fonts[0].size,'20px');assert.ok(fonts[1].family.includes('Poppins'));assert.equal(fonts[1].weight,'700');assert.equal(fonts[2].size,'12px');assert.ok(fonts.every(f=>f.loaded));
 assert.equal(await page.locator('#settings-email-password-label').isVisible(),false);
 await page.screenshot({path:path.resolve(__dirname,'../../../docs/user-settings.png'),fullPage:true});
 for(const width of [1024,375]){await page.setViewportSize({width,height:900});await page.waitForTimeout(150);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);}
 await page.screenshot({path:path.resolve(__dirname,'../../../docs/user-settings-mobile.png'),fullPage:true});await page.setViewportSize({width:1440,height:1400});
 await page.locator('#settings-name').fill('Jamie Updated');await page.locator('#settings-grid').uncheck();await page.locator('#settings-motion').check();await page.locator('#settings-save').click();await page.waitForFunction(()=>document.getElementById('profile-name').textContent==='Jamie Updated');assert.ok(await page.locator('body').evaluate(e=>e.classList.contains('hide-spatial-grid')&&e.classList.contains('reduced-motion')));
 await page.locator('#settings-email').fill('new@example.test');assert.equal(await page.locator('#settings-email-password-label').isVisible(),true);await page.locator('#settings-email-password').fill('test-password');failSave=true;await page.locator('#settings-save').click();await page.waitForFunction(()=>document.getElementById('settings-message').textContent.includes('already registered'));assert.equal(await page.locator('#settings-save').isDisabled(),false);failSave=false;await page.locator('#settings-save').click();await page.waitForFunction(()=>document.getElementById('settings-email-password-label').hidden);assert.equal(user.email,'new@example.test');
 await page.locator('#settings-password-button').click();await page.locator('#settings-current-password').fill('test-password');await page.locator('#settings-new-password').fill('new-password');await page.locator('#settings-confirm-password').fill('new-password');await page.locator('#settings-security-save').click();await page.waitForFunction(()=>!document.getElementById('settings-security-dialog').open);assert.match(await page.locator('#settings-message').textContent(),/Password changed/);
 await page.locator('#settings-photo-file').setInputFiles({name:'photo.png',mimeType:'image/png',buffer:png});await page.locator('#settings-avatar img').waitFor({state:'visible'});assert.equal(await page.locator('#avatar img').count(),1);
 await page.reload();await page.locator('#dashboard-content').waitFor({state:'visible'});await page.locator('#sidebar [data-section=settings]').click();assert.equal(await page.locator('#settings-name').inputValue(),'Jamie Updated');assert.equal(await page.locator('#settings-grid').isChecked(),false);
 await page.locator('#settings-deactivate-button').click();assert.equal(await page.locator('#settings-security-dialog').isVisible(),true);assert.equal(await page.locator('#settings-new-password-fields').isVisible(),false);await page.locator('#settings-security-cancel').click();assert.ok(!requests.some(r=>r.path.endsWith('/deactivate')));
 assert.deepEqual(errors,[]);console.log('Settings browser checks passed: loaded fonts, responsive layout, saved defaults, profile/preferences save, validation failure, password change, private photo, reload persistence, and deactivation confirmation/cancel.');console.log(JSON.stringify(fonts));await browser.close();
})().catch(error=>{console.error(error);process.exitCode=1;});
