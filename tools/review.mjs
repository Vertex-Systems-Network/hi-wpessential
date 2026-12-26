import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
const site=JSON.parse(fs.readFileSync('review/site.json'));
console.log(site);
const browser=await puppeteer.launch({executablePath:'/usr/bin/google-chrome',args:['--no-sandbox']});
let failed=false;
try {
const page=await browser.newPage();
page.setDefaultTimeout(45000);
page.on('pageerror',err=>console.log('JS',err.stack?.slice(0,310)));
for(const width of [1440,390]){
 await page.setViewport({width,height:900});
 for(const [name,path] of Object.entries(site.routes)){
  try {
   const response=await page.goto(new URL(path,'http://127.0.0.1:9400').href,{waitUntil:'domcontentloaded'});
   await page.waitForNetworkIdle({idleTime:600,timeout:12000}).catch(()=>{});
   const expected={shop:'Studio Notebook',product:'Studio Notebook',cart:'Studio Notebook',checkout:'Direct bank transfer',account:'Dashboard',elementor:'Studio portfolio',home:'Latest posts'};
   const ready=await page.waitForFunction(t=>document.body.innerText.includes(t),{timeout:20000},expected[name]).then(()=>true,()=>false);
   await page.evaluate(()=>document.fonts.ready);
   const info=await page.evaluate(()=>{
    const text=document.body.innerText;
    const nav=document.querySelector('.woocommerce-MyAccount-navigation')?.getBoundingClientRect();
    const content=document.querySelector('.woocommerce-MyAccount-content')?.getBoundingClientRect();
    const aligned=!nav||!content||(innerWidth>1024?Math.abs(nav.top-content.top)<5:nav.bottom<=content.top);
    return {aligned,overflow:document.documentElement.scrollWidth-innerWidth,main:!!document.querySelector('main'),errors:text.match(/(?:Fatal error|Warning|Deprecated|Notice):.{0,180}/g)?.slice(0,3),text:document.querySelector('main')?.innerText.slice(0,240),widget:!!document.querySelector('.elementor-widget-heading'),broken:[...document.images].filter(i=>i.complete&&!i.naturalWidth).length};
   });
   console.log(width,name,ready,response.status(),JSON.stringify(info));
   await page.screenshot({path:'review/'+width+'-'+name+'.png',fullPage:true});
   if(!ready||!info.aligned||response.status()!==200||info.overflow>1||!info.main||info.errors||info.broken||name==='elementor'&&!info.widget)failed=true;
   if(name==='product'&&width===1440){
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.click('.single_add_to_cart_button')]);
   }
  } catch(e){console.error(name,e.message);failed=true;}
 }
}
await page.setViewport({width:1440,height:950});
try {
 await page.goto(site.routes.checkout,{waitUntil:'domcontentloaded'});
 await page.waitForFunction(()=>document.body.innerText.includes('Direct bank transfer'));
 await page.waitForNetworkIdle({idleTime:800,timeout:10000}).catch(()=>{});
 await Promise.all([
  page.waitForNavigation({waitUntil:'domcontentloaded',timeout:75000}),
  page.click('.wc-block-components-checkout-place-order-button')
 ]);
 await page.waitForFunction(()=>document.body?.innerText.includes('Order received')&&document.body?.innerText.includes('Studio Notebook'),{timeout:30000});
 console.log('Offline order confirmed',await page.evaluate(()=>document.querySelector('main')?.innerText.slice(0,150)));
 if(await page.evaluate(()=>document.body.innerText.includes('[wpessential_order_received]')))failed=true;
} catch(e){
 console.log('Checkout failure',e.message,await page.evaluate(()=>[...document.querySelectorAll('[role=alert],.wc-block-components-validation-error')].map(n=>n.innerText).slice(0,6)));
 failed=true;
}
await page.screenshot({path:'review/order.png',fullPage:true});
try {
 const editorURL='http://127.0.0.1:9400/wp-admin/post.php?post='+site.editor+'&action=elementor';
 await page.goto(editorURL,{waitUntil:'domcontentloaded'});
 if(!page.url().includes('action=elementor')){
  console.log('First activation redirect',new URL(page.url()).pathname);
  await page.goto(editorURL,{waitUntil:'domcontentloaded'});
 }
 await page.waitForFunction(()=>document.querySelector('#elementor-preview-iframe')?.contentDocument?.body?.innerText.includes('Studio portfolio'),{timeout:60000});
 await page.waitForFunction(()=>{
  const preview=document.querySelector('#elementor-preview-iframe');
  const box=preview?.getBoundingClientRect();
  return box && box.width>200 && document.elementFromPoint(box.x+box.width/2,box.y+box.height/2)===preview;
 },{timeout:90000});
 const frame=await (await page.$('#elementor-preview-iframe')).contentFrame();
 await frame.click('.elementor-widget-heading .elementor-heading-title');
 await page.waitForNetworkIdle({idleTime:1200,timeout:12000}).catch(()=>{});
 console.log('Elementor editor heading clicked',await page.evaluate(()=>document.body.innerText.slice(0,220)));
} catch(e){console.log('Editor failure',e.message,await page.evaluate(()=>document.body.innerText.slice(0,250)));failed=true;}
await page.screenshot({path:'review/editor.png'});
}finally{await browser.close();}
if(failed)process.exitCode=1;
