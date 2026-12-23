(() => {
  const root = document.getElementById('groupMessagePanelBuilder');
  if (!root) return;
  const list = document.getElementById('groupMessageEmbedList');
  const preview = document.getElementById('groupMessageDiscordPreview');
  const hidden = document.getElementById('groupMessageEmbedJson');
  const count = document.getElementById('groupMessagePanelCount');
  const add = document.getElementById('addGroupMessageEmbed');
  const form = root.closest('form');
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const templates = {
    welcome: {title:'🌷 Welcome to Dibiaa!',description:'Hello {mention}! We are happy to have you here. Please take a moment to explore our community.',color:'#e11d48',footer:{text:'Dibiaa Community'},fields:[{name:'📜 Read the rules',value:'Be kind, respectful and keep the community safe.',inline:false}]},
    rules: {title:'📜 Community Rules',description:'Please follow these guidelines to keep our server welcoming for everyone.',color:'#5865f2',fields:[{name:'1. Be kind & respectful',value:'Treat everyone with kindness. Avoid harassment and hate speech.',inline:false},{name:'2. No spamming',value:'Do not flood channels with repeated messages or links.',inline:false},{name:'3. Keep things appropriate',value:'Do not share offensive or harmful content.',inline:false}],footer:{text:'Dibiaa • Server Guidelines'}},
    announcement: {title:'📢 Server Announcement',description:'Write your announcement here. Share important news and updates with the community.',color:'#f59e0b',footer:{text:'Dibiaa Announcements'},timestamp:true},
    ticket: {title:'🎫 Ticket update',description:'Your ticket {ticket} has been updated. Our support team will assist you shortly.',color:'#22c55e',fields:[{name:'Status',value:'In progress',inline:true},{name:'Support team',value:'Dibiaa Support',inline:true}],footer:{text:'Dibiaa Support'}},
  };
  let embeds = [];
  try { const parsed = JSON.parse(root.dataset.embeds || '[]'); if (Array.isArray(parsed)) embeds = parsed.slice(0,10).map(item => ({...item,fields:Array.isArray(item.fields)?item.fields:[]})); } catch (_) {}
  const blank = () => ({title:'New message panel',description:'Write your message here.',color:'#5865f2',fields:[],footer:{text:'Dibiaa'}});
  function fieldEditor(embed, index) {
    return `<div class="panel-fields-head"><b>Embed fields</b><button type="button" class="text-button" data-add-field="${index}">+ Add field</button></div><div class="panel-fields">${(embed.fields||[]).map((field, fi) => `<div class="panel-field-row"><label>Field name<input data-prop="fields.${fi}.name" value="${esc(field.name)}" maxlength="256" placeholder="Field name"></label><label>Field value<textarea data-prop="fields.${fi}.value" rows="2" maxlength="1024" placeholder="Field value">${esc(field.value)}</textarea></label><label class="panel-inline-check"><input type="checkbox" data-prop="fields.${fi}.inline" ${field.inline?'checked':''}> Inline field</label><button type="button" class="text-button danger-text" data-remove-field="${index}:${fi}">Remove field</button></div>`).join('')}</div>`;
  }
  function renderEditor() {
    count.textContent = `${embeds.length} / 10 embeds`;
    add.disabled = embeds.length >= 10;
    list.innerHTML = embeds.map((e,i) => `<article class="panel-embed-editor" data-embed-index="${i}"><header><div><span class="panel-embed-number">EMBED ${i+1}</span><b>${esc(e.title || 'Untitled embed')}</b></div><div class="panel-embed-actions"><button type="button" class="text-button" data-move="${i}" data-direction="up" ${i===0?'disabled':''}>↑</button><button type="button" class="text-button" data-move="${i}" data-direction="down" ${i===embeds.length-1?'disabled':''}>↓</button><button type="button" class="text-button danger-text" data-remove-embed="${i}">Remove</button></div></header><div class="panel-input-grid"><label>Title<input data-prop="title" value="${esc(e.title)}" maxlength="256" placeholder="Panel title"></label><label>Accent color<input data-prop="color" type="color" value="${/^#[0-9a-f]{6}$/i.test(e.color||'')?e.color:'#5865f2'}"></label><label class="panel-full">Description<textarea data-prop="description" rows="3" maxlength="4096" placeholder="Write panel description">${esc(e.description)}</textarea></label><label>Author<input data-prop="author.name" value="${esc(e.author?.name)}" maxlength="256" placeholder="Author name"></label><label>Author icon URL<input data-prop="author.icon_url" value="${esc(e.author?.icon_url)}" placeholder="https://..."></label><label>Thumbnail URL<input data-prop="thumbnail.url" value="${esc(e.thumbnail?.url)}" placeholder="https://..."></label><label>Main image URL<input data-prop="image.url" value="${esc(e.image?.url)}" placeholder="https://..."></label><label>Footer text<input data-prop="footer.text" value="${esc(e.footer?.text)}" maxlength="2048" placeholder="Footer"></label><label>Footer icon URL<input data-prop="footer.icon_url" value="${esc(e.footer?.icon_url)}" placeholder="https://..."></label><label class="panel-full">Link URL<input data-prop="url" value="${esc(e.url)}" placeholder="https://..."></label></div>${fieldEditor(e,i)}<label class="panel-timestamp"><input type="checkbox" data-prop="timestamp" ${e.timestamp?'checked':''}> Show current timestamp</label></article>`).join('') || '<div class="panel-builder-empty">Choose a template above or click “Add another embed” to start building your message.</div>';
    renderPreview(); serialize();
  }
  function setPath(obj,path,value) { const parts=path.split('.'); let target=obj; for(let i=0;i<parts.length-1;i++){ if(target[parts[i]]==null) target[parts[i]]=parts[i]==='fields'?[]:{}; target=target[parts[i]]; } target[parts.at(-1)]=value; }
  function cleanEmbed(e) {
    const out={}; ['title','description','url'].forEach(k=>{if(String(e[k]||'').trim())out[k]=String(e[k]).trim();});
    if(/^#[0-9a-f]{6}$/i.test(e.color||''))out.color=e.color;
    if(e.author?.name?.trim())out.author={name:e.author.name.trim(),...(e.author.icon_url?.trim()?{icon_url:e.author.icon_url.trim()}:{})};
    if(e.thumbnail?.url?.trim())out.thumbnail={url:e.thumbnail.url.trim()};
    if(e.image?.url?.trim())out.image={url:e.image.url.trim()};
    const fields=(e.fields||[]).filter(f=>String(f.name||'').trim()&&String(f.value||'').trim()).slice(0,25).map(f=>({name:String(f.name).slice(0,256),value:String(f.value).slice(0,1024),inline:!!f.inline})); if(fields.length)out.fields=fields;
    if(e.footer?.text?.trim())out.footer={text:e.footer.text.trim(),...(e.footer.icon_url?.trim()?{icon_url:e.footer.icon_url.trim()}:{})};
    if(e.timestamp)out.timestamp=new Date().toISOString();
    return out;
  }
  function serialize() { hidden.value=JSON.stringify(embeds.map(cleanEmbed).filter(e=>Object.keys(e).length)); }
  function renderPreview() {
    preview.innerHTML=embeds.length?embeds.map(e=>`<div class="discord-embed-preview" style="--embed-accent:${esc(e.color||'#5865f2')}">${e.author?.name?`<div class="discord-embed-author">${e.author.icon_url?`<img src="${esc(e.author.icon_url)}" alt="">`:''}${esc(e.author.name)}</div>`:''}${e.title?`<h4>${esc(e.title)}</h4>`:''}${e.description?`<p>${esc(e.description).replace(/\n/g,'<br>')}</p>`:''}${e.thumbnail?.url?`<img class="discord-embed-thumb" src="${esc(e.thumbnail.url)}" alt="Thumbnail">`:''}${(e.fields||[]).length?`<div class="discord-embed-fields">${e.fields.map(f=>`<div><b>${esc(f.name)}</b><span>${esc(f.value).replace(/\n/g,'<br>')}</span></div>`).join('')}</div>`:''}${e.image?.url?`<img class="discord-embed-image" src="${esc(e.image.url)}" alt="Embed image">`:''}${e.footer?.text?`<div class="discord-embed-footer">${esc(e.footer.text)}</div>`:''}</div>`).join(''):'<div class="discord-preview-empty">Your embed preview will appear here.</div>';
  }
  function rerenderKeepFocus() { renderEditor(); }
  add.addEventListener('click',()=>{if(embeds.length<10){embeds.push(blank());renderEditor();}});
  root.querySelectorAll('[data-group-panel-template]').forEach(button=>button.addEventListener('click',()=>{if(embeds.length>=10)return;embeds.push(JSON.parse(JSON.stringify(templates[button.dataset.groupPanelTemplate])));renderEditor();}));
  list.addEventListener('input',event=>{const el=event.target;const card=el.closest('[data-embed-index]');if(!card||!el.dataset.prop)return;const i=Number(card.dataset.embedIndex);let value=el.type==='checkbox'?el.checked:el.value;setPath(embeds[i],el.dataset.prop,value);if(el.dataset.prop==='title'){card.querySelector('header b').textContent=value||'Untitled embed';}renderPreview();serialize();});
  list.addEventListener('change',event=>{if(event.target.type==='color')event.target.dispatchEvent(new Event('input',{bubbles:true}));});
  list.addEventListener('click',event=>{const remove=event.target.closest('[data-remove-embed]');if(remove){embeds.splice(Number(remove.dataset.removeEmbed),1);renderEditor();return;}const addField=event.target.closest('[data-add-field]');if(addField){const i=Number(addField.dataset.addField);embeds[i].fields=embeds[i].fields||[];if(embeds[i].fields.length<25)embeds[i].fields.push({name:'New field',value:'Field description',inline:false});renderEditor();return;}const removeField=event.target.closest('[data-remove-field]');if(removeField){const [i,fi]=removeField.dataset.removeField.split(':').map(Number);embeds[i].fields.splice(fi,1);renderEditor();return;}const move=event.target.closest('[data-move]');if(move){const i=Number(move.dataset.move),j=move.dataset.direction==='up'?i-1:i+1;if(j>=0&&j<embeds.length){[embeds[i],embeds[j]]=[embeds[j],embeds[i]];renderEditor();}}});
  form?.addEventListener('submit',()=>serialize());
  if(!embeds.length){ /* Keep the builder clean until a template or embed is selected. */ }
  renderEditor();
})();
