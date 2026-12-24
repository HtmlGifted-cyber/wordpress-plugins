'use strict';
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const path=require('node:path');
const code=fs.readFileSync(path.join(__dirname,'..','book-editor.js'),'utf8');
let count=0;
function check(test,label){ test();count++;console.log('PASS: '+label); }
function fixture(selection,hasMedia=true) {
  const elements={};
  for(const id of ['hg-bcm-cover-select','hg-bcm-cover-remove','hg-bcm-cover-id','hg-bcm-cover-preview','hg-bcm-cover-message']) {
    elements[id]={listeners:{},children:[],value:'0',textContent:'',style:{},
      addEventListener(name,fn){this.listeners[name]=fn},
      replaceChildren(){this.children=[]},
      appendChild(child){this.children.push(child)}};
  }
  const frame={events:{},on(name,fn){this.events[name]=fn},state(){return {get:()=>({first:()=>selection?{toJSON:()=>selection}:null})}},open(){this.events.select()}};
  let params=null;
  const window={location:{href:'https://books.example.invalid/wp-admin/post.php'},wp:hasMedia?{media(p){params=p;return frame}}:undefined};
  const document={getElementById:id=>elements[id]||null,createElement:()=>({style:{}})};
  vm.runInNewContext(code,{window,document,URL,Number,String});
  const click=id=>elements[id].listeners.click?.();
  return {elements,click,getParams:()=>params};
}
let f=fixture({id:17,type:'image',url:'https://books.example.invalid/cover.jpg'});
f.click('hg-bcm-cover-select');
check(()=>assert.equal(f.getParams().library.type,'image'),'WP media chooser restricts to images');
check(()=>assert.equal(f.elements['hg-bcm-cover-id'].value,'17'),'selected attachment ID saved to hidden field');
check(()=>assert.equal(f.elements['hg-bcm-cover-preview'].children[0].src,'https://books.example.invalid/cover.jpg'),'preview uses selected image URL');
f.click('hg-bcm-cover-remove');
check(()=>{assert.equal(f.elements['hg-bcm-cover-id'].value,'0');assert.equal(f.elements['hg-bcm-cover-preview'].children.length,0)},'remove clears selection without deleting media');
f=fixture({id:99,type:'video',url:'https://books.example.invalid/clip'});
f.click('hg-bcm-cover-select');
check(()=>assert.equal(f.elements['hg-bcm-cover-id'].value,'0'),'non-image selection ignored');
f=fixture({id:17,type:'image',url:'javascript:alert(1)'});
f.click('hg-bcm-cover-select');
check(()=>assert.equal(f.elements['hg-bcm-cover-preview'].children.length,0),'unsafe preview URL not rendered');
f=fixture(null,false);
f.click('hg-bcm-cover-remove');
check(()=>assert.equal(f.elements['hg-bcm-cover-id'].value,'0'),'remove works when media API unavailable');
console.log('PASS: '+count+' media editor fixture checks');
