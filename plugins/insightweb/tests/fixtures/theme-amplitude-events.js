(function(){var A=window.amplitude,d=document;
function sec(el){var s=el.closest('section,.wp-block-group.alignfull,header,footer,aside');if(!s)return '';var h=s.querySelector('h1,h2,h3');return h?h.textContent.trim().slice(0,80):(s.tagName.toLowerCase());}
function lab(el){return (el.getAttribute('aria-label')||el.textContent||'').replace(/\s+/g,' ').trim().slice(0,80);}
d.addEventListener('click',function(e){var a=e.target.closest('a,button');if(!a)return;var h=a.getAttribute('href')||'',p={label:lab(a),href:h,page:location.pathname,section:sec(a)};
if(/wa\.me|whatsapp\.com/i.test(h))return A.track('WhatsApp Clicked',p);
if(/^tel:/i.test(h))return A.track('Phone Clicked',p);
if(/^mailto:/i.test(h))return A.track('Email Clicked',p);
if(a.matches('.wp-block-button__link,.wp-element-button,.btn,[class*="btn-"]'))return A.track('CTA Clicked',p);
if(a.host&&a.host!==location.host)return A.track('Outbound Link Clicked',p);},true);
d.addEventListener('submit',function(e){var f=e.target;A.track('Form Submitted',{form:f.id||f.getAttribute('data-form_id')||f.className.split(' ')[0]||'form',page:location.pathname,section:sec(f)});},true);
})();
