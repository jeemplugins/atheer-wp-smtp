const {chromium}=require('playwright');const fs=require('fs');
(async()=>{const b=await chromium.launch();const [,,dir,...jobs]=process.argv;
for(const j of jobs){const [src,png,w,h]=j.split(':');const p=await b.newPage({viewport:{width:+w,height:+h}});
fs.writeFileSync(`${dir}/_r.html`,`<html><body style="margin:0;background:transparent"><img src="${src}" style="width:${w}px;height:${h}px;display:block"></body></html>`);
await p.goto(`file://${dir}/_r.html`);await p.waitForTimeout(150);await p.screenshot({path:`${dir}/${png}`,omitBackground:true,clip:{x:0,y:0,width:+w,height:+h}});await p.close();}
fs.unlinkSync(`${dir}/_r.html`);await b.close();})();
