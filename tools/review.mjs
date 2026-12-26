import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
const site=JSON.parse(fs.readFileSync('review/site.json'));
console.log(site);
const browser=await puppeteer.launch({executablePath:'/usr/bin/google-chrome',args:['--no-sandbox']});
let failed=false;
try {
const page=await browser.newPage();
page.setDefaultTimeout(45000);
page.on('pageerror',err=>console.log('JS',err.message.slice(0,160)));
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
}finally{await browser.close();}
if(failed)process.exitCode=1;
