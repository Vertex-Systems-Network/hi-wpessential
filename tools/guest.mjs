import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import assert from 'node:assert/strict';
import {randomBytes} from 'node:crypto';

const site=JSON.parse(fs.readFileSync('review/site.json'));
const browser=await puppeteer.launch({executablePath:'/usr/bin/google-chrome',args:['--no-sandbox']});
const page=await browser.newPage();
page.setDefaultTimeout(45000);
await page.setViewport({width:1280,height:900});
const go=url=>page.goto(url,{waitUntil:'domcontentloaded'});
const click=selector=>Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:85000}),page.click(selector)]);
const has=text=>page.waitForFunction(t=>document.body?.innerText.includes(t),{timeout:25000},text);
const shot=async name=>{
 await page.screenshot({path:'review/'+name+'.png',fullPage:true});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
 assert.doesNotMatch(await page.evaluate(()=>document.body.innerText),/(Fatal error|Warning|Deprecated|Notice):/);
};
const logout=async()=>{
 await go(site.routes.account);
 const link=await page.$('.woocommerce-MyAccount-navigation-link--customer-logout a');
 if(link)await go(await link.evaluate(a=>a.href));
 await go(site.routes.account);
 await page.waitForSelector('form.register',{visible:true});
 assert.equal(await page.$('#wpadminbar'),null);
};
let failed=false;
try {
 await logout();
 await go(site.physical);
 await click('.single_add_to_cart_button');
 await go(site.routes.checkout);
 await page.waitForSelector('#shipping-first_name',{visible:true});
 for(const [selector,value] of Object.entries({'#email':'visitor@example.test','#shipping-first_name':'Test','#shipping-last_name':'Visitor','#shipping-address_1':'1 Test Street','#shipping-city':'San Francisco','#shipping-postcode':'94105'})){
  await page.click(selector,{clickCount:3});
  await page.keyboard.type(value);
 }
 await page.keyboard.press('Tab');
 await has('Test delivery');
 await has('$37.00');
 await has('Direct bank transfer');
 await page.waitForNetworkIdle({idleTime:1100,timeout:12000}).catch(()=>{});
 await shot('physical-checkout');
 await click('.wc-block-components-checkout-place-order-button');
 await has('Order received');
 const order=await page.evaluate(()=>document.body.innerText);
 for(const expected of ['Canvas Bag','$7.00','$37.00','Shipping address','94105'])assert.ok(order.includes(expected),expected);
 assert.equal(await page.$('body.logged-in'),null);
 const data=JSON.parse(fs.readFileSync('review/shipping.json'));
 console.log('Saved shipping',data);
 assert.deepEqual(data,{guest:true,delivery:'Test delivery',cost:7,total:37,postcode:'94105'});
 await shot('physical-confirmation');
 console.log('PASS guest order: physical product $30, delivery $7, total $37, shipping address verified');
} catch(e){console.error('Shipping',e.message,await page.evaluate(()=>document.body.innerText.slice(-1100)));await page.screenshot({path:'review/shipping-failure.png',fullPage:true});failed=true;}
try {
 await page.setViewport({width:390,height:844});
 await logout();
 await shot('guest-registration');
 const email='signup@example.test';
 const password=randomBytes(20).toString('hex')+'aZ!9';
 await page.type('#reg_email',email);
 await page.type('#reg_password',password);
 await page.waitForFunction(()=>!document.querySelector('button[name=register]')?.disabled);
 await click('button[name=register]');
 await has('Dashboard');
 assert.equal(await page.$('#wpadminbar'),null);
 await shot('customer-dashboard');
 await logout();
 await page.type('#username',email);
 await page.type('#password',password);
 await click('button[name=login]');
 await has('Dashboard');
 await page.waitForSelector('.woocommerce-MyAccount-navigation-link--orders');
 await go(new URL('edit-account/',site.routes.account).href);
 assert.equal(await page.$eval('#account_email',el=>el.value),email);
 console.log('PASS guest registration, logout and customer login');
} catch(e){console.error('Registration',e.message,await page.evaluate(()=>document.body.innerText.slice(0,620)));failed=true;}
await browser.close();
if(failed)process.exitCode=1;
