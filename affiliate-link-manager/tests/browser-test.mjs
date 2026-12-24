import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const source=readFileSync(new URL('../affiliate-clicks.js',import.meta.url),'utf8');
function fixture({dnt=false,gpc=false,other=false}={}) {
  const calls=[];let click;
  const checkbox={checked:true}, consent={hidden:true,dataset:{hgAlmEndpoint:other?'https://other.com/click':'/wp-json/hg-alm/v1/click'},querySelector:()=>checkbox};
  const link={addEventListener:(name,handler)=>{assert.equal(name,'click');click=handler;}};
  const parent={dataset:{hgAlmId:'aabbccdd-0011-4222-8333-123456789abc'},querySelector:s=>s==='a'?link:consent};
  const navigator={doNotTrack:dnt?'1':'0',globalPrivacyControl:gpc};
  vm.runInNewContext(source,{navigator,window:{},document:{querySelectorAll:()=>[parent]},location:{href:'https://example.com/',origin:'https://example.com'},URL,fetch:(url,options)=>{calls.push({url,options});return Promise.resolve();}});
  return {checkbox,consent,click,calls,navigator};
}
const f=fixture();
assert.equal(f.consent.hidden,false);
assert.equal(f.checkbox.checked,false);
f.click({isTrusted:true}); assert.equal(f.calls.length,0);
f.checkbox.checked=true;
f.click({isTrusted:false});assert.equal(f.calls.length,0);
f.click({isTrusted:true});assert.equal(f.calls.length,1);
const {url,options}=f.calls[0];
assert.equal(url,'https://example.com/wp-json/hg-alm/v1/click');
assert.equal(options.credentials,'omit');assert.equal(options.referrerPolicy,'no-referrer');assert.equal(options.redirect,'error');
assert.deepEqual(JSON.parse(options.body),{id:'aabbccdd-0011-4222-8333-123456789abc',consent:true});
f.navigator.globalPrivacyControl=true;f.click({isTrusted:true});assert.equal(f.calls.length,1);
for(const config of [{dnt:true},{gpc:true},{other:true}]){const x=fixture(config);assert.equal(x.consent.hidden,true);assert.equal(x.click,undefined);assert.equal(x.calls.length,0);}
console.log('PASS: browser script requires trusted click, explicit unchecked-by-default consent, honors DNT/GPC, same-origin, minimal POST, no credentials/referrer, no hidden redirects.');
