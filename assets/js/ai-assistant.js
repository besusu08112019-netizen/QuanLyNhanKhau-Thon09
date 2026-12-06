(() => {
'use strict';
const el=(tag,text)=>{const n=document.createElement(tag);if(text)n.textContent=text;return n;};
const launch=el('button','Trợ lý AI'); launch.type='button'; launch.className='btn btn-success'; launch.style.cssText='position:fixed;bottom:80px;right:16px;z-index:1040;display:none';
const dialog=el('dialog'); dialog.style.cssText='width:min(560px,94vw);max-height:85dvh;border:1px solid #ccc;border-radius:12px;padding:20px;overflow:auto';
const title=el('h3','Trợ lý AI – Soạn thảo hành chính');
const note=el('p','Chỉ nhập nội dung hành chính không chứa dữ liệu cá nhân, hồ sơ dân cư hoặc thông tin mật. Kết quả là bản dự thảo cần kiểm tra.');
const prompt=el('textarea');prompt.className='form-control';prompt.rows=5;prompt.maxLength=4000;prompt.setAttribute('aria-label','Yêu cầu soạn thảo');
const quick=el('select');quick.className='form-select my-2';for(const s of ['Chọn mẫu yêu cầu','Soạn thông báo tới nhân dân','Soạn giấy mời họp','Soạn báo cáo công tác','Soạn kế hoạch triển khai']){quick.append(new Option(s,s));}quick.onchange=()=>{if(quick.selectedIndex)prompt.value=quick.value;};
const send=el('button','Gửi yêu cầu');send.className='btn btn-success me-2';
const close=el('button','Đóng');close.className='btn btn-secondary';
const output=el('pre');output.style.cssText='white-space:pre-wrap;overflow-wrap:anywhere;margin-top:16px';output.setAttribute('aria-live','polite');
const copy=el('button','Sao chép dự thảo');copy.className='btn btn-outline-secondary';copy.disabled=true;
let generation=0;
function clear(){generation++;prompt.value='';output.textContent='';copy.disabled=true;send.disabled=false;}
close.onclick=()=>dialog.close();dialog.addEventListener('close',clear);
launch.onclick=()=>dialog.showModal();
copy.onclick=async()=>{try{await navigator.clipboard.writeText(output.textContent);}catch{alert('Không thể sao chép tự động.');}};
send.onclick=async()=>{if(!prompt.value.trim())return;const g=++generation;send.disabled=true;copy.disabled=true;output.textContent='Đang xử lý...';try{
const app=typeof App!=='undefined'?App:null;
if(!app?.token||!app?.csrfToken||app?.user?.role!=='SUPER_ADMIN')throw Error('Phiên đăng nhập không hợp lệ.');
const response=await fetch('/api/ai-assistant/draft',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','Authorization':'Bearer '+app.token,'X-CSRF-Token':app.csrfToken},body:JSON.stringify({prompt:prompt.value})});
const data=await response.json();if(!response.ok||!data.ok||typeof data.data?.draft!=='string')throw Error(data.error?.message||data.message||'Không thể xử lý yêu cầu.');
if(g===generation){output.textContent=data.data.draft;copy.disabled=false;}
}catch(e){if(g===generation)output.textContent=e.message;}finally{if(g===generation)send.disabled=false;}};
dialog.append(title,note,quick,prompt,send,close,output,copy);document.body.append(launch,dialog);
function sync(){const a=typeof App!=='undefined'?App:null;const allowed=!!a?.token&&a?.user?.role==='SUPER_ADMIN';launch.style.display=allowed?'':'none';if(!allowed&&dialog.open)dialog.close();}
sync();setInterval(sync,1000);
})();