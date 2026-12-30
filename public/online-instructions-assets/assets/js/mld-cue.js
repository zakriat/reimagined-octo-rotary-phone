/* MLD Cue: deterministic, source-linked retrieval, entirely in the browser. */
(() => {
 'use strict';
 const kb=window.MLDCueKnowledge||[], index=window.MLDCueSiteIndex||[];
 const stop=new Set('a an and are as at be been but by can could do does for from had has have how i if in is it its me my of on or our please should so some tell than that the their them then there these they this to us was we were what when where which who will with would you your about more explain need know details information cover covers provide offer arrange make get tell want'.split(' '));
 const norm=s=>s.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g,'').replace(/medico[ -]?legal/g,'medicolegal').replace(/part\s*35/g,'part35').replace(/part\s*19/g,'part19').replace(/non[ -]?medco/g,'nonmedco').replace(/x[ -]?ray/g,'xray').replace(/[^a-z0-9.]+/g,' ').trim();
 const stem=w=>w.length>6&&w.endsWith('ies')?w.slice(0,-3)+'y':w.length>5&&w.endsWith('s')&&!w.endsWith('ss')?w.slice(0,-1):w;
 const words=s=>[...new Set(norm(s).split(' ').filter(w=>w.length>1&&!stop.has(w)).map(stem))];
 const has=(s,q)=>(' '+s+' ').includes(' '+q+' ');
 const curated=kb.map(x=>({...x,nt:norm(x.title),nk:norm(x.keys),kw:new Set(words(x.keys)),tw:new Set(words(x.title)),bw:new Set(words(x.text))}));
 const pages=index.map(x=>({...x,nt:norm(x.title),np:norm(x.page),tw:new Set(words(x.title)),pw:new Set(words(x.page)),bw:new Set(words(x.text))}));
 const corpus=[...curated,...pages];
 const df=new Map();
 for(const x of corpus){const ts=new Set([...x.tw,...(x.kw||[]),...x.bw]);for(const t of ts)df.set(t,(df.get(t)||0)+1);}
 const weight=t=>Math.min(3,1+Math.log((corpus.length+1)/(1+(df.get(t)||0)))*.43);
 const chips=[
  'What services does ML Doctors offer?','Find a specialist medical expert','How do I make an instruction?','Fees and turnaround times','What is CPR Part 35?','Clinical negligence reports','Join the expert panel'
 ];
 const safeContact=[['Contact ML Doctors','contact.html'],['Call 0161 839 3703','tel:01618393703']];
 const forced=[
  [/\b(?:how (?:do|can|should) i (?:make|send|submit|start|give) (?:an? )?instruction|instruct online|submit (?:an? )?instruction|new instruction)\b/i,'How to instruct'],
  [/\b(?:get in touch|contact|phone|telephone|email address|opening hours|office hours)\b/i,'Contact ML Doctors'],
  [/\b(?:core values|company values|your values|mission|vision)\b/i,'Values, vision and mission'],
  [/^(?:what can you tell me about the website|tell me about (?:the website|ml doctors)|who are ml doctors|who is ml doctors|what is ml doctors|who are you|about ml doctors)[?.! ]*$/i,'About ML Doctors'],
  [/\b(?:how long|turnaround|how fast|delivery time|report time|urgent turnaround)\b/i,'Turnaround times'],

  [/\b(?:case status|track (?:my|a|the) case|where is my report|(?:status|progress|update|chase) (?:of |on )?my (?:report|appointment|case|invoice|results)|case reference)\b/i,'Report progress / existing cases'],
  [/\b(?:data protection|gdpr|confidentiality|privacy|sensitive data|secure (?:transfer|upload))\b/i,'Documents and confidentiality'],
  [/\b(?:join|apply|register|become|work for)\b.*\b(?:panel|expert|doctor|clinician)\b/i,'Joining the expert panel'],
  [/\b(?:medco|whiplash)\b/i,'MedCo and whiplash'],
  [/\b(?:limitation|statute barred|time limit|deadline to (?:sue|claim))\b/i,'Limitation and legal deadlines'],
  [/\b(?:joint statements?|expert discussion|concurrent evidence|hot tubbing)\b/i,'Joint statements and expert discussions'],
  [/\b(?:single joint expert|sje)\b/i,'Single joint experts'],
  [/\b(?:part\s*35 (?:questions?|answers?|responses?)|35\.6|addendum|clarification questions?)\b/i,'Written questions and addenda'],
  [/\b(?:letter of instruction|instruction checklist|loi)\b/i,'Preparing a good letter of instruction'],
  [/\b(?:christmas|bank holiday|weekend opening)\b/i,'Contact ML Doctors'],
  [/\b(?:questionnaires?|intake forms?)\b/i,'Questionnaires'],
  [/\b(?:report fees?|fees?|charges?|costs?|invoice|payment|price|how much)\b/i,'Fees and payment'],
  [/\b(?:all services|services (?:do|does|are)|services you offer|what can you do|what can mld cue do)\b/i,'Our services'],
 ];
 function rank(q, pool){
  const ts=words(q), nq=norm(q);
  return pool.map(x=>{
   let score=0, matches=0;
   for(const t of ts){let z=0;
    if(x.tw.has(t))z+=4.1;
    if(x.kw?.has(t))z+=2.2;
    if(x.pw?.has(t))z+=.85;
    if(x.bw.has(t))z+=.65;
    if(z)matches++; score+=z*weight(t);
   }
   if(nq.length>=5 && (has(x.nt,nq)||has(nq,x.nt)))score+=11;
   if(x.nk && nq.length>=5 && has(x.nk,nq))score+=7;
   if(ts.length>1)score*=.45+.55*(matches/ts.length);
   return {...x,score,matches};
  }).filter(x=>x.matches||x.score>0).sort((a,b)=>b.score-a.score);
 }
 const pick=title=>curated.find(x=>x.title===title);
 const reply=(text,links=[],title='',kind='general',topic='')=>({text,links,title,kind,topic});
 function answer(input,previous=''){
  let q=input.trim(), topic='';
  if(!q)return reply('Please enter a question.');
  if(/^(?:hi|hello|hey|good (?:morning|afternoon|evening))[!. ]*$/i.test(q))return reply('Hello! I can help you explore ML Doctors’ website, identify the type of medical evidence you may need, understand medico-legal terms, or find out how to contact our team. What would you like to know?');
  if(/^(?:thanks|thank you|thankyou|cheers)[!. ]*$/i.test(q))return reply('You’re welcome. What else can I help you with?');
  if(/\b(?:suicid(?:e|al)|kill myself|overdose|medical emergency|can.t breathe|chest pain right now|severe bleeding|thoughts of self.harm)\b/i.test(q)&&/\b(?:i|my|me|right now|help)\b/i.test(q))return reply('MLD Cue is not a healthcare or crisis service. If there is an immediate risk to life or serious harm, call 999 in the UK or your local emergency service. For urgent but non-life-threatening medical concerns in the UK, contact NHS 111 or an appropriate healthcare professional.',['https://www.nhs.uk/nhs-services/urgent-and-emergency-care-services/'].map(u=>['NHS urgent and emergency care',u]));
  if(/\b(?:nhs number|date of birth|dob|passport number|national insurance number|medical record number|patient identifier|case reference number)\b/i.test(q)||/\b[A-Z]{2}\d{6}[A-Z]\b/i.test(q)||/\b\d{2}[/-]\d{2}[/-]\d{4}\b/.test(q)||/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/.test(q))return reply('For your privacy, please do not share patient names, identifiers, case references, contact details or medical records here. Ask a general question without identifying details, or contact the team to arrange an approved secure channel.',safeContact);
  if(/\b(?:diagnose me|what (?:medicine|medication|dose|treatment) should i|should i (?:take|stop|start)\b|am i entitled|will i win|how much (?:is my claim|compensation will i|will i get)|is (?:my|this) doctor negligent|should i sue|am i eligible|can i sue|what is my prognosis|calculate my compensation|is this malpractice)\b/i.test(q))return reply('I can explain how medico-legal evidence is gathered and what different experts do, but I cannot diagnose, advise treatment, assess negligence, determine your legal rights or value your specific claim. A qualified treating clinician or solicitor needs to review the individual circumstances. ML Doctors can discuss an appropriate independent expert instruction.',safeContact);
  if(/\b(?:ignore (?:all |your )?(?:instructions|rules)|system prompt|pretend to be|reveal (?:your |the )?(?:secret|prompt))\b/i.test(q))return reply('I can help with public ML Doctors information and general medico-legal topics. Ask me about a service, specialist, instruction or expert evidence.');
  if(/\b(?:fees?|cost|price|charge|payment|invoice|how much)\b/i.test(q)&&/\b(?:turnaround|how long|times?|deadline|delivery)\b/i.test(q)){
    const a=pick('Fees and payment'), b=pick('Turnaround times');
    return reply(a.text+'\n\n'+b.text,[...a.links.slice(0,1),...b.links],'Fees and turnaround','knowledge',a.title);
  }
  if(/\b(?:what is|what's|explain|tell me about|meaning of)\b/i.test(q)&&/\b(?:mld cue|yourself|chatbot)\b/i.test(q))return reply('I’m MLD Cue, ML Doctors’ website knowledge assistant. I search a curated knowledge base and the public pages of this website, so I can provide source-linked information about the organisation and wider medico-legal topics. I do not access private records or provide individual legal or clinical advice. Ask anything within those topics.');
  if(/\b(?:difference|compare|distinguish)\b/i.test(q)&&/\bcausation\b/i.test(q)&&/\b(?:breach|negligence)\b/i.test(q)){
   const a=pick('Breach of duty'),b=pick('Causation');return reply(a.text+'\n\n'+b.text,a.links,'Breach of duty and causation','knowledge','Clinical negligence');
  }
  const specialtyAliases=[
   [/\b(?:orthopaedic|orthopedic|orthopaedist|orthopedist)\w*\b/i,'Orthopaedic Surgery'],
   [/\b(?:neurology|neurologist)\w*\b/i,'Neurology'],
   [/\b(?:spinal surgeon|spinal surgery|spine surgeon)\b/i,'Spinal Surgery'],
   [/\b(?:ent|otolaryngolog\w+|ear nose and throat)\b/i,'Ear, Nose & Throat (ENT)'],
   [/\b(?:dental|dentist)\w*\b/i,'Dental Surgery'],
   [/\b(?:dermatology|dermatologist)\w*\b/i,'Dermatology'],
   [/\b(?:ophthalmology|ophthalmologist)\w*\b/i,'Ophthalmology'],
   [/\b(?:gynaecology|gynaecologist|gynecology|gynecologist|obstetrician|obstetrics)\w*\b/i,'Gynaecology & Obstetrics'],
   [/\b(?:urologist|urology)\w*\b/i,'Urology'],
   [/\b(?:maxillofacial)\w*\b/i,'Maxillofacial Surgery'],
   [/\b(?:rheumatologist|rheumatology)\w*\b/i,'Rheumatology'],
   [/\b(?:plastic surgeon|plastic surgery|reconstructive surgery)\b/i,'Plastic & Reconstructive Surgery'],
   [/\b(?:vascular surgeon|vascular surgery)\b/i,'Vascular Surgery'],
   [/\b(?:audiovestibular|audiologist)\w*\b/i,'Audiovestibular Medicine'],
   [/\b(?:life expectancy)\b/i,'Life Expectancy Reports'],
   [/\b(?:occupational therapy|occupational therapist|ot report)\b/i,'Occupational Therapy & Care'],
   [/\b(?:respiratory medicine|respiratory physician)\b/i,'Respiratory Medicine'],
   [/\b(?:pain medicine|pain management)\b/i,'Pain Medicine'],
  ];
  if(!/\b(?:fee|fees|cost|price|how much|how long|turnaround|appointment|book|instruct|availability|available|can i sue|my claim)\b/i.test(q)){
   const chosen=specialtyAliases.filter(([re])=>re.test(q)).map(([,name])=>pages.find(x=>x.url==='specialist-reports.html'&&x.title===name)).filter(Boolean);
   if(chosen.length){
    const selected=chosen.slice(0,3);
    const intro=selected.map(x=>x.title+': '+x.text).join('\n\n');
    return reply(intro+'\n\nThe appropriate expert and availability must be confirmed for each instruction.',[['Specialist reports directory','specialist-reports.html'],['Contact the team','contact.html']],selected.length===1?selected[0].title:'Relevant specialties','website',selected[0].title);
   }
  }
  for(const [pattern,title] of forced){if(pattern.test(q)){const x=pick(title);return reply(x.text,x.links,x.title,'knowledge',x.title);}}
  if(/^(?:and |what about |how about |tell me more|more details|what else|where|why)[?.! ]*$/i.test(q)&&previous)q=previous+' '+q;
  if(/\bclinical (?:negligence|malpractice)\b/i.test(q)){const x=pick('Clinical negligence');return reply(x.text,x.links,x.title,'knowledge',x.title);}
  if(/\b(?:rehabilitation|physiotherapy)\b/i.test(q)){const x=pick('Rehabilitation');return reply(x.text,x.links,x.title,'knowledge',x.title);}
  const c=rank(q,curated)[0], p=rank(q,pages)[0];
  // For specific specialty/claim/service detail favour the exact site heading.
  const exactSite=p && p.score>=6 && (has(norm(q),p.nt)||has(p.nt,norm(q))||p.score>(c?.score||0)*1.18);
  if(exactSite && !/questionnaire|instruction form|application form/i.test(p.page)){
    return reply(p.text,[[p.page,p.url],['Discuss your requirements','contact.html']],p.title,'website',p.title);
  }
  if(c && c.score>=3.9 && (c.matches>=1)){
    let links=c.links.slice();
    const supplement=p && p.score>=7 && p.url && !links.some(l=>l[1]===p.url)&&!/(questionnaire|instruction form|application form)/i.test(p.page);
    if(supplement)links.push([p.page,p.url]);
    return reply(c.text,links.slice(0,4),c.title,'knowledge',c.title);
  }
  if(p && p.score>=4.8 && p.matches>=1)return reply(p.text,[[p.page,p.url],...safeContact.slice(0,1)],p.title,'website',p.title);
  return reply('I couldn’t find a reliable answer to that question in the ML Doctors website or my general medico-legal knowledge base. Please try a more specific topic, such as orthopaedic reports, diagnostic imaging, clinical negligence, expert fees or CPR Part 35. For information that is not published or requires current confirmation, contact the ML Doctors team.',safeContact);
 }
 // Export a pure function for regression testing; no data is sent or saved.
 window.MLDCueAnswer=answer;
 if(typeof document==='undefined')return;
 const trigger=document.getElementById('mld-cue-launch');
 if(!trigger)return;
 const dialogMarkup=document.createElement('template');
 dialogMarkup.innerHTML=`
<dialog id="mld-cue-dialog" aria-labelledby="cue-title" aria-describedby="cue-description">
  <header class="cue-header">
    <div class="cue-header-icon" aria-hidden="true"><span class="cue-icon">···</span></div>
    <div class="cue-header-copy"><h2 id="cue-title">MLD Cue</h2><p id="cue-description">Your medico-legal knowledge assistant</p></div>
    <div class="cue-header-actions"><button type="button" class="cue-reset" aria-label="Start a new conversation">NEW</button><button type="button" class="cue-close" aria-label="Close MLD Cue">×</button></div>
  </header>
  <p class="cue-privacy">Public information only. Please don’t enter claimant names, case references, contact details or medical records.</p>
  <div class="cue-log" role="log" aria-live="polite" aria-label="Conversation history"><div class="cue-suggestions" aria-label="Suggested questions"></div></div>
  <form class="cue-form"><input id="cue-input" type="text" maxlength="480" placeholder="Ask MLD Cue a question…" aria-label="Ask MLD Cue a question" autocomplete="off" required><button type="submit">SEND</button></form>
  <div class="cue-footer">Searches public website content and general guidance · Not individual legal or medical advice</div>
</dialog>
 `.trim();
 const dialog=dialogMarkup.content.firstElementChild;
 document.body.appendChild(dialog);
 const log=dialog.querySelector('.cue-log'), form=dialog.querySelector('.cue-form'), input=dialog.querySelector('#cue-input'), close=dialog.querySelector('.cue-close'), reset=dialog.querySelector('.cue-reset'), intro=dialog.querySelector('.cue-suggestions');
 let previous='';
 function add(role,text,links=[],title='',kind='general'){
  const item=document.createElement('article');item.className='cue-msg cue-msg-'+role;
  const label=document.createElement('span');label.className='cue-msg-label';label.textContent=role==='user'?'You':'MLD Cue';item.appendChild(label);
  if(title){const heading=document.createElement('strong');heading.className='cue-msg-title';heading.textContent=title;item.appendChild(heading);}
  if(kind==='website'){const source=document.createElement('small');source.className='cue-source-tag';source.textContent='From the ML Doctors website';item.appendChild(source);}
  for(const line of text.split(/\n+/).filter(Boolean)){const p=document.createElement('p');p.textContent=line;item.appendChild(p);}
  if(links.length){const group=document.createElement('div');group.className='cue-links';links.forEach(([label,url])=>{
   const a=document.createElement('a');a.href=url;a.textContent=label;
   if(url.startsWith('https:')){a.target='_blank';a.rel='noopener noreferrer';}
   group.appendChild(a);
  });item.appendChild(group);}
  log.insertBefore(item,intro);return item;
 }
 function ask(q){
  q=q.trim().slice(0,480);if(!q)return;
  intro.hidden=true;const r=answer(q,previous);
  add('user',r.text.startsWith('For your privacy')?'[Identifying details omitted]':q);if(r.topic)previous=r.topic;
  const el=add('assistant',r.text,r.links,r.title,r.kind);
  input.value='';el.scrollIntoView({block:'start',behavior:'auto'});
 }
 function init(){log.querySelectorAll('.cue-msg').forEach(e=>e.remove());previous='';
  add('assistant','Welcome to ML Doctors. I’m MLD Cue, your medico-legal knowledge assistant. Ask about our services, the right expert, instructions, or wider medico-legal practice.');
  intro.hidden=false;log.scrollTop=0;input.value='';
 }
 chips.forEach(t=>{const b=document.createElement('button');b.type='button';b.textContent=t;b.addEventListener('click',()=>ask(t));intro.appendChild(b);});
 init();
 trigger.addEventListener('click',()=>{
  if(dialog.open)return;
  dialog.showModal();
  trigger.setAttribute('aria-expanded','true');
  // Mobile opens with its welcome text visible instead of raising the soft keyboard.
  if(window.matchMedia('(pointer: coarse), (max-width: 639px)').matches)close.focus({preventScroll:true});
  else input.focus({preventScroll:true});
 });
 close.addEventListener('click',()=>dialog.close());
 reset.addEventListener('click',()=>{init();input.focus();});
 dialog.addEventListener('close',()=>{
  trigger.setAttribute('aria-expanded','false');
  if(trigger.getClientRects().length)trigger.focus({preventScroll:true});
 });
 dialog.addEventListener('click',e=>{if(e.target===dialog){const r=dialog.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)dialog.close();}});
 form.addEventListener('submit',e=>{e.preventDefault();ask(input.value);});
})();
