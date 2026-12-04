const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..');
const template=fs.readFileSync(path.join(root,'resources/views/partials/admin-settings.blade.php'),'utf8');
class Element {
 constructor(){this.value='';this.checked=false;this.disabled=false;this.hidden=false;this.textContent='';this.events={};this.classList={toggle(){}};}
 addEventListener(name,handler){this.events[name]=handler;}
 replaceChildren(...children){this.children=children;}
 append(...children){this.children=[...(this.children||[]),...children];}
 cloneNode(){return Object.assign(new Element(),this);}
 setAttribute(name,value){this[name]=value;}
 reportValidity(){return true;}
 fire(name){return this.events[name]?.({preventDefault(){},target:this});}
}
const elements=Object.fromEntries([...template.matchAll(/id="([^"]+)"/g)].map(match=>[match[1],new Element()]));
elements.avatar=new Element();elements['sign-out']=new Element();
elements['threshold-medium-min'].value='5';elements['threshold-high-min'].value='10';
const formFields=['settings-name','settings-email','settings-email-password','settings-default-area','settings-date-range','settings-compact','settings-grid','settings-motion'].map(id=>elements[id]);
const document={getElementById:id=>{assert.ok(elements[id],id);return elements[id];},body:{classList:{toggle(){}},dataset:{login:'/signin'}},querySelectorAll:()=>formFields,createElement:()=>new Element()};
const sandbox={document,window:{},Option:class extends Element {constructor(text,value){super();this.textContent=text;this.value=value;}},sessionStorage:{getItem(){},removeItem(){}},localStorage:{getItem(){},removeItem(){}},console};
vm.runInNewContext(fs.readFileSync(path.join(root,'public/js/settings.js'),'utf8'),sandbox);
function deferred(){let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});return {promise,resolve,reject};}
const person={name:'Campus Admin',email:'admin@example.test'},preferences={default_area_id:null,date_range:'all',compact_rows:false,show_grid:true,reduced_motion:false};
const thresholds={medium_min:5,high_min:10,inherited:false};
let scopeRequests={},thresholdRequest,pageRequest,calls=[];
async function api(url,options={}){
 calls.push({url,method:options.method,body:options.body?JSON.parse(options.body):undefined});
 if(url==='/admin/settings'&&!options.method)return {user:person,preferences,thresholds,system:{version:'1.0'},has_photo:false};
 if(url.startsWith('/admin/settings?'))return scopeRequests[url].promise;
 if(url==='/admin/settings'&&options.method==='PATCH')return pageRequest.promise;
 if(url==='/admin/settings/thresholds')return thresholdRequest.promise;
 throw new Error('Unexpected request '+url);
}
(async()=>{
 assert.equal(elements['settings-threshold-save'].disabled,true);
 await sandbox.window.AerisSettings.init(api,person,[{id:4,name:'East gate'},{id:5,name:'West gate'}],()=>{},()=>{},()=>{});
 assert.equal(elements['settings-save'].disabled,false);
 assert.equal(elements['settings-threshold-save'].disabled,false);
 elements['settings-name'].value='Updated Admin';elements['settings-grid'].checked=false;
 pageRequest=deferred();const save=elements['settings-save'].fire('click');
 assert.equal(elements['settings-save'].disabled,true);assert.ok(formFields.every(field=>field.disabled));
 await elements['settings-save'].fire('click');
 const pageCalls=calls.filter(call=>call.method==='PATCH');assert.equal(pageCalls.length,1);
 assert.equal(pageCalls[0].body.name,'Updated Admin');assert.equal(pageCalls[0].body.preferences.show_grid,false);
 pageRequest.resolve({user:{...person,name:'Updated Admin'},preferences:{...preferences,show_grid:false},message:'Profile and preferences saved.'});await save;
 assert.equal(elements['settings-save'].disabled,false);assert.ok(formFields.every(field=>!field.disabled));
 pageRequest=deferred();const failedSave=elements['settings-save'].fire('click');pageRequest.reject(new Error('Email already registered'));await failedSave;
 assert.equal(elements['settings-save-message'].textContent,'Email already registered');assert.equal(elements['settings-name'].value,'Updated Admin');
 scopeRequests['/admin/settings?area_id=4']=deferred();elements['settings-threshold-area'].value='4';const first=elements['settings-threshold-area'].fire('change');
 assert.equal(elements['threshold-medium-min'].disabled,true);assert.equal(elements['settings-threshold-reset'].disabled,true);
 elements['threshold-medium-min'].fire('input');assert.equal(elements['settings-threshold-save'].disabled,true);
 await elements['settings-threshold-form'].fire('submit');assert.equal(calls.filter(call=>call.method==='PUT').length,0);
 scopeRequests['/admin/settings?area_id=5']=deferred();elements['settings-threshold-area'].value='5';const second=elements['settings-threshold-area'].fire('change');
 scopeRequests['/admin/settings?area_id=5'].resolve({thresholds:{...thresholds,medium_min:7,high_min:12}});await second;
 scopeRequests['/admin/settings?area_id=4'].resolve({thresholds:{...thresholds,medium_min:1,high_min:2}});await first;
 assert.equal(elements['threshold-medium-min'].value,7);assert.equal(elements['settings-threshold-area'].value,'5');
 scopeRequests['/admin/settings?area_id=4']=deferred();elements['settings-threshold-area'].value='4';const failure=elements['settings-threshold-area'].fire('change');
 scopeRequests['/admin/settings?area_id=4'].reject(new Error('Could not load area'));await failure;
 assert.equal(elements['settings-threshold-area'].value,'5');assert.equal(elements['threshold-medium-min'].value,7);assert.equal(elements['settings-threshold-save'].disabled,false);
 thresholdRequest=deferred();const update=elements['settings-threshold-form'].fire('submit');
 assert.equal(elements['settings-threshold-area'].disabled,true);assert.equal(elements['threshold-high-min'].disabled,true);
 elements['threshold-high-min'].fire('input');assert.equal(elements['settings-threshold-save'].disabled,true);
 await elements['settings-threshold-form'].fire('submit');assert.equal(calls.filter(call=>call.method==='PUT').length,1);
 assert.equal(calls.find(call=>call.method==='PUT').body.area_id,5);
 thresholdRequest.resolve({thresholds:{...thresholds,medium_min:7,high_min:12},message:'Updated'});await update;
 assert.equal(elements['settings-threshold-area'].disabled,false);assert.equal(elements['settings-threshold-save'].disabled,false);
 elements['threshold-high-min'].value='7';elements['threshold-high-min'].fire('input');assert.equal(elements['settings-threshold-save'].disabled,true);
 console.log('Admin Settings checks passed: combined save, retry, loading guards, stale responses, failed scope restoration, duplicate submission and invalid ranges.');
})().catch(error=>{console.error(error);process.exitCode=1;});
