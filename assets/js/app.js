const BASE=(()=>{try{const el=[...document.scripts].find(x=>/(^|\/)app\.js(?:\?|$)/.test(x.getAttribute('src')||''));if(!el)return'';const dir=new URL(el.getAttribute('src'),location.href).pathname.replace(/\/assets\/js\/app\.js$/,'').replace(/\/app\.js$/,'');return dir==='/'?'':dir}catch(e){return''}})();const url=p=>typeof p==='string'&&p.charAt(0)==='/'?BASE+p:p;const $=(s,r=document)=>r.querySelector(s),$$=(s,r=document)=>[...r.querySelectorAll(s)];const escapeHtml=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));const root=$('#root');let route=location.pathname.replace(/\/$/,'')||'/';if(BASE&&(route===BASE||route.startsWith(BASE+'/')))route=route.slice(BASE.length)||'/';const aliases={'/prihlaseni':'/login','/registrace':'/register','/herni-mody':'/game-modes','/funkce':'/features'};route=aliases[route]||route;const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;let profile={first:'Alex',last:'Novák',username:'alex180',email:'alex@example.cz',avatar:'🎯'};let hasDemoProfile=false;try{const raw=sessionStorage.getItem('dartiqo-demo-profile');if(raw){hasDemoProfile=true;profile={...profile,...JSON.parse(raw)}}}catch{}const currentUser=(()=>{try{return JSON.parse($('#current-user')?.textContent||'null')}catch{return null}})();if(currentUser){profile={...profile,...currentUser};hasDemoProfile=true}let csrfToken=$('meta[name="csrf-token"]')?.content||'';async function api(path,data,method='POST'){const res=await fetch(url(path),{method,credentials:'same-origin',headers:method==='GET'?{'Accept':'application/json'}:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':csrfToken},body:method==='GET'?undefined:JSON.stringify(data||{})});let body={};try{body=await res.json()}catch{}if(body.csrf)csrfToken=body.csrf;return{status:res.status,...body}}function toast(s){$('#toast').textContent=s;$('#toast').classList.add('toast-visible');clearTimeout(window.toastTimer);window.toastTimer=setTimeout(()=>$('#toast').classList.remove('toast-visible'),4000)}function modal(title,body){const d=document.createElement('div');d.className='fixed inset-0 z-[80] flex items-center justify-center bg-black/60 p-6 backdrop-blur-md';d.innerHTML=`<section class="w-full max-w-md rounded-3xl bg-surface p-8" role="dialog" aria-modal="true" aria-label="${escapeHtml(title)}"><button class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink! ml-auto" data-close aria-label="Zavřít">×</button><h3 class="my-4">${escapeHtml(title)}</h3><p class="text-sm">${body}</p></section>`;document.body.append(d);$('[data-close]',d).onclick=()=>d.remove();d.onclick=e=>{if(e.target===d)d.remove()};d.onkeydown=e=>{if(e.key==='Escape')d.remove()};$('[data-close]',d).focus()}
const navItems=[['Domů','/'],['Herní módy','/game-modes'],['Trénink','/training'],['Kariéra','/career'],['Online','/online'],['Statistiky','/statistics'],['O Dartiqo','/about']];const brand=()=>'<a class="flex items-center gap-2 font-display text-2xl font-bold tracking-tighter [&_img]:size-9 [&_img]:rounded-lg max-md:home:text-[22px] max-md:home:[&_img]:size-[30px]" href="'+url("/")+'"><img src="'+url("/assets/images/logo.png")+'" alt="">dartiqo<span class="text-accent">.</span></a>';const nav=()=>`<header id="site-nav" class="fixed top-4 right-4 left-4 z-50 mx-auto flex max-w-7xl items-center justify-between gap-4 rounded-2xl border border-line bg-canvas/80 px-5 py-3 shadow-[0_10px_35px_#0002] backdrop-blur-3xl [&.scrolled]:top-2 [&.scrolled]:py-[9px] home:absolute home:top-[60px] home:right-[calc(var(--frame-width)+40px)] home:left-[calc(var(--frame-width)+40px)] home:max-w-none home:border-0 home:bg-transparent home:px-0 home:py-2 home:text-white home:shadow-none home:backdrop-blur-none max-md:home:top-[29px] max-md:home:right-[calc(var(--frame-width)+18px)] max-md:home:left-[calc(var(--frame-width)+18px)]">${brand()}<nav class="hidden items-center gap-5 text-[10px] font-medium xl:flex [&_a]:text-muted [&_a]:hover:text-accent [&_a.active]:text-accent home:[&_a]:text-[#bbb] home:[&_a.active]:text-accent">${navItems.map(([n,u])=>`<a href="${url(u)}" class="${route===u?'active':''}">${n}</a>`).join('')}</nav><div class="flex items-center gap-3"><button class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink!" data-theme aria-label="Přepnout světlý a tmavý režim">◐</button><a class="text-[11px] hidden sm:block" href="${url(currentUser?"/app":"/login")}">${currentUser?'Můj účet':'Přihlásit se'}</a><a class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] max-sm:hidden" href="${url("/register")}">Začít hrát ↗</a><button class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink! xl:hidden" id="menu-toggle" aria-expanded="false" aria-label="Otevřít menu">☰</button></div></header>`;const footer=()=>`<footer class="border-t border-line py-10"><div class="mx-auto w-full max-w-7xl px-6 md:px-12 flex flex-col md:flex-row justify-between gap-8">${brand()}<div class="flex flex-wrap gap-5 text-xs text-muted">${[['Funkce','/features'],['Turnaje','/tournaments'],['Žebříčky','/leaderboards'],['Kontakt','/contact'],['Demo aplikace','/app']].map(([n,u])=>`<a href="${url(u)}">${n}</a>`).join('')}</div><span class="text-[10px] text-zinc-500">© 2026 Dartiqo · Designové demo</span></div></footer>`;const intro=(ey,h,p)=>`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pt-36 pb-12 [&_h1]:mt-5 [&_h1]:max-w-4xl [&_p]:mt-6 [&_p]:max-w-xl [&_p]:text-sm"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${ey}</span><h1>${h}</h1><p>${p}</p></section>`;const cta=()=>`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-20"><div class="rounded-[32px] bg-accent text-black p-9 md:p-14 flex flex-col md:flex-row gap-8 justify-between items-start md:items-center"><h2>Další kapitola?<br>Ta je tvoje.</h2><a href="${url("/register")}" class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] !bg-black !text-white">Vytvořit profil ↗</a></div></section>`;
const screens=['Dashboard','X01 Match','Herní módy','Trénink','Kariéra','Statistiky'];const bars=()=>'<div class="mt-4 flex h-24 items-end gap-2 [&_i]:flex-1 [&_i]:rounded-t-sm [&_i]:bg-accent">'+[32,55,42,70,59,84,95].map(n=>`<i style="height:${n}%"></i>`).join('')+'</div>';function phoneUI(i){return `<div class="animate-phone stage:animate-screen [&_h3]:mb-3 [&_h3]:text-lg showcase:[&_h3]:text-xl max-md:showcase:[&_h3]:text-[17px]"><span class="text-[8px] text-zinc-400">DARTIQO / ${screens[i].toUpperCase()}</span>${i===0?`<h3 class="mt-2">Ahoj, Alex 👋</h3><div class="my-4 rounded-2xl bg-accent p-4 text-black [&_p]:text-[#454800] showcase:my-5 showcase:p-[18px] max-md:showcase:my-[15px] max-md:showcase:p-[13px]"><span class="text-[9px]">TVŮJ DALŠÍ LEVEL</span><h3 class="!text-2xl mt-2">Každý hod<br>tě posouvá.</h3><span class="text-[9px]">LEVEL 12 · 640 / 1 000 XP</span></div><div class="grid grid-cols-2 gap-2"><div class="rounded-xl bg-[#232326] p-3"><b>58.4</b><p class="text-[8px]">Průměr</p></div><div class="rounded-xl bg-[#232326] p-3"><b>32 %</b><p class="text-[8px]">Checkout</p></div></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><b>◎ Rychlá hra</b><span>↗</span></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><b>⚑ Tvoje kariéra</b><span>↗</span></div>`:i===1?`<h3 class="mt-2">501 · Double out</h3><div class="my-4 rounded-2xl bg-accent p-4 text-black [&_p]:text-[#454800] showcase:my-5 showcase:p-[18px] max-md:showcase:my-[15px] max-md:showcase:p-[13px] text-center"><span class="text-[9px]">ALEX · NA ŘADĚ</span><div class="text-6xl font-display font-bold my-3">181</div><span class="text-[9px]">PRŮMĚR 60.2 · LEG 2</span></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><b>DartBot · úroveň 4</b><b>245</b></div><div class="grid grid-cols-3 gap-2 mt-4">${[26,41,45,60,85,100,125,140,180].map(n=>`<span class="rounded-xl bg-[#232326] p-3 text-center text-xs">${n}</span>`).join('')}</div>`:i===2?`<h3 class="mt-2">Co dnes hrajeme?</h3>${['501 / Klasika','DartBot / Výzva','Cricket / Taktika','Online / Souboj','Kariéra / Tvůj příběh'].map((n,j)=>`<div class="${j===0?'my-4 rounded-2xl bg-accent p-4 text-black [&_p]:text-[#454800] showcase:my-5 showcase:p-[18px] max-md:showcase:my-[15px] max-md:showcase:p-[13px]':'flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]'} text-xs">${n} ↗</div>`).join('')}`:i===3?`<h3 class="mt-2">Čas pro přesnost.</h3><div class="my-4 rounded-2xl bg-accent p-4 text-black [&_p]:text-[#454800] showcase:my-5 showcase:p-[18px] max-md:showcase:my-[15px] max-md:showcase:p-[13px]"><div class="text-5xl font-bold">D20</div><p class="text-[10px] mt-2">Dnes míříme na doubly.</p></div>${['Around the Clock','121 Checkout','Bob’s 27','Pressure Training'].map(n=>`<div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]">${n}<span>↗</span></div>`).join('')}`:i===4?`<h3 class="mt-2">Tvůj příběh.</h3><div class="text-center text-7xl text-accent my-8">♜</div><div class="my-4 rounded-2xl bg-accent p-4 text-black [&_p]:text-[#454800] showcase:my-5 showcase:p-[18px] max-md:showcase:my-[15px] max-md:showcase:p-[13px]"><b>Lokální šampion</b><p class="text-[9px]">LEVEL 12 · DALŠÍ CÍL: REGION</p></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]">Páteční pohár <b>+250 XP</b></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]">Regionální kvalifikace <b>↗</b></div>`:`<h3 class="mt-2">Lepší než včera.</h3><div class="my-4 rounded-2xl bg-accent p-4 text-black [&_p]:text-[#454800] showcase:my-5 showcase:p-[18px] max-md:showcase:my-[15px] max-md:showcase:p-[13px]"><span class="text-[9px]">PRŮMĚR NA 3 ŠIPKY</span><div class="text-5xl font-bold mt-2">58.4</div></div>${bars()}<div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]">Checkout <b>32 %</b></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]">Nejvyšší zavření <b>121</b></div>`}<p class="text-[7px] mt-4 text-zinc-500">UKÁZKOVÁ DATA</p></div>`}const phone=(i=0,cls='',id='')=>`<div class="relative h-[514px] w-[260px] shrink-0 rounded-[43px] bg-[linear-gradient(110deg,#707074,#18181b_17%,#060608_70%,#777)] p-[7px] shadow-[0_0_0_1px_#7778,0_35px_65px_#0008,inset_0_0_0_2px_#aaa4] before:absolute before:top-[100px] before:-left-[3px] before:h-[42px] before:w-[3px] before:rounded-[3px] before:bg-[#656569] before:content-[''] stage:-rotate-6 stage:shadow-[0_0_0_1px_#7778,0_35px_65px_#0005] max-md:stage:scale-[.56] max-md:stage:shrink-0 authside:mx-auto authside:mt-8 authside:-rotate-12 authside:scale-[.86] ${cls}"><div class="relative h-full overflow-hidden rounded-[36px] bg-[#101012] px-4 py-[18px] text-left text-[#fafafa] showcase:rounded-[43px] showcase:px-[18px] showcase:py-[19px] max-md:showcase:rounded-[35px] max-md:showcase:px-3.5 max-md:showcase:py-[17px]"><div class="absolute top-[11px] left-1/2 z-[3] h-[21px] w-[75px] -translate-x-1/2 rounded-[20px] bg-black showcase:top-3"></div><div class="mb-7 flex justify-between px-1 text-[8px] font-bold showcase:pt-1"><span>9:41</span><span>▮▮▮ ◒ ▰</span></div><div ${id?`id="${id}"`:''}>${phoneUI(i)}</div></div></div>`;
const gameData=[['x01','X01','Od 501 k nule. Každý hod mění hru.','501','Klasika'],['cricket','Cricket','Uzavři čísla. Přečti soupeře. Ovládni terč.','20 / 19','Taktika'],['dartbot','DartBot','Soupeř, který má čas, když ho máš ty.','◉','Sólo'],['local','S kamarádem','Jeden terč. Dva hráči. Nekonečná rivalita.','1 vs 1','Lokálně'],['online','Online','Další soupeř je jen o jeden hod dál.','↗','Multiplayer'],['ranked','Ranked','Každý zápas může změnit tvoje pořadí.','Ⅱ','Soutěž'],['training','Trénink','Krátká výzva. Dlouhodobý posun.','◎','Přesnost'],['career','Kariéra','Od prvního turnaje až po vlastní odkaz.','♜','Příběh']];const gameCards=(limit=8)=>`<div class="grid gap-4 md:grid-cols-4">${gameData.slice(0,limit).map((g,i)=>`<a class="group relative flex min-h-56 flex-col overflow-hidden rounded-3xl border border-line bg-surface p-7 transition-all duration-200 hover:-translate-y-[5px] hover:border-accent/80 [&_p]:max-w-xs [&_p]:text-xs ${i===0||i===7?'md:col-span-2 md:row-span-2':''}" ${i===0||i===7?'data-big':''} href="${url("/game-modes/"+(g[0]))}"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${g[4]}</span><div class="my-6 font-display text-6xl font-bold tracking-tighter text-accent group-data-[big]:my-auto group-data-[big]:py-10 group-data-[big]:text-8xl">${g[3]}</div><h3>${g[1]} <span class="float-right">↗</span></h3><p class="mt-3">${g[2]}</p></a>`).join('')}</div>`;const stories=[['Score Counter','Počítání nech aplikaci. Ty zůstaň v rytmu hry.',1,'/game-modes/x01'],['DartBot','Vyber soupeře podle svého tempa a zkus ho překonat.',2,'/game-modes/dartbot'],['Online Multiplayer','Přátelský souboj nebo další bod do žebříčku.',1,'/online'],['Training','Trénuj konkrétní slabiny. Nejen oblíbenou dvacítku.',3,'/training'],['AI Coach','Ukázka doporučení, která propojují statistiky s dalším tréninkem.',5,'/training#coach'],['Career Mode','Buduj svůj vlastní šipkařský příběh, turnaj po turnaji.',4,'/career'],['Statistics','Poznej svůj výkon v souvislostech, ne jen podle jednoho legu.',5,'/statistics']];
function home(){return `<section class="relative isolate h-[calc(100svh-32px)] min-h-[740px] max-h-[1080px] overflow-hidden bg-[#0b0b0b] text-white max-md:h-[790px] max-md:min-h-0 max-md:max-h-none"><div class="pointer-events-none absolute inset-[80px_3%_0] -z-2 bg-[repeating-linear-gradient(90deg,transparent_0,transparent_calc(12.5%-1px),#ffffff13_12.5%)] [mask-image:linear-gradient(transparent,#000_15%,#000_80%,transparent)]"></div><h1 class="pointer-events-none absolute top-[27%] right-[5%] left-[5%] z-0 m-0 flex items-center justify-between gap-[12%] text-[clamp(58px,7.6vw,126px)] leading-[1.05] font-medium tracking-[-.075em] whitespace-nowrap min-[1500px]:top-[30%] max-[1100px]:right-[4%] max-[1100px]:left-[4%] max-[1100px]:text-[8vw] max-md:top-[19%] max-md:text-[10vw] [&_span:last-child]:text-accent max-md:[&_span]:relative max-md:[&_span]:z-[3]"><span>Tvá hra.</span><span>Tvůj odkaz.</span></h1><div class="pointer-events-none absolute -bottom-[2%] left-[16%] -z-1 h-[42%] w-[68%] rounded-full bg-[radial-gradient(ellipse,#faff0062_0%,#faff0024_45%,transparent_72%)] blur-[30px] max-md:bottom-[4%] max-md:-left-[10%] max-md:h-[40%] max-md:w-[120%]"></div><div data-showcase class="absolute top-[14%] left-1/2 z-[2] ml-6 h-[840px] w-[560px] origin-[50%_70%] -translate-x-1/2 [mask-image:linear-gradient(#000_0%,#000_82%,transparent_100%)] min-[1500px]:top-[13%] min-[1500px]:h-[990px] min-[1500px]:w-[660px] max-[1100px]:top-[18%] max-[1100px]:h-[765px] max-[1100px]:w-[510px] max-md:top-[25%] max-md:left-[48%] max-md:ml-[17px] max-md:h-[690px] max-md:w-[460px] max-md:[mask-image:linear-gradient(#000_0%,#000_80%,transparent_100%)]" id="hero-product"><img class="pointer-events-none absolute inset-0 h-full w-full object-contain" src="${url("/assets/images/hand-phone.png")}" alt="Ruka držící telefon s aplikací Dartiqo">${phone(0,'showcase:absolute showcase:z-[3] showcase:top-[4.5%] showcase:left-[20.4%] showcase:h-[69.1%] showcase:w-[50.3%] showcase:translate-x-0 showcase:rotate-0 showcase:animate-none showcase:overflow-hidden showcase:rounded-[43px] showcase:bg-transparent showcase:p-0 showcase:shadow-none showcase:before:hidden','hero-screen')}</div></section><section data-controls class="py-[30px] max-md:px-[18px] max-md:py-[25px] max-[1100px]:[&>.flex]:flex-col mx-auto w-full max-w-7xl px-6 md:px-12"><div class="flex flex-col md:flex-row justify-between items-center gap-5"><p class="text-sm">Hraj. Trénuj. Soutěž.<br><span class="text-xs">Buduj svou šipkařskou kariéru.</span></p><div class="relative z-10 mt-3 flex flex-wrap justify-center gap-2 controls:mt-0 controls:max-w-[660px] !mt-0"><button class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink!" data-slide="-1" aria-label="Předchozí obrazovka">←</button>${screens.map((n,i)=>`<button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px] ${i===0?'active':''}" data-screen="${i}" aria-pressed="${i===0}">${n}</button>`).join('')}<button class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink!" data-slide="1" aria-label="Další obrazovka">→</button></div><a href="#story" class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] shrink-0">Prozkoumat ↓</a></div></section><div class="flex justify-center gap-12 overflow-hidden bg-accent py-5 text-xs font-bold tracking-widest text-black uppercase max-md:gap-[22px] max-md:text-[9px]"><span>TVŮJ TERČ</span><span>✳</span><span>TVŮJ POSUN</span><span>✳</span><span>TVŮJ DARTIQO</span></div><section id="story" class="mx-auto w-full max-w-7xl px-6 md:px-12 py-20 md:py-28 max-md:py-[60px]"><div class="mb-10 flex flex-col justify-between gap-6 md:flex-row md:items-end [&_p]:max-w-sm [&_p]:text-sm"><div><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">VŠECHNO PRO TVOU HRU</span><h2 class="mt-4">Všechny tvoje šipky.<br><span class="text-accent">Jedno místo.</span></h2></div><p>Prohlédni si vizi aplikace. Obrazovky a výsledky jsou interaktivní designové ukázky.</p></div><div class="relative h-[450svh] max-md:h-[400svh]" id="story-track"><div id="story-stage" class="sticky top-[100px] grid h-[calc(100svh-120px)] min-h-[550px] max-h-[900px] grid-cols-2 items-center gap-[70px] max-md:top-[85px] max-md:h-[calc(100svh-105px)] max-md:min-h-[440px] max-md:grid-cols-[44%_56%] max-md:gap-0 max-md:overflow-clip"><div class="relative flex h-full items-center justify-center perspective-[1000px] max-md:min-w-0 before:pointer-events-none before:absolute before:size-80 before:max-w-full before:rounded-full before:bg-accent/5 before:blur-[45px] before:content-[''] max-md:before:h-[250px] max-md:before:w-[130px]">${phone(1,'','story-screen')}</div><div class="min-w-0 max-md:pl-2"><div class="mb-[45px] flex gap-2.5 max-md:mb-[27px] max-md:gap-[5px] [&_button]:h-7 [&_button]:flex-1 [&_button]:border-0 [&_button]:border-t-2 [&_button]:border-line [&_button]:bg-transparent [&_button]:pt-2.5 [&_button]:text-left [&_button]:text-[9px] [&_button]:text-muted [&_button.active]:border-accent [&_button.active]:text-ink max-md:[&_button]:text-[8px]" role="group" aria-label="Vybrat funkci">${stories.map((s,i)=>`<button data-story-jump="${i}" aria-label="${s[0]}" aria-pressed="${i===0}" class="${i===0?'active':''}"><span>0${i+1}</span></button>`).join('')}</div><div id="story-copy-content" aria-live="polite"><article class="min-h-[300px] animate-story max-md:min-h-[250px] [&_h3]:my-5 [&_h3]:text-[clamp(30px,4vw,58px)] [&_h3]:leading-[1.05] [&_h3]:tracking-[-.05em] [&_h3]:text-ink max-md:[&_h3]:text-[clamp(21px,5.5vw,31px)] [&_p]:mb-7 [&_p]:max-w-[350px] [&_p]:text-[15px] max-md:[&_p]:text-[11px] max-md:[&_p]:leading-[1.7]"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">01 / DARTIQO</span><h3>${stories[0][0]}</h3><p>${stories[0][1]}</p><a class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" href="${url(stories[0][3])}">Prozkoumat ↗</a></article></div><div class="mt-[30px] h-0.5 bg-line max-md:mt-[15px] [&_i]:block [&_i]:h-full [&_i]:w-0 [&_i]:bg-accent"><i id="story-progress"></i></div></div></div></div></section><section class="mx-auto w-full max-w-7xl px-6 md:px-12 py-20 md:py-28 max-md:py-[60px]"><div class="mb-10 flex flex-col justify-between gap-6 md:flex-row md:items-end [&_p]:max-w-sm [&_p]:text-sm"><div><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">NAJDI SVOU VÝZVU</span><h2 class="mt-4">Dnes podle tebe.</h2></div><a href="${url("/game-modes")}" class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]">Všechny herní módy ↗</a></div>${gameCards(5)}</section><section class="py-20 md:py-28 max-md:py-[60px]" id="demo"><div class="mx-auto w-full max-w-7xl px-6 md:px-12"><div class="mb-10 flex flex-col justify-between gap-6 md:flex-row md:items-end [&_p]:max-w-sm [&_p]:text-sm"><div><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">TEĎ JSI NA ŘADĚ</span><h2 class="mt-4">Vyzkoušej Dartiqo.</h2></div><p>Klikni na terč. Zavři náhodné skóre třemi šipkami; poslední zásah musí být double.</p></div><div class="grid md:grid-cols-2 gap-10 items-center rounded-3xl border border-line bg-surface p-6 md:p-8"><svg id="board" class="mx-auto w-full max-w-[440px] [filter:drop-shadow(0_16px_25px_#0005)]" viewBox="0 0 500 500" role="group" aria-label="Interaktivní šipkový terč"></svg><div><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">CHECKOUT CHALLENGE</span><div id="score" class="text-8xl font-display font-bold text-accent my-5">81</div><p id="dart-count" class="text-sm">0 / 3 šipky</p><p id="demo-message" role="status" class="text-xs min-h-10 mt-3">Poslední šipka musí být double.</p><div class="flex gap-3 flex-wrap mt-5"><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" id="new-challenge">Nová výzva ↗</button><button class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" id="checkout-hint">Ukázat cestu</button></div></div></div></div></section>${cta()}`}
function games(){return intro('HERNÍ MÓDY','Jedna vášeň.<br><span class="text-accent">Osm způsobů hry.</span>','Od klasické 501 po vlastní kariéru. Vyber režim a prozkoumej jeho nastavení.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24">${gameCards()}</section>`+cta()}
function modeDetail(id){const g=gameData.find(g=>g[0]===id)||gameData[0];return intro(g[4],g[1]+'.<br><span class="text-accent">Tvoje další výzva.</span>',g[2])+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24 grid lg:grid-cols-2 gap-6"><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="mb-3 inline-block text-[9px] tracking-widest text-accent uppercase">INTERAKTIVNÍ NASTAVENÍ · UKÁZKA</span><h3>Nastav si vlastní tempo</h3><label for="start-score">Výchozí skóre</label><select id="start-score"><option>301</option><option selected>501</option><option>701</option></select><label for="finish">Zakončení</label><select id="finish"><option>Double out</option><option>Straight out</option><option>Master out</option></select><label for="difficulty">${id==='dartbot'?'Úroveň bota':'Délka zápasu'}</label><select id="difficulty">${(id==='dartbot'?['Začátečník','Pokročilý','Expert']:['Na 1 vítězný leg','Na 3 vítězné legy','Na 5 vítězných legů']).map(v=>`<option>${v}</option>`).join('')}</select><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-6" data-demo="Nastavení je připravené. Spouštění plné hry není součástí designového dema.">Připravit zápas ↗</button></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 flex flex-col justify-center text-center"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${g[1]} / NÁHLED</span><div class="text-8xl font-display font-bold text-accent my-8" id="config-preview">${id==='cricket'?'20 · 19':'501'}</div><span id="config-caption" class="rounded-full bg-surface-2 px-3 py-1.5 text-[9px] uppercase tracking-widest text-muted mx-auto">Double out</span><p class="text-xs mt-6">Alex vs ${id==='dartbot'?'DartBot':'Sam'} · Ukázkoví hráči</p></div><article class="rounded-3xl border border-line bg-surface p-6 md:p-8 lg:col-span-2"><h3>Jak se hraje</h3><div class="grid md:grid-cols-3 gap-7 mt-5">${(id==='cricket'?['Uzavírej čísla 15 až 20 a bull třemi zásahy.','Na čísle, které soupeř ještě neuzavřel, můžeš bodovat.','Vyhraješ po uzavření všech cílů, pokud nemáš méně bodů.']:['V jednom tahu máš tři šipky. Každý zásah ovlivní tvoje skóre.','V X01 odečítáš body a musíš dosáhnout přesně nuly.','Způsob zakončení určuje nastavení. Double out vyžaduje double.']).map((v,i)=>`<div><span class="text-accent text-xs">0${i+1}</span><p class="text-sm mt-3">${v}</p></div>`).join('')}</div><p class="mt-5 text-[10px] leading-relaxed text-muted">Konfigurátor ukazuje podobu nastavení. ${g[1]} je připravovaný režim; skutečný zápas se zde nespouští.</p></article></section>`}
const trainings=[['Around the Clock','Přesnost','Postupně zasáhni čísla 1 až 20.'],["Bob’s 27",'Doubly','Začni na 27 bodech a projdi doubly.'],['121 Checkout','Zavírání','Zkus zavřít 121 na devět šipek.'],['Shanghai','Přesnost','Single, double, triple jednoho čísla.'],['Halve-It','Přesnost','Plň cíle, jinak se skóre půlí.'],['Doubles Training','Doubly','Soustřeď se na rozhodující kruh.'],['Scoring Practice','Skórování','Najdi konzistentní rytmus.'],['Checkout Practice','Zavírání','Trénuj cestu k poslednímu doublu.'],['Accuracy Challenge','Přesnost','Méně rozptylu, více jistoty.'],['Pressure Training','Zavírání','Tři šipky. Jeden pokus.']];function trainingCards(cat='Vše'){return trainings.filter(t=>cat==='Vše'||t[1]===cat).map((t,i)=>`<button class="rounded-3xl border border-line bg-surface p-6 md:p-8 text-left hover:border-accent" data-training="${escapeHtml(t[0])}"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${t[1]}</span><div class="text-accent text-4xl my-5">${['◎','27','121','Ⅲ'][i%4]}</div><h3>${t[0]}</h3><p class="text-xs mt-3">${t[2]}</p><span class="text-xs inline-block mt-5">Detail tréninku ↗</span></button>`).join('')}
const heatmap=()=>`<div class="mt-5 grid grid-cols-10 gap-1 [&_i]:block [&_i]:aspect-square [&_i]:rounded-sm [&_i]:bg-accent" aria-label="Ukázková tepelná mapa zásahů">${Array.from({length:50},(_,i)=>`<i style="opacity:${.15+((i*17)%80)/100}"></i>`).join('')}</div>`;function training(){return intro('TRAINING LAB','Trénuj chytřeji.<br><span class="text-accent">Házej lépe.</span>','Deset cest, jak proměnit další trénink v konkrétní posun.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><div class="flex flex-wrap gap-2 mb-7">${['Vše','Přesnost','Doubly','Zavírání','Skórování'].map((n,i)=>`<button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px] ${i===0?'active':''}" data-training-filter="${n}">${n}</button>`).join('')}</div><div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4" id="training-list">${trainingCards()}</div></section><section class="mx-auto w-full max-w-7xl px-6 md:px-12 py-20 md:py-28 max-md:py-[60px]" id="coach"><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 grid md:grid-cols-2 gap-10"><div><span class="mb-3 inline-block text-[9px] tracking-widest text-accent uppercase">AI COACH · SIMULOVANÁ ANALÝZA</span><h2>Ví, kam<br>mířit příště.</h2><p class="text-sm mt-5">Prohlédni si ukázku doporučení podle modelových tréninkových dat.</p><select id="coach-select" class="mt-5"><option value="double">Zlepšit doubly</option><option value="score">Zlepšit skórování</option></select><p id="coach-advice" class="mt-5 text-sm">V ukázkových datech je D16 méně úspěšný než D20. Zkus deset minut cíleného tréninku D16.</p></div><div>${heatmap()}<div class="grid grid-cols-2 gap-3 mt-6"><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 !p-4"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">PŘESNOST</span><div class="mt-3 font-display text-4xl font-bold">68 %</div></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 !p-4"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">POSUN</span><div class="mt-3 font-display text-4xl font-bold">+12 %</div></div></div></div></div></section>`}
const levels=['Amatér','Lokální soutěže','Regionální turnaje','Národní úroveň','Profesionální okruh','Světová špička'];function career(){return intro('TVŮJ VLASTNÍ PŘÍBĚH','Od první šipky<br><span class="text-accent">až na vrchol.</span>','Reálné výsledky, herní postup a další cíl na obzoru. Prozkoumej návrh kariérního světa.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><div class="grid lg:grid-cols-[1.5fr_1fr] gap-6"><div class="relative grid min-h-[420px] grid-cols-2 gap-7 rounded-3xl bg-[radial-gradient(ellipse,#faff0010,transparent_70%),var(--color-surface)] p-5 before:pointer-events-none before:absolute before:inset-[25%_12%] before:-rotate-[10deg] before:rounded-[40%] before:border-2 before:border-dashed before:border-accent/25 before:content-[''] md:grid-cols-3 md:p-12">${levels.map((l,i)=>`<button class="relative flex -rotate-3 flex-col items-center justify-center gap-3 rounded-2xl border border-line bg-canvas p-5 text-center shadow-[5px_8px_0_#0003] even:translate-y-[18px] even:rotate-3 [&.active]:border-accent [&.active]:shadow-[0_0_30px_#faff0018] [&_strong]:text-3xl [&_strong]:text-accent ${i===1?'active':''}" data-level="${i}"><strong>${['◎','⚑','♜','★','♛','✦'][i]}</strong><span class="text-xs">${l}</span><small class="text-[9px] text-zinc-500">LEVEL ${i*10+1}</small></button>`).join('')}</div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8" id="career-detail"></div></div><div class="grid md:grid-cols-3 gap-4 mt-6"><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">PROFIL HRÁČE · DEMO</span><h3 class="mt-4">Alex / Level 12</h3><div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-2 [&_i]:block [&_i]:h-full [&_i]:bg-accent [&_i]:transition-all [&_i]:duration-300"><i style="width:64%"></i></div><p class="text-xs mt-3">640 / 1 000 XP</p></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">DALŠÍ TURNAJ · UKÁZKA</span><h3 class="mt-4">Páteční pohár</h3><p class="text-xs mt-3">16. října · 18:00 · 16 hráčů</p></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">SBÍRKA</span><div class="text-accent text-4xl mt-4">♜ ✦ ⚑</div><p class="text-xs mt-3">První výhra · 100 her · První turnaj</p></div></div></section>`}
const players=[['Niko180',68.2,'Ranked'],['DoubleQueen',61.7,'Přátelský'],['BullseyeTom',74.1,'Ranked'],['MiaDarts',55.3,'Přátelský']];const lobbyRows=(f='Vše')=>players.filter(p=>f==='Vše'||p[2]===f).map((p,i)=>`<article class="rounded-3xl border border-line bg-surface p-6 md:p-8 flex items-center gap-4"><div class="rounded-full bg-accent text-black w-11 h-11 flex items-center justify-center font-bold">${p[0][0]}</div><div class="flex-1"><h3 class="!text-base">${p[0]}</h3><p class="text-xs">${p[2]} · 501 · Ø ${p[1]}</p></div><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" data-demo="Ukázka pozvánky pro ${p[0]}. Toto lobby neobsahuje skutečné online hráče.">Vyzvat ↗</button></article>`).join('');function online(){return intro('ONLINE / LOBBY','Soupeři<br><span class="text-accent">nečekají.</span>','Přátelský zápas, ranked nebo turnaj. Tady začíná společná hra.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><span class="mb-3 inline-block text-[9px] tracking-widest text-accent uppercase">VŠICHNI HRÁČI A STATUSY JSOU DEMONSTRAČNÍ</span><div class="grid lg:grid-cols-[1.5fr_1fr] gap-7"><div><div class="flex gap-2 mb-5">${['Vše','Ranked','Přátelský'].map((n,i)=>`<button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px] ${i===0?'active':''}" data-lobby="${n}">${n}</button>`).join('')}</div><div class="grid gap-3" id="lobby">${lobbyRows()}</div></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">TVŮJ DALŠÍ SOUBOJ</span><h2 class="my-6">Najdi<br>svůj match.</h2><label for="match-type">Typ zápasu</label><select id="match-type"><option>Ranked · 501</option><option>Přátelský · 301</option></select><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] w-full mt-6" id="matchmaking">Vyzkoušet hledání ↗</button><p id="match-state" class="text-xs mt-4" role="status">Simulace hledání soupeře.</p><a href="${url("/leaderboards")}" class="text-xs text-accent inline-block mt-5">Prohlédnout žebříčky ↗</a></div></div></section>`}
const periods={'7 dní':[45,52,49,61,55,64,68],'30 dní':[39,46,43,52,55,58,64],'90 dní':[32,36,44,42,51,57,62]};function chart(period='30 dní'){return `<div class="flex h-48 items-end gap-3 border-b border-line pt-6 [&_button]:relative [&_button]:min-h-2 [&_button]:flex-1 [&_button]:rounded-t-md [&_button]:bg-accent [&_button:hover]:brightness-125 [&_button_span]:pointer-events-none [&_button_span]:absolute [&_button_span]:-top-6 [&_button_span]:left-1/2 [&_button_span]:-translate-x-1/2 [&_button_span]:text-[10px] [&_button_span]:whitespace-nowrap [&_button_span]:text-ink [&_button_span]:opacity-0 [&_button:hover_span]:opacity-100 [&_button:focus_span]:opacity-100">${periods[period].map((v,i)=>`<button style="height:${v*1.3}%" aria-label="Období ${i+1}: průměr ${v}"><span>${v} bodů</span></button>`).join('')}</div><div class="flex justify-between text-[9px] text-zinc-500 mt-3"><span>ZAČÁTEK OBDOBÍ</span><span>DNES</span></div>`}function statistics(){return intro('TVŮJ VÝKON POD LUPOU','Každý hod<br><span class="text-accent">vypráví příběh.</span>','Interaktivní přehled modelových výsledků. Přepni období a prohlédni si vývoj.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><div class="flex gap-2 mb-6">${Object.keys(periods).map(n=>`<button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px] ${n==='30 dní'?'active':''}" data-period="${n}">${n}</button>`).join('')}</div><span class="mb-3 inline-block text-[9px] tracking-widest text-accent uppercase">UKÁZKOVÁ DATA</span><div class="grid grid-cols-2 gap-4 lg:grid-cols-4" id="kpis"></div><div class="grid md:grid-cols-2 gap-5 mt-5"><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><h3>Vývoj průměru</h3><div id="stats-chart">${chart()}</div></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><h3>Přesnost zásahů</h3>${heatmap()}<p class="text-xs mt-4">Světlá pole představují častější zásahy v této ukázce.</p></div></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 mt-5"><h3>Poslední zápasy</h3>${['DartBot / 3:1 / 61.2','Niko180 / 2:3 / 58.4','DoubleQueen / 3:0 / 65.1'].map(x=>`<div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px] !text-sm"><span>${x.split(' / ')[0]}</span><span>${x.split(' / ')[1]}</span><span>Ø ${x.split(' / ')[2]}</span></div>`).join('')}</div></section>`}
function appPage(){return intro('UKÁZKOVÝ ÚČET',`Ahoj, ${escapeHtml(profile.first)}.<br><span class="text-accent">Dnes míříš výš.</span>`,'Vítej v interaktivním demo dashboardu. Výsledky jsou modelové.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><nav class="mb-8 flex flex-wrap gap-3"><a class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px] active" href="${url("/app")}">Přehled</a><a class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" href="${url("/app/profile")}">Profil</a><a class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" href="${url("/app/settings")}">Nastavení</a></nav><div class="grid md:grid-cols-3 gap-5"><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 md:col-span-2 !bg-accent !text-black"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted !text-black/60">LEVEL 12 / TVOJE DALŠÍ VÝZVA</span><h2 class="my-6">Jedna hra.<br>Nová osobní výhra.</h2><p class="text-xs">Hry i trénink běží jen v aplikaci. Tady je přehled výsledků.</p></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><h3>${escapeHtml(profile.username)}</h3><div class="text-6xl text-accent my-5">⚑</div><p class="text-xs">640 / 1 000 XP</p><div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-2 [&_i]:block [&_i]:h-full [&_i]:bg-accent [&_i]:transition-all [&_i]:duration-300"><i style="width:64%"></i></div></div></div><div class="grid grid-cols-2 gap-4 lg:grid-cols-4 mt-5">${[['Průměr','58.4'],['Checkout','32 %'],['Výhry','64 %'],['Nejvyšší zavření','121']].map(([n,v])=>`<div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${n}</span><div class="mt-3 font-display text-4xl font-bold">${v}</div></div>`).join('')}</div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8 mt-5"><h3>Poslední zápasy</h3><div class="grid grid-cols-4 items-center gap-3 border-b border-line py-4 text-xs"><b>DartBot</b><span>3 : 1</span><span>Ø 61.2</span><span>Výhra</span></div><div class="grid grid-cols-4 items-center gap-3 border-b border-line py-4 text-xs"><b>Niko180</b><span>2 : 3</span><span>Ø 58.4</span><span>Prohra</span></div></div></section>`}
const field=(id,label,type='text',value='',attrs='')=>`<label for="${id}">${label}</label><input id="${id}" type="${type}" value="${escapeHtml(value)}" ${attrs}>`;const passwordField=(id,label)=>`<label for="${id}">${label}</label><div class="relative [&_input]:pr-16 [&_button]:absolute [&_button]:top-1/2 [&_button]:right-3 [&_button]:-translate-y-1/2 [&_button]:text-[10px] [&_button]:text-muted"><input id="${id}" type="password" minlength="12" maxlength="128" autocomplete="new-password" required><button type="button" data-password="${id}">Ukázat</button></div>`;const socials=()=>`<div class="grid grid-cols-2 gap-3"><button type="button" class="flex w-full items-center justify-center gap-3 rounded-xl border border-line bg-surface px-3 py-3 text-xs font-semibold text-ink hover:border-accent" data-social="Apple">● Apple</button><button type="button" class="flex w-full items-center justify-center gap-3 rounded-xl border border-line bg-surface px-3 py-3 text-xs font-semibold text-ink hover:border-accent" data-social="Facebook">f Facebook</button></div>`;function authShell(inner,register=false){return `<main class="mx-auto grid min-h-svh max-w-6xl items-center gap-10 px-6 py-7 lg:grid-cols-2"><aside data-auth class="relative hidden h-[min(760px,90svh)] flex-col overflow-hidden rounded-[32px] bg-[#161618] p-10 text-white lg:flex [&_h2]:relative [&_h2]:z-10 [&_h2]:text-5xl [&_h2]:leading-tight">${brand()}<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted mt-12">${register?'NOVÝ HRÁČ. NOVÝ PŘÍBĚH.':'TVŮJ DALŠÍ LEG ČEKÁ.'}</span><h2 class="mt-5">${register?'Tvůj odkaz.<br><span class="text-accent">Začíná tady.</span>':'Zpátky ve hře.<br><span class="text-accent">Ve svém rytmu.</span>'}</h2>${register?'<div class="mt-16 -rotate-12 text-center text-[150px] text-accent [filter:drop-shadow(14px_18px_0_#7a8000)]" aria-hidden="true">♜</div>':phone(0)}<p class="text-xs mt-auto">Dartiqo / Hraj. Trénuj. Soutěž.</p></aside><section class="mx-auto w-full max-w-[420px] py-4 [&_h1]:my-4 [&_h1]:text-4xl [&_h1]:leading-tight"><div class="flex justify-between items-center mb-5"><a href="${url("/")}" class="text-xs text-zinc-500">← Zpět na úvod</a><button class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink!" data-theme aria-label="Přepnout vzhled">◐</button></div>${inner}</section></main>`}
function login(){return authShell(`<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">VÍTEJ ZPÁTKY</span><h1>Zpátky do hry.</h1><p class="text-xs mb-6">Další dobrý hod začíná tady.</p>${socials()}<div class="text-center text-[10px] text-zinc-500 my-5">NEBO PŘES SVŮJ ÚČET</div><form id="login-form">${field('identity','E-mail nebo uživatelské jméno','text','','required autocomplete="username"')}${passwordField('login-password','Heslo')}<div class="flex items-center justify-between mt-4 text-[10px]"><label class="!m-0 flex gap-2"><input type="checkbox" id="remember"> Zapamatovat si mě</label><a class="text-accent" href="${url("/forgot-password")}">Zapomenuté heslo?</a></div><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] w-full mt-6" type="submit">Přihlásit se ↗</button><p id="auth-feedback" class="mt-2 text-[10px] text-muted" role="status"></p></form><p class="text-xs mt-5 text-center">Ještě nemáš účet? <a href="${url("/register")}" class="text-accent">Registrovat se</a></p>`)}
let regStep=0,reg={first:'',last:'',username:'',email:'',password:'',confirm:'',avatar:'🎯',zoom:1,x:0,y:0};function register(){return authShell('<div id="register-content"></div>',true)}function avatarMarkup(){return reg.photo?`<img src="${url(reg.photo)}" alt="Náhled profilové fotky" style="transform:translate(${reg.x}px,${reg.y}px) scale(${reg.zoom})">`:`<span>${reg.avatar}</span>`}function renderRegister(){const names=['Vyber si cestu','Jak ti máme říkat?','Tvoje hráčské jméno','Kam ti můžeme napsat?','Heslo, které drží.','Ukaž svou tvář.','Je to tvoje.'];$('#register-content').innerHTML=`<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${regStep?'KROK '+regStep+' / 6':'VÍTEJ V DARTIQO'}</span><h1>${names[regStep]}</h1><div class="mt-5 mb-6 flex gap-1 [&_i]:h-1 [&_i]:flex-1 [&_i]:rounded [&_i]:bg-surface-2 [&_i.done]:bg-accent">${Array.from({length:6},(_,i)=>`<i class="${i<regStep?'done':''}"></i>`).join('')}</div><form id="register-form" novalidate>${regStep===0?`${socials()}<button type="button" class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] w-full mt-5" id="email-register">Pokračovat e-mailem ↗</button><p class="text-xs text-center mt-5">Už máš účet? <a href="${url("/login")}" class="text-accent">Přihlásit se</a></p>`:regStep===1?field('first','Jméno','text',reg.first,'required autocomplete="given-name"')+field('last','Příjmení','text',reg.last,'required autocomplete="family-name"'):regStep===2?field('username','Uživatelské jméno','text',reg.username,'required minlength="3" maxlength="24" autocomplete="username"')+'<p class="mt-2 text-[10px] text-muted">3–24 znaků: písmena, čísla a podtržítko. Dostupnost ověříme po kliknutí na Pokračovat.</p><div id="username-alts" class="flex gap-2 mt-3"></div>':regStep===3?field('email','E-mail','email',reg.email,'required autocomplete="email"'):regStep===4?passwordField('password','Heslo')+passwordField('confirm','Potvrzení hesla')+'<div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-2 [&_i]:block [&_i]:h-full [&_i]:bg-accent [&_i]:transition-all [&_i]:duration-300"><i id="strength-bar" style="width:0"></i></div><p id="strength-text" class="mt-2 text-[10px] text-muted">Síla hesla</p><p id="password-length" class="mt-2 text-[10px] text-muted">○ 12 až 128 znaků</p><p id="password-match" class="mt-2 text-[10px] text-muted">○ Hesla se shodují</p>':regStep===5?`<div class="relative mx-auto size-32 touch-none overflow-hidden rounded-full bg-surface-2 [&_img]:pointer-events-none [&_img]:size-full [&_img]:object-cover [&_img]:select-none [&_span]:flex [&_span]:h-full [&_span]:items-center [&_span]:justify-center [&_span]:text-5xl" id="avatar-preview">${avatarMarkup()}</div><label class="flex w-full items-center justify-center gap-3 rounded-xl border border-line bg-surface px-3 py-3 text-xs font-semibold text-ink hover:border-accent mt-5 cursor-pointer" id="drop-zone">Nahrát nebo přetáhnout fotku<input id="avatar-upload" type="file" accept="image/*" class="hidden"></label><label for="avatar-zoom">Přiblížení · fotku posuň tažením</label><input type="range" id="avatar-zoom" min="1" max="2.5" step=".05" value="${reg.zoom}"><div class="flex justify-center gap-3 mt-5">${['🎯','⚡','♜','★'].map(a=>`<button type="button" class="flex size-9 items-center justify-center rounded-full border border-line bg-transparent text-ink home:border-white/15 home:text-[#eee] max-md:home:size-8 controls:border-line! controls:text-ink!" data-avatar="${a}">${a}</button>`).join('')}</div><button type="button" class="text-xs text-zinc-500 block mx-auto mt-4" id="skip-avatar">Přeskočit tento krok →</button>`:`<div class="rounded-3xl border border-line bg-surface p-6 md:p-8 !p-5"><div class="relative mx-auto size-32 touch-none overflow-hidden rounded-full bg-surface-2 [&_img]:pointer-events-none [&_img]:size-full [&_img]:object-cover [&_img]:select-none [&_span]:flex [&_span]:h-full [&_span]:items-center [&_span]:justify-center [&_span]:text-5xl !w-20 !h-20">${avatarMarkup()}</div><h3 class="mt-4 text-center">${escapeHtml(reg.first)} ${escapeHtml(reg.last)}</h3><p class="text-xs text-center">@${escapeHtml(reg.username)}<br>${escapeHtml(reg.email)}</p></div><label class="flex gap-3 items-start text-[11px]"><input type="checkbox" id="terms"> Souhlasím s ukázkovými podmínkami <button type="button" class="text-accent" data-legal="Podmínky">↗</button></label><label class="flex gap-3 items-start text-[11px]"><input type="checkbox" id="privacy"> Seznámil/a jsem se se zásadami soukromí <button type="button" class="text-accent" data-legal="Soukromí">↗</button></label><label class="flex gap-3 items-start text-[11px]"><input type="checkbox"> Chci novinky od Dartiqo (nepovinné)</label>`}<p id="register-status" class="mt-2 text-[10px] text-muted min-h-5" role="status"></p>${regStep?`<div class="flex gap-3 mt-5"><button type="button" class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" id="reg-back">←</button><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] flex-1" type="submit">${regStep===6?'Vytvořit účet':'Pokračovat'} ↗</button></div>`:''}</form><p class="mt-5 text-[10px] leading-relaxed text-muted">Účet vznikne až po potvrzení posledního kroku.</p>`;bindCommon($('#register-content'));if(regStep===0){$('#email-register').onclick=()=>{regStep=1;renderRegister()};return}$('#reg-back').onclick=()=>{saveRegFields();regStep--;renderRegister()};if(regStep===4){$('#password').value=reg.password;$('#confirm').value=reg.confirm}$('#register-form').oninput=()=>{saveRegFields();validateReg(false)};$('#register-form').onsubmit=async e=>{e.preventDefault();saveRegFields();if(!validateReg(true))return;if(regStep===2||regStep===3){const name=regStep===2?'username':'email',btn=$('#register-form button[type=submit]');btn.disabled=true;let r;try{r=await api('/register/availability?field='+name+'&value='+encodeURIComponent(reg[name]),null,'GET')}catch{r={ok:false,message:'Server je teď nedostupný. Zkus to za chvíli.'}}btn.disabled=false;if(!r.ok){regError(r.message||'Hodnotu se nepodařilo ověřit.');if(name==='username'&&r.status===200)showUsernameAlts();return}}if(regStep===6){finishRegistration();return}regStep++;renderRegister()};if(regStep===5)bindAvatar();validateReg(false)}
function saveRegFields(){['first','last','username','email','password','confirm'].forEach(k=>{if($('#'+k))reg[k]=$('#'+k).value})}function validateReg(show){let msg='',ok=true;if(regStep===1){ok=reg.first.trim().length>0&&reg.last.trim().length>0;msg=ok?'✓ Jméno je připravené.':'Vyplň jméno a příjmení.'}if(regStep===2){ok=/^[a-zA-Z0-9_]{3,24}$/.test(reg.username);msg=ok?'✓ Formát jména je v pořádku.':'Použij 3–24 písmen, číslic nebo podtržítek.';$('#username-alts').innerHTML=''}if(regStep===3){ok=/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(reg.email);msg=ok?'✓ Formát e-mailu je v pořádku.':'Zadej platný formát e-mailu.'}if(regStep===4){const len=reg.password.length>=12&&reg.password.length<=128,match=reg.password===reg.confirm&&reg.confirm.length>0;ok=len&&match;let strength=reg.password.length<12?0:Math.min(3,(reg.password.length>=16?1:0)+(/[^a-zA-Z0-9]/.test(reg.password)?1:0)+(/[0-9]/.test(reg.password)&&/[A-Z]/.test(reg.password)?1:0));$('#strength-bar').style.width=reg.password.length?((strength+1)*25)+'%':'0%';$('#strength-text').textContent=['Slabé','Přijatelné','Silné','Velmi silné'][strength];$('#password-length').textContent=(len?'✓':'○')+' 12 až 128 znaků';$('#password-length').className='mt-2 text-[10px] text-muted'+(len?'good':'');$('#password-match').textContent=(match?'✓':'○')+' Hesla se shodují';$('#password-match').className='mt-2 text-[10px] text-muted'+(match?'good':'');msg=ok?'✓ Heslo je připravené.':'Zkontroluj délku hesla a jeho potvrzení.'}if(regStep===6){ok=$('#terms').checked&&$('#privacy').checked;msg=ok?'✓ Vše je připravené.':'Pro pokračování potvrď oba povinné body.'}const status=$('#register-status');status.textContent=ok?msg:show?msg:'';status.className='mt-2 text-[10px] text-muted min-h-5'+(ok?'good':show?'error':'');return ok}
function bindAvatar(){const render=()=>$('#avatar-preview').innerHTML=avatarMarkup();function load(file){if(!file)return;if(!file.type.startsWith('image/')||file.size>5*1024*1024){toast('Vyber obrázek do 5 MB.');return}const reader=new FileReader();reader.onload=()=>{reg.photo=reader.result;reg.zoom=1;reg.x=0;reg.y=0;render()};reader.readAsDataURL(file)}$('#avatar-upload').onchange=e=>load(e.target.files[0]);const drop=$('#drop-zone');drop.ondragover=e=>{e.preventDefault();drop.classList.add('border-accent')};drop.ondragleave=()=>drop.classList.remove('border-accent');drop.ondrop=e=>{e.preventDefault();drop.classList.remove('border-accent');load(e.dataTransfer.files[0])};$('#avatar-zoom').oninput=e=>{reg.zoom=+e.target.value;const bound=64*(reg.zoom-1);reg.x=Math.max(-bound,Math.min(bound,reg.x));reg.y=Math.max(-bound,Math.min(bound,reg.y));render()};$$('[data-avatar]').forEach(b=>b.onclick=()=>{reg.photo=null;reg.avatar=b.dataset.avatar;render()});$('#skip-avatar').onclick=()=>{regStep=6;renderRegister()};let drag;const crop=$('#avatar-preview');crop.onpointerdown=e=>{if(!reg.photo)return;drag={x:e.clientX,y:e.clientY,ox:reg.x,oy:reg.y};crop.setPointerCapture(e.pointerId)};crop.onpointermove=e=>{if(!drag)return;const bound=64*(reg.zoom-1);reg.x=Math.max(-bound,Math.min(bound,drag.ox+e.clientX-drag.x));reg.y=Math.max(-bound,Math.min(bound,drag.oy+e.clientY-drag.y));render()};crop.onpointerup=()=>drag=null;crop.onpointercancel=()=>drag=null}
function regError(msg){const s=$('#register-status');if(!s)return;s.textContent=msg;s.className='mt-2 text-[10px] text-muted min-h-5 error'}function showUsernameAlts(){$('#username-alts').innerHTML=['180','_darts','26'].map(x=>`<button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" type="button" data-alt="${escapeHtml((reg.username+x).slice(0,24))}">${escapeHtml((reg.username+x).slice(0,24))}</button>`).join('');$$('[data-alt]').forEach(b=>b.onclick=()=>{$('#username').value=b.dataset.alt;saveRegFields();validateReg(false)})}function cropPhoto(){return new Promise(resolve=>{if(!reg.photo)return resolve('');const img=new Image();img.onload=()=>{const S=256,k=S/128,c=document.createElement('canvas');c.width=c.height=S;const ctx=c.getContext('2d'),scale=Math.max(S/img.width,S/img.height)*reg.zoom;ctx.fillStyle='#fff';ctx.fillRect(0,0,S,S);ctx.drawImage(img,(S-img.width*scale)/2+reg.x*k,(S-img.height*scale)/2+reg.y*k,img.width*scale,img.height*scale);resolve(c.toDataURL('image/jpeg',.85))};img.onerror=()=>resolve('');img.src=reg.photo})}async function finishRegistration(){const btn=$('#register-form button[type=submit]');btn.disabled=true;btn.textContent='Vytváříme účet…';let r;try{r=await api('/register',{first:reg.first,last:reg.last,username:reg.username,email:reg.email,password:reg.password,confirm:reg.confirm,terms:true,photo:await cropPhoto()})}catch{r={ok:false,message:'Server je teď nedostupný. Zkus to za chvíli.'}}if(!r.ok){const steps={first:1,last:1,username:2,email:3,password:4,photo:5,terms:6},first=Object.keys(r.errors||{}).sort((a,b)=>(steps[a]||9)-(steps[b]||9))[0];if(first&&steps[first]!==regStep){regStep=steps[first];renderRegister()}else{btn.disabled=false;btn.textContent='Vytvořit účet ↗'}regError(first?r.errors[first]:(r.message||'Registrace se nepovedla.'));if(first==='username')showUsernameAlts();return}profile={...profile,...r.user};try{sessionStorage.removeItem('dartiqo-demo-profile')}catch{}reg.password=reg.confirm='';$('#register-content').innerHTML=`<div class="text-center py-10 animate-reveal"><div class="text-accent text-8xl mb-7">✓</div><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">ÚČET VYTVOŘEN</span><h1>Vítej ve hře,<br>${escapeHtml(profile.first)}.</h1><p class="text-xs mb-7">Tvoje kariéra může začít.</p><a class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" href="${url("/app")}">Vstoupit do Dartiqo ↗</a></div>`}function saveProfile(){if(currentUser)return;try{sessionStorage.setItem('dartiqo-demo-profile',JSON.stringify(profile))}catch{}}
function photoSrc(p){if(!p)return'';return p.startsWith('data:')?p:url(p)}
function applyServerUser(u){if(!u)return;profile={...profile,...u};delete profile.pendingPhoto;paintPlayer();if(typeof paintAccountVisibility==='function')paintAccountVisibility(profile.visibility)}
async function cropProfilePhoto(dataUrl){return new Promise(resolve=>{if(!dataUrl)return resolve('');const img=new Image();img.onload=()=>{const S=256,c=document.createElement('canvas');c.width=c.height=S;const ctx=c.getContext('2d'),side=Math.min(img.width,img.height),sx=(img.width-side)/2,sy=(img.height-side)/2;ctx.fillStyle='#fff';ctx.fillRect(0,0,S,S);ctx.drawImage(img,sx,sy,side,side,0,0,S,S);resolve(c.toDataURL('image/jpeg',.85))};img.onerror=()=>resolve('');img.src=dataUrl})}
function recovery(reset){return authShell(`<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${reset?'NOVÝ ZAČÁTEK':'ZPÁTKY K ÚČTU'}</span><h1>${reset?'Nové heslo.':'Zapomenuté heslo?'}</h1><p class="text-xs mb-5">${reset?'Vytvoř nové heslo o délce 12 až 128 znaků.':'Zadej e-mail a prohlédni si ukázku obnovení.'}</p><form id="recovery-form">${reset?passwordField('reset-pass','Nové heslo')+passwordField('reset-confirm','Potvrzení hesla'):field('recovery-email','E-mail','email','','required')}<button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] w-full mt-6">${reset?'Změnit heslo':'Obnovit heslo'} ↗</button><p id="recovery-status" class="mt-2 text-[10px] text-muted" role="status"></p></form><a href="${url("/login")}" class="text-xs text-accent block mt-6">Zpět na přihlášení</a><p class="mt-5 text-[10px] leading-relaxed text-muted">Designové demo. Žádný e-mail se neposílá a heslo se ve skutečnosti nemění.</p>`)}
function settings(isProfile){return intro('DEMO ÚČET',isProfile?'Tvůj hráčský profil.':'Všechno podle tebe.','Změny zůstanou jen v této lokální ukázce.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24 max-w-3xl"><nav class="mb-8 flex flex-wrap gap-3"><a class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" href="${url("/app")}">Přehled</a><a class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" href="${url("/app/profile")}">Profil</a><a class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" href="${url("/app/settings")}">Nastavení</a></nav><form class="rounded-3xl border border-line bg-surface p-6 md:p-8" id="profile-form">${isProfile?`<div class="relative mx-auto size-32 touch-none overflow-hidden rounded-full bg-surface-2 [&_img]:pointer-events-none [&_img]:size-full [&_img]:object-cover [&_img]:select-none [&_span]:flex [&_span]:h-full [&_span]:items-center [&_span]:justify-center [&_span]:text-5xl" id="profile-avatar">${profile.photo?`<img src="${url(profile.photo)}" alt="Avatar">`:`<span>${profile.avatar}</span>`}</div><label class="flex w-full items-center justify-center gap-3 rounded-xl border border-line bg-surface px-3 py-3 text-xs font-semibold text-ink hover:border-accent mt-4 cursor-pointer">Změnit fotografii<input class="hidden" type="file" accept="image/*" id="profile-photo"></label>${field('profile-first','Jméno','text',profile.first,'required')}${field('profile-last','Příjmení','text',profile.last,'required')}${field('profile-user','Uživatelské jméno','text',profile.username,'required pattern="[a-zA-Z0-9_]{3,24}"')}`:`<h3>Vzhled a notifikace</h3><button type="button" data-theme class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-5">Přepnout světlý / tmavý režim ◐</button><label class="flex gap-3 items-center"><input type="checkbox" id="notify-demo" checked> Připomínky tréninku</label><label class="flex gap-3 items-center"><input type="checkbox" id="news-demo"> Novinky z Dartiqo</label><h3 class="mt-7">Propojené účty</h3><div class="grid gap-3 mt-4">${socials()}</div><a href="${url("/reset-password")}" class="text-xs text-accent block mt-6">Změnit heslo ↗</a>`}<button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-7" type="submit">Uložit demo změny ↗</button></form></section>`}
function other(){if(route==='/features')return intro('DARTIQO V KOSTCE','Všechno pro hru.<br><span class="text-accent">Nic navíc.</span>','Sedm oblastí jedné platformy. Proklikni si připravované funkce.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24 grid md:grid-cols-2 gap-4">${stories.map((s,i)=>`<a class="rounded-3xl border border-line bg-surface p-6 md:p-8" href="${url(s[3])}"><span class="text-accent text-3xl">0${i+1}</span><h3 class="mt-6">${s[0]} ↗</h3><p class="text-sm mt-3">${s[1]}</p></a>`).join('')}</section>`;if(route==='/leaderboards')return intro('RANKED / UKÁZKOVÝ ŽEBŘÍČEK','Další příčka<br><span class="text-accent">je na dosah.</span>','Prohlédni si modelové pořadí hráčů. Žádná data zde nejsou živá.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><div class="flex gap-3 mb-6"><button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px] active" data-ranking="rating">Podle ratingu</button><button class="rounded-full border border-line bg-transparent px-4 py-2 text-xs text-muted [&.active]:border-accent [&.active]:bg-accent [&.active]:text-zinc-900 controls:px-3 controls:py-[7px] controls:text-[10px]" data-ranking="average">Podle průměru</button></div><div class="rounded-3xl border border-line bg-surface p-6 md:p-8" id="rank-table"></div></section>`;if(route==='/tournaments')return intro('TURNAJOVÝ KALENDÁŘ','Velké momenty.<br><span class="text-accent">Malý začátek.</span>','Vyber si modelový turnaj a prohlédni si detail formátu.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24 grid md:grid-cols-3 gap-5">${['Páteční pohár','Dartiqo Open','Rookie Night'].map((n,i)=>`<article class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="rounded-full bg-surface-2 px-3 py-1.5 text-[9px] uppercase tracking-widest text-muted">UKÁZKA / ${16+i*4}. ŘÍJNA</span><div class="text-6xl text-accent my-8">♜</div><h3>${n}</h3><p class="text-sm mt-3">${16*(i+1)} hráčů · 501 · Double out</p><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-6" data-tournament="${n}">Detail turnaje ↗</button></article>`).join('')}</section>`;if(route==='/contact')return intro('KONTAKT','Dobrá hra začíná<br><span class="text-accent">rozhovorem.</span>','Máš nápad, co by v Dartiqo nemělo chybět? Vyzkoušej návrh kontaktního formuláře.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24 max-w-3xl"><form id="contact-form" class="rounded-3xl border border-line bg-surface p-6 md:p-8">${field('contact-name','Jméno','text','','required')}${field('contact-email','E-mail','email','','required')}<label for="message">Zpráva</label><textarea class="w-full rounded-xl p-4 border border-zinc-500/30 bg-transparent" id="message" rows="5" required></textarea><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-5">Zkontrolovat zprávu ↗</button><p class="mt-5 text-[10px] leading-relaxed text-muted">Formulář je demonstrační. Zpráva nebude odeslána.</p></form></section>`;return intro('O DARTIQO','Pro lidi,<br><span class="text-accent">kteří chtějí hrát.</span>','Dartiqo vzniká s jednoduchou myšlenkou: propojit samotnou hru, trénink a dlouhodobý posun do jednoho prostředí.')+`<section class="mx-auto w-full max-w-7xl px-6 md:px-12 pb-24"><div class="grid md:grid-cols-3 gap-5">${[['01','Hra je na prvním místě.','Přehledné skóre a soustředění na další hod.'],['02','Zlepšení má být vidět.','Statistiky mají pomoci vybrat další trénink.'],['03','Každý má svůj příběh.','Kariéra dává jednotlivým zápasům další souvislost.']].map(([n,h,p])=>`<article class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-accent text-5xl">${n}</span><h3 class="mt-7">${h}</h3><p class="text-sm mt-3">${p}</p></article>`).join('')}</div><details class="rounded-3xl border border-line bg-surface p-6 md:p-8 mt-5"><summary class="cursor-pointer font-bold">V jaké fázi je tento web?</summary><p class="text-sm mt-4">Jde o designový frontend. Přihlášení, online hráči, statistiky, AI analýzy a kariérní události jsou demonstrační. Propojení s reálnou aplikací je další krok.</p></details></section>`}
document.body.classList.toggle('is-home',route==='/');
const isAuth=['/login','/register','/forgot-password','/reset-password'].includes(route);let content=route==='/'?home():route==='/game-modes'?games():route.startsWith('/game-modes/')?modeDetail(route.split('/')[2]):route==='/training'?training():route==='/career'?career():route==='/online'?online():route==='/statistics'?statistics():route==='/login'?login():route==='/register'?register():route==='/forgot-password'?recovery(false):route==='/reset-password'?recovery(true):route==='/app'?appPage():route==='/app/profile'?settings(true):route==='/app/settings'?settings(false):other();if(!root.childElementCount)root.innerHTML=isAuth?content:nav()+`<main>${content}</main>`+footer();const appTitles={'/app':'Přehled','/app/statistics':'Statistiky','/app/games':'Moje hry','/app/career':'Kariéra','/app/friends':'Kamarádi','/app/profile':'Profil','/app/settings':'Nastavení','/app/live':'Živě'};const appTitle=appTitles[route]||(route.startsWith('/app/games/')?'Detail zápasu':null);if(appTitle||!route.startsWith('/app/'))document.title=(appTitle||(route==='/'?'Tvá hra. Tvůj odkaz.':(navItems.find(x=>x[1]===route)?.[0]||'Objev svou hru')))+' | Dartiqo';
function bindCommon(scope=document){$$('button[data-theme]',scope).forEach(b=>b.onclick=e=>{e.stopPropagation();if(document.documentElement.classList.contains('theme-switching'))return;const change=()=>{const theme=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=theme;try{localStorage.setItem('dartiqo-design-theme',theme)}catch{}};if(document.startViewTransition&&!reduced){const rect=b.getBoundingClientRect(),x=rect.left+rect.width/2,y=rect.top+rect.height/2,r=Math.hypot(Math.max(x,innerWidth-x),Math.max(y,innerHeight-y)),root=document.documentElement;root.style.setProperty('--theme-x',x+'px');root.style.setProperty('--theme-y',y+'px');root.style.setProperty('--theme-r',Math.ceil(r)+'px');root.classList.add('theme-switching');const transition=document.startViewTransition(change);transition.finished.finally(()=>root.classList.remove('theme-switching'))}else change()});$$('[data-password]',scope).forEach(b=>b.onclick=()=>{const input=$('#'+b.dataset.password);input.type=input.type==='password'?'text':'password';b.textContent=input.type==='password'?'Ukázat':'Skrýt'});$$('[data-social]',scope).forEach(b=>b.onclick=()=>modal('Přihlášení přes '+b.dataset.social,'Toto je designová ukázka. Propojení s '+b.dataset.social+' není aktivní. Můžeš pokračovat e-mailem nebo otevřít <a class="text-accent" href="'+url("/app")+'">demo dashboard</a>.'));$$('[data-demo]',scope).forEach(b=>b.onclick=()=>toast(b.dataset.demo));$$('[data-legal]',scope).forEach(b=>b.onclick=()=>modal(b.dataset.legal,'Toto jsou pouze ukázkové souhlasy pro návrh formuláře, nikoli skutečné smluvní podmínky. V produkční aplikaci zde bude příslušný dokument.'))}bindCommon();
if($('#menu-toggle'))$('#menu-toggle').onclick=()=>{const existing=$('#mobile-menu');if(existing){existing.remove();$('#menu-toggle').setAttribute('aria-expanded','false');return}const d=document.createElement('nav');d.id='mobile-menu';d.className='fixed inset-x-4 top-24 z-40 flex flex-col gap-5 rounded-2xl border border-line bg-surface p-6 text-ink [&_a]:text-sm [&_a]:hover:text-accent animate-reveal';d.innerHTML=navItems.map(([n,u])=>`<a href="${url(u)}">${n}</a>`).join('')+'<a href="'+url(currentUser?"/app":"/login")+'">'+(currentUser?'Můj účet':'Přihlásit se')+'</a><a class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" href="'+url("/register")+'">Registrovat se ↗</a>';document.body.append(d);$('#menu-toggle').setAttribute('aria-expanded','true')};addEventListener('scroll',()=>$('#site-nav')?.classList.toggle('scrolled',scrollY>40),{passive:true});
let screenIndex=0;function setScreen(i){screenIndex=(i+6)%6;$('#hero-screen').innerHTML=phoneUI(screenIndex);$$('[data-screen]').forEach(b=>{b.classList.toggle('active',+b.dataset.screen===screenIndex);b.setAttribute('aria-pressed',+b.dataset.screen===screenIndex)})}$$('[data-screen]').forEach(b=>b.onclick=()=>setScreen(+b.dataset.screen));$$('[data-slide]').forEach(b=>b.onclick=()=>setScreen(screenIndex+(+b.dataset.slide)));if($('#hero-product')){let x;$('#hero-product').addEventListener('touchstart',e=>x=e.touches[0].clientX,{passive:true});$('#hero-product').addEventListener('touchend',e=>{const dx=e.changedTouches[0].clientX-x;if(Math.abs(dx)>40)setScreen(screenIndex+(dx<0?1:-1))},{passive:true});if(!reduced){$('#hero-product').onpointermove=e=>{if(e.pointerType==='touch')return;const r=e.currentTarget.getBoundingClientRect();e.currentTarget.style.rotate=((e.clientX-r.left)/r.width-.5)*1.2+'deg'};$('#hero-product').onpointerleave=()=>$('#hero-product').style.rotate='0deg'}}
if($('#start-score')){const update=()=>{$('#config-preview').textContent=route.endsWith('/cricket')?'20 · 19':$('#start-score').value;$('#config-caption').textContent=$('#finish').value+' · '+$('#difficulty').value};['start-score','finish','difficulty'].forEach(id=>$('#'+id).onchange=update)}
function bindTraining(){$$('[data-training]').forEach(b=>b.onclick=()=>{const t=trainings.find(t=>t[0]===b.dataset.training);modal(t[0],escapeHtml(t[2])+'<br><br>Doporučená délka: 10–15 minut. Zapisuj jednotlivé zásahy a sleduj vlastní úspěšnost. Jde o náhled připravovaného tréninku.<br><a href="'+url("/#demo")+'" class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-5">Vyzkoušet checkout ↗</a>')})}bindTraining();$$('[data-training-filter]').forEach(b=>b.onclick=()=>{$$('[data-training-filter]').forEach(x=>x.classList.toggle('active',x===b));$('#training-list').innerHTML=trainingCards(b.dataset.trainingFilter);bindTraining()});if($('#coach-select'))$('#coach-select').onchange=e=>$('#coach-advice').textContent=e.target.value==='double'?'V ukázkových datech je D16 méně úspěšný než D20. Zkus deset minut cíleného tréninku D16.':'V ukázkových datech se výkon snižuje po deváté šipce. Zkus pět krátkých sérií na konzistenci a porovnej průměr.';
function setLevel(i){$$('[data-level]').forEach(b=>b.classList.toggle('active',+b.dataset.level===i));$('#career-detail').innerHTML=`<span class="mb-3 inline-block text-[9px] tracking-widest text-accent uppercase">KARIÉRNÍ MAPA · KONCEPT</span><h2 class="mt-3">${levels[i]}</h2><p class="text-sm mt-5">${['První klubový večer','Páteční pohár','Regionální kvalifikace','Národní mistrovství','Tour Challenge','World Finals'][i]}</p><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><span>Požadavek</span><b>Level ${i*10+1}</b></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><span>Odměna</span><b class="text-accent">${(i+1)*150} XP</b></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><span>Obtížnost</span><b>${i+1} / 6</b></div><div class="flex items-center justify-between border-b border-white/10 py-3 text-[10px] showcase:py-[17px] max-md:showcase:py-[11px]"><span>Stav v ukázce</span><b>${i<1?'Dokončeno':i===1?'Odemčeno':'Zamčeno'}</b></div><button class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-6" data-demo="Toto je náhled kariérního turnaje. Vstup do reálného turnaje není aktivní.">Prohlédnout turnaj ↗</button>`;bindCommon($('#career-detail'))}if($('#career-detail'))setLevel(1);$$('[data-level]').forEach(b=>b.onclick=()=>setLevel(+b.dataset.level));$$('[data-lobby]').forEach(b=>b.onclick=()=>{$$('[data-lobby]').forEach(x=>x.classList.toggle('active',x===b));$('#lobby').innerHTML=lobbyRows(b.dataset.lobby);bindCommon($('#lobby'))});if($('#matchmaking'))$('#matchmaking').onclick=()=>{const b=$('#matchmaking');b.disabled=true;b.textContent='Hledáme…';$('#match-state').textContent='Simulace hledání podobně silného hráče…';setTimeout(()=>{b.disabled=false;b.textContent='Zkusit znovu ↗';$('#match-state').textContent='Ukázkový soupeř nalezen: Niko180 · Ø 68.2. Žádný skutečný zápas nebyl vytvořen.'},1300)};
function useChartTheme(){if(typeof Chart==='undefined'||Chart.__dartiqo)return;Chart.__dartiqo=1;Chart.defaults.font.family=getComputedStyle(document.body).fontFamily;Chart.defaults.font.size=11;Chart.defaults.color='#a1a1aa';if(reduced)Chart.defaults.animation=false;const tip=Chart.defaults.plugins.tooltip;tip.backgroundColor='#09090b';tip.borderColor='rgba(255,255,255,.12)';tip.borderWidth=1;tip.titleColor='#e4e4e7';tip.bodyColor='#fafafa';tip.padding=10;tip.cornerRadius=12}
let publicAvgChart;
function paintPublicChart(period){const host=$('#stats-chart');if(!host)return;if(typeof Chart==='undefined'){host.innerHTML=chart(period);return}useChartTheme();host.innerHTML='<div class="relative" style="height:13rem"><canvas id="avg-bars" aria-label="Vývoj průměru v období"></canvas></div><div class="flex justify-between text-[9px] text-zinc-500 mt-3"><span>ZAČÁTEK OBDOBÍ</span><span>DNES</span></div>';const values=(periods[period]||[]).map(Number);const dark=document.documentElement.dataset.theme!=='light';const grid=dark?'rgba(255,255,255,.08)':'rgba(0,0,0,.08)';const ink=dark?'#71717a':'#52525b';publicAvgChart?.destroy();publicAvgChart=new Chart($('#avg-bars'),{type:'bar',data:{labels:values.map((_,i)=>String(i+1)),datasets:[{label:'Průměr',data:values,backgroundColor:'#faff00',hoverBackgroundColor:'#fff56a',borderRadius:8,borderSkipped:false,maxBarThickness:42}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{displayColors:false,callbacks:{label:c=>'Průměr '+c.parsed.y}}},scales:{x:{grid:{display:false},ticks:{color:ink,font:{size:10}},border:{display:false}},y:{beginAtZero:true,grid:{color:grid},ticks:{color:ink,font:{size:10}},border:{display:false}}}}})}
function setPeriod(n){if($('#stats-chart'))paintPublicChart(n);const v=n==='7 dní'?['60.2','67.4','35 %','31 %','4','121','68 %']:n==='90 dní'?['52.0','58.6','26 %','24 %','17','141','58 %']:['58.4','64.1','32 %','29 %','9','121','64 %'];if($('#kpis'))$('#kpis').innerHTML=['3 Dart Average','First 9 Average','Checkout','Double','180s','Highest Checkout','Win Rate'].map((x,i)=>`<div class="rounded-3xl border border-line bg-surface p-6 md:p-8"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">${x}</span><div class="mt-3 font-display text-4xl font-bold">${v[i]}</div></div>`).join('');$$('[data-period]').forEach(b=>b.classList.toggle('active',b.dataset.period===n))}
if($('#stats-chart')){setPeriod('30 dní');$$('[data-period]').forEach(b=>b.onclick=()=>setPeriod(b.dataset.period));new MutationObserver(()=>{const active=$$('[data-period]').find(b=>b.classList.contains('active'));paintPublicChart(active?.dataset.period||'30 dní')}).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']})}
if($('#login-form'))$('#login-form').onsubmit=async e=>{e.preventDefault();const b=$('#login-form button[type=submit]'),label=b.textContent,fb=$('#auth-feedback');if(!$('#identity').value.trim()||!$('#login-password').value){fb.textContent='Vyplň přihlašovací údaje.';return}b.disabled=true;b.textContent='Přihlašování…';fb.textContent='';try{const r=await api('/login',{identity:$('#identity').value,password:$('#login-password').value,remember:!!$('#remember')?.checked});if(r.ok){try{sessionStorage.removeItem('dartiqo-demo-profile')}catch{}location.href=url('/app');return}fb.textContent=r.message||'Přihlášení se nepovedlo.'}catch{fb.textContent='Server je teď nedostupný. Zkus to za chvíli.'}b.disabled=false;b.textContent=label};if(route==='/register')renderRegister();if($('#recovery-form'))$('#recovery-form').onsubmit=e=>{e.preventDefault();if(route==='/reset-password'&&$('#reset-pass').value!==$('#reset-confirm').value){$('#recovery-status').textContent='Hesla se neshodují.';return}$('#recovery-form').innerHTML=route==='/reset-password'?'<div class="text-5xl text-accent py-5">✓</div><h3>Ukázka změny dokončena.</h3><p class="text-xs mt-3">Žádné skutečné heslo se nezměnilo.</p>':'<div class="text-5xl text-accent py-5">↗</div><h3>Takto bude vypadat potvrzení.</h3><p class="text-xs mt-3">Žádný e-mail jsme neodeslali.</p><a href="'+url("/reset-password")+'" class="inline-flex items-center justify-center gap-5 rounded-full bg-accent px-6 py-3.5 text-xs font-bold text-black shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020] mt-5">Ukázka nového hesla ↗</a>'};
if($('#profile-form'))$('#profile-form').onsubmit=async e=>{e.preventDefault();if(route!=='/app/profile'){try{sessionStorage.setItem('dartiqo-demo-settings',JSON.stringify({notify:$('#notify-demo').checked,news:$('#news-demo').checked}))}catch{}toast('Demo změny jsou uložené pro tuto relaci.');return}const btn=$('#profile-form button[type=submit]'),status=$('#profile-status'),label=btn?.textContent;if(status){status.hidden=true;status.classList.add('hidden');status.textContent=''}const payload={first:$('#profile-first').value,last:$('#profile-last').value,username:$('#profile-user').value,email:($('#profile-email')?.value||profile.email||'').trim()};if(profile.pendingPhoto)payload.photo=await cropProfilePhoto(profile.pendingPhoto);if(!currentUser){Object.assign(profile,payload);if(payload.photo)profile.photo=payload.photo;delete profile.pendingPhoto;saveProfile();paintPlayer();toast('Demo změny jsou uložené pro tuto relaci.');return}if(btn){btn.disabled=true;btn.textContent='Ukládám…'}let r;try{r=await api('/app/profile',payload)}catch{r={ok:false,message:'Server je teď nedostupný. Zkus to za chvíli.'}}if(btn){btn.disabled=false;btn.textContent=label||'Uložit změny'}if(!r.ok){const msg=Object.values(r.errors||{})[0]||r.message||'Uložení se nepovedlo.';if(status){status.textContent=msg;status.hidden=false;status.classList.remove('hidden')}toast(msg);return}applyServerUser(r.user);toast('Profil je uložený. Změny jdou i do aplikace.')};if($('#notify-demo'))try{const v=JSON.parse(sessionStorage.getItem('dartiqo-demo-settings'));if(v){$('#notify-demo').checked=v.notify;$('#news-demo').checked=v.news}}catch{}if($('#profile-photo'))$('#profile-photo').onchange=e=>{const f=e.target.files[0];if(!f)return;if(!f.type.startsWith('image/')||f.size>5*1024*1024){toast('Vyber obrázek do 5 MB.');return}const fr=new FileReader();fr.onload=()=>{profile.pendingPhoto=fr.result;profile.photo=fr.result;paintPlayer();if(!currentUser){saveProfile();toast('Fotka je připravená v demu.')}else toast('Fotka je připravená. Ulož profil, ať se propsíše i do aplikace.')};fr.readAsDataURL(f)};
function ranking(type){const data=players.map((p,i)=>({name:p[0],average:p[1],rating:[1540,1670,1590,1430][i]})).sort((a,b)=>b[type]-a[type]);$('#rank-table').innerHTML='<div class="grid grid-cols-4 items-center gap-3 border-b border-line py-4 text-xs text-zinc-500"><span>POŘADÍ</span><span>HRÁČ</span><span>RATING</span><span>PRŮMĚR</span></div>'+data.map((p,i)=>`<div class="grid grid-cols-4 items-center gap-3 border-b border-line py-4 text-xs"><b class="text-accent">0${i+1}</b><b>${p.name}</b><span>${p.rating}</span><span>${p.average}</span></div>`).join('')}if($('#rank-table'))ranking('rating');$$('[data-ranking]').forEach(b=>b.onclick=()=>{ranking(b.dataset.ranking);$$('[data-ranking]').forEach(x=>x.classList.toggle('active',x===b))});$$('[data-tournament]').forEach(b=>b.onclick=()=>modal(b.dataset.tournament,'Formát: 501, double out, vyřazovací pavouk. Zápasy na tři vítězné legy.<br><br>Tento turnaj je pouze ukázkový. Registrace do skutečné soutěže není aktivní.'));if($('#contact-form'))$('#contact-form').onsubmit=e=>{e.preventDefault();toast('Formulář je vyplněný. Jde o demo, zpráva nebyla odeslána.')};
// Exact board geometry and three-dart checkout demo.
let demo={score:81,start:81,darts:0,done:false,busy:false},demoFrame;const demoTargets=[40,62,81,100,121,170],solutions={40:'D20',62:'T10 → D16',81:'T19 → D12',100:'T20 → D20',121:'T20 → T11 → D14',170:'T20 → T20 → BULL'};function freshChallenge(){cancelAnimationFrame(demoFrame);const choices=demoTargets.filter(n=>n!==demo.start),n=choices[Math.floor(Math.random()*choices.length)];demo={score:n,start:n,darts:0,done:false,busy:false};$('#score').textContent=n;$('#dart-count').textContent='0 / 3 šipky';$('#demo-message').textContent='Poslední šipka musí být double.';$$('[data-dart]').forEach(e=>e.remove())}function applyHit(n,dbl){const rest=demo.score-n;demo.darts++;if(rest<0||rest===1||(rest===0&&!dbl)){demo.done=true;$('#demo-message').textContent='Přehozeno. Zkus novou výzvu.'}else{const from=demo.score;demo.score=rest;cancelAnimationFrame(demoFrame);const start=performance.now();function tick(t){const p=reduced?1:Math.min((t-start)/450,1);$('#score').textContent=Math.round(from+(rest-from)*(1-(1-p)**3));if(p<1)demoFrame=requestAnimationFrame(tick)}demoFrame=requestAnimationFrame(tick);demo.done=rest===0||demo.darts===3;$('#demo-message').textContent=rest===0?'Zavřeno! Tohle byl tvůj moment.':demo.done?'Tři šipky jsou pryč. Dej si další pokus.':'Dobrý hod. Pokračuj.'}$('#dart-count').textContent=demo.darts+' / 3 šipky'}if($('#board')){const svg=$('#board'),nums=[20,1,18,4,13,6,10,15,2,17,3,19,7,16,8,11,14,9,12,5],xy=(r,a)=>[250+r*Math.cos(a*Math.PI/180),250+r*Math.sin(a*Math.PI/180)];let out='<circle cx="250" cy="250" r="246" fill="#181818" stroke="#555" stroke-width="3"/>';nums.forEach((n,i)=>{const a=-99+i*18,b=a+18;[[16,119,1],[119,132,3],[132,190,1],[190,204,2]].forEach(([r1,r2,m])=>{out+=`<path class="cursor-crosshair hover:brightness-125" role="button" tabindex="0" aria-label="${m===3?'Triple ':m===2?'Double ':''}${n}" data-hit="${n*m}" data-double="${m===2}" d="M${xy(r1,a)} L${xy(r2,a)} A${r2},${r2} 0 0 1 ${xy(r2,b)} L${xy(r1,b)} A${r1},${r1} 0 0 0 ${xy(r1,a)}Z" fill="${m===1?(i%2?'#e9dfc5':'#202020'):(i%2?'#16754c':'#ba3437')}" stroke="#a6a392" stroke-width=".8"/>`});const pos=xy(222,a+9);out+=`<text x="${pos[0]}" y="${pos[1]}" fill="#eee" text-anchor="middle" dominant-baseline="central" font-size="18" font-family="Arial">${n}</text>`});out+='<circle class="cursor-crosshair hover:brightness-125" role="button" tabindex="0" aria-label="Bull 25" data-hit="25" cx="250" cy="250" r="16" fill="#16754c"/><circle class="cursor-crosshair hover:brightness-125" role="button" tabindex="0" aria-label="Bull 50" data-hit="50" data-double="true" cx="250" cy="250" r="7" fill="#ba3437"/>';svg.innerHTML=out;$$('[data-hit]').forEach(el=>{function fire(e){if(demo.done||demo.busy)return;demo.busy=true;$('#new-challenge').disabled=true;const box=el.getBBox();let pos={x:box.x+box.width/2,y:box.y+box.height/2};if(e.type==='click'&&e.detail){const pt=svg.createSVGPoint();pt.x=e.clientX;pt.y=e.clientY;pos=pt.matrixTransform(svg.getScreenCTM().inverse())}const mark=document.createElementNS('http://www.w3.org/2000/svg','g');mark.setAttribute('transform',`translate(${pos.x} ${pos.y})`);mark.classList.add('pointer-events-none','animate-dart');mark.dataset.dart='';mark.innerHTML='<path d="M0 0 L23 -30" stroke="#ddd" stroke-width="2"/><path d="M12 -16 L29 -39" stroke="#777" stroke-width="5"/><path d="M27 -36 L42 -57" stroke="#ddd" stroke-width="2"/><path d="M37 -50 L39 -71 L57 -76 L57 -57 L42 -50Z" fill="#faff00" stroke="#747900"/><path d="M42 -55 L65 -61 L59 -42Z" fill="#bcc600"/>';svg.append(mark);setTimeout(()=>{applyHit(+el.dataset.hit,el.dataset.double==='true');demo.busy=false;$('#new-challenge').disabled=false},reduced?0:400)}el.onclick=fire;el.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();fire(e)}}});$('#new-challenge').onclick=freshChallenge;$('#checkout-hint').onclick=()=>$('#demo-message').textContent='Cesta z původního skóre '+demo.start+': '+solutions[demo.start];freshChallenge()}

// One frame-scheduled scroll update for the outer frame and pinned product story.
let storyIndex=0,scrollScheduled=false;
function renderStory(index){if(index===storyIndex)return;storyIndex=index;$('#story-screen').innerHTML=phoneUI(stories[index][2]);$('#story-copy-content').innerHTML=`<article class="min-h-[300px] animate-story max-md:min-h-[250px] [&_h3]:my-5 [&_h3]:text-[clamp(30px,4vw,58px)] [&_h3]:leading-[1.05] [&_h3]:tracking-[-.05em] [&_h3]:text-ink max-md:[&_h3]:text-[clamp(21px,5.5vw,31px)] [&_p]:mb-7 [&_p]:max-w-[350px] [&_p]:text-[15px] max-md:[&_p]:text-[11px] max-md:[&_p]:leading-[1.7]"><span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">0${index+1} / DARTIQO</span><h3>${stories[index][0]}</h3><p>${stories[index][1]}</p><a class="inline-flex items-center justify-center gap-5 rounded-full border border-line bg-transparent px-6 py-3.5 text-xs font-bold text-ink shadow-none transition-all duration-200 hover:-translate-y-[3px] hover:shadow-[0_8px_30px_#faff0020]" href="${url(stories[index][3])}">Prozkoumat ↗</a></article>`;$$('[data-story-jump]').forEach(b=>{const active=+b.dataset.storyJump===index;b.classList.toggle('active',active);b.setAttribute('aria-pressed',active)})}
function updateScrollComposition(){scrollScheduled=false;if(route!=='/')return;const base=innerWidth<768?12:32;const progress=Math.min(1,Math.max(0,scrollY/Math.max(360,innerHeight*.65)));document.body.style.setProperty('--frame-width',(base*(1-progress)).toFixed(2)+'px');const track=$('#story-track');if(track){const travel=Math.max(1,track.offsetHeight-$('#story-stage').offsetHeight);const p=Math.max(0,Math.min(1,(100-track.getBoundingClientRect().top)/travel));renderStory(Math.min(stories.length-1,Math.floor(p*stories.length)));$('#story-progress').style.width=(p*100)+'%'}}
function queueScrollComposition(){if(!scrollScheduled){scrollScheduled=true;requestAnimationFrame(updateScrollComposition)}}
addEventListener('scroll',queueScrollComposition,{passive:true});addEventListener('resize',queueScrollComposition);$$('[data-story-jump]').forEach(b=>b.onclick=()=>{const track=$('#story-track');const travel=Math.max(1,track.offsetHeight-$('#story-stage').offsetHeight);const index=+b.dataset.storyJump;scrollTo({top:scrollY+track.getBoundingClientRect().top-100+travel*(index+.25)/stories.length,behavior:reduced?'instant':'smooth'})});updateScrollComposition();

function paintPlayer(){
  const first=profile.first||'Alex';
  const full=((profile.first||'')+' '+(profile.last||'')).trim()||'Alex Novák';
  const letter=first.slice(0,1).toUpperCase();
  const src=photoSrc(profile.photo);
  $$('[data-player-first]').forEach(el=>{el.textContent=first});
  $$('[data-player-full]').forEach(el=>{el.textContent=full});
  $$('[data-player-user]').forEach(el=>{el.textContent='@'+profile.username});
  $$('[data-player-avatar]').forEach(el=>{
    el.replaceChildren();
    if(src){const img=document.createElement('img');img.src=src;img.alt='';el.append(img)}
    else el.textContent=letter;
  });
  const crop=$('#profile-avatar');
  if(crop){
    crop.replaceChildren();
    if(src){const img=document.createElement('img');img.src=src;img.alt='Profilová fotka';crop.append(img)}
    else{const span=document.createElement('span');span.textContent=letter;crop.append(span)}
  }
  if($('#profile-first'))$('#profile-first').value=profile.first||'';
  if($('#profile-last'))$('#profile-last').value=profile.last||'';
  if($('#profile-user'))$('#profile-user').value=profile.username||'';
  if($('#profile-email'))$('#profile-email').value=profile.email||'';
}
paintPlayer();
(function watchProfile(){
  const host=$('#profile-sync');
  if(!currentUser||!host?.dataset.stream||typeof EventSource==='undefined')return;
  let es,last=String(profile.profileRevision||'');
  const connect=()=>{
    es=new EventSource(host.dataset.stream,{withCredentials:true});
    es.onmessage=e=>{
      try{
        const data=JSON.parse(e.data);
        if(!data.user)return;
        const rev=String(data.user.profileRevision||'');
        if(rev&&rev===last)return;
        last=rev;
        applyServerUser(data.user);
      }catch{}
    };
    es.onerror=()=>{es.close();setTimeout(connect,2000)};
  };
  connect();
})();
$$('[data-logout]').forEach(b=>b.onclick=async()=>{b.disabled=true;try{await api('/logout')}catch{}try{sessionStorage.removeItem('dartiqo-demo-profile')}catch{}location.href=url('/')});

function openSheet(id){const d=document.getElementById(id);if(d&&typeof d.showModal==='function'&&!d.open)d.showModal()}
function closeSheet(node){node?.closest('dialog')?.close()}
$$('[data-sheet]').forEach(b=>b.addEventListener('click',e=>{if(b.dataset.nested){e.preventDefault();closeSheet(b)}openSheet(b.dataset.sheet)}));
$$('[data-sheet-close]').forEach(b=>b.onclick=()=>closeSheet(b));
$$('[data-delete-match]').forEach(b=>b.onclick=async()=>{const err=$('[data-delete-error]',b.closest('dialog'));b.disabled=true;b.textContent='Mažu…';const res=await api(b.dataset.deleteMatch,{}).catch(()=>({status:0}));if(res.ok){location.href=url('/app/games');return}b.disabled=false;b.textContent='Smazat';err.textContent=res.message||'Smazání se nepovedlo. Zkus to znovu.';err.hidden=false;err.classList.remove('hidden')});
$$('dialog').forEach(d=>d.addEventListener('click',e=>{if(e.target===d)d.close()}));

if(route==='/app'&&(location.hash==='#stats'||location.hash==='#statistics'))location.replace(url('/app/statistics'));
if(route==='/app'&&location.hash==='#games')location.replace(url('/app/games'));

const dashNode=$('#dash-data');
if(dashNode){
  const dash=JSON.parse(dashNode.textContent);
  useChartTheme();
  const minutes=m=>{const h=Math.floor(m/60),min=m%60;return h?h+' h '+String(min).padStart(2,'0')+' min':min+' min'};
  let period=dash.default,result='all',aimPick=null,heatZoom=1,currentBoard=null,trendKind='bar';
  const charts={};
  const mountChart=(key,node,config)=>{if(!node||typeof Chart==='undefined')return;charts[key]?.destroy();charts[key]=new Chart(node,config)};
  const dayNames=['Ne','Po','Út','St','Čt','Pá','So'];
  const trendLabels=n=>Array.from({length:n},(_,i)=>{const d=new Date();d.setDate(d.getDate()-(n-1-i));if(n===1)return 'Dnes';if(n<=7)return dayNames[d.getDay()];return d.getDate()+'. '+(d.getMonth()+1)+'.'});
  let trendList=[];
  const clearTrend=host=>{host?.querySelector('.trend-svg')?.remove();host?.querySelector('.trend-tip')?.remove();};
  const paintChart=values=>{
    const canvas=$('#stat-chart');if(!canvas)return;
    const host=canvas.parentElement;
    const list=(values||[]).map(v=>v==null||Number.isNaN(Number(v))?null:Number(v));
    trendList=list;
    if(!list.some(v=>v!==null)){charts.trend?.destroy();charts.trend=null;clearTrend(host);canvas.hidden=false;canvas.removeAttribute('aria-hidden');return}
    const labels=trendLabels(list.length);
    const avg=v=>'Průměr '+String(v).replace('.',',');
    const dark=document.documentElement.dataset.theme!=='light';
    const yBase={grid:{color:dark?'rgba(255,255,255,.06)':'rgba(0,0,0,.06)'},ticks:{color:dark?'#71717a':'#52525b',font:{size:10},maxTicksLimit:5},border:{display:false}};
    const scales={x:{grid:{display:false},ticks:{color:dark?'#71717a':'#52525b',font:{size:10},maxRotation:0,autoSkip:true,maxTicksLimit:list.length>10?8:list.length},border:{display:false}},y:{...yBase,beginAtZero:true,grace:'8%'}};
    const tooltip={displayColors:false,callbacks:{label:c=>c.parsed.y==null?'Bez hry':avg(c.parsed.y)}};
    if(trendKind==='bar'){
      clearTrend(host);
      canvas.hidden=false;
      canvas.removeAttribute('aria-hidden');
      mountChart('trend',canvas,{type:'bar',data:{labels,datasets:[{data:list,backgroundColor:list.map((_,i)=>i===list.length-1?'#4ade80':'rgba(74,222,128,.38)'),hoverBackgroundColor:'#86efac',borderRadius:list.length>20?4:8,borderSkipped:false,maxBarThickness:42}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip},scales}});
      return;
    }
    charts.trend?.destroy();charts.trend=null;
    canvas.hidden=true;
    canvas.setAttribute('aria-hidden','true');
    drawTrend(true);
  };
  const drawTrend=animate=>{
    const canvas=$('#stat-chart');if(!canvas)return;
    const host=canvas.parentElement;
    const list=trendList;
    const w=host.clientWidth,h=host.clientHeight;
    if(w<2||h<2||!list.some(v=>v!==null))return;
    host._trendW=w;host._trendH=h;
    const labels=trendLabels(list.length);
    const dark=document.documentElement.dataset.theme!=='light';
    const stroke=dark?'#4ade80':'#059669';
    const paper=dark?'#18181b':'#ffffff';
    const ink=dark?'#71717a':'#52525b';
    const grid=dark?'rgba(255,255,255,.08)':'rgba(0,0,0,.08)';
    const area=trendKind==='area';
    const played=[];
    list.forEach((v,i)=>{if(v!==null)played.push(i)});
    const lo=Math.min(...played.map(i=>list[i]));
    const hi=Math.max(...played.map(i=>list[i]));
    const padY=Math.max(12,(hi-lo)*0.8);
    let yMin=area?0:Math.max(0,Math.floor((lo-padY)/10)*10);
    let yMax=Math.ceil((Math.max(hi,lo)+padY)/10)*10;
    if(hi<=180&&yMax>180)yMax=180;
    if(yMax-yMin<40)yMax=yMin+40;
    if(yMax<=hi)yMax=hi+8;
    const first=played[0],last=played[played.length-1],span=Math.max(1,last-first);
    const padL=36,padR=16,padT=28,padB=26;
    const plotW=Math.max(1,w-padL-padR);
    const base=h-padB;
    const yOf=v=>padT+(1-(v-yMin)/(yMax-yMin))*(base-padT);
    const xOf=i=>padL+((i-first)/span)*plotW;
    const rnd=n=>Math.round(n*10)/10;
    const fmt=v=>String(Math.round(v*10)/10).replace('.',',');
    const avg=v=>'Průměr '+fmt(v);
    const font=getComputedStyle(document.body).fontFamily||'sans-serif';
    const tangents=run=>{
      const n=run.length,m=new Array(Math.max(0,n-1)),t=new Array(n);
      if(n<2)return t.fill(0);
      for(let i=0;i<n-1;i++){const dx=run[i+1].x-run[i].x;m[i]=dx? (run[i+1].y-run[i].y)/dx : 0}
      t[0]=m[0];t[n-1]=m[n-2];
      for(let i=1;i<n-1;i++)t[i]=m[i-1]*m[i]<=0?0:(m[i-1]+m[i])/2;
      for(let i=0;i<n-1;i++){
        if(Math.abs(m[i])<1e-6){t[i]=0;t[i+1]=0;continue}
        const a=t[i]/m[i],b=t[i+1]/m[i],s=a*a+b*b;
        if(s>9){const tau=3/Math.sqrt(s);t[i]=tau*a*m[i];t[i+1]=tau*b*m[i]}
      }
      return t;
    };
    const curve=run=>{
      if(run.length<2)return '';
      const t=tangents(run);
      let d='';
      for(let i=0;i<run.length-1;i++){
        const dx=(run[i+1].x-run[i].x)/3;
        d+=` C ${rnd(run[i].x+dx)} ${rnd(run[i].y+t[i]*dx)} ${rnd(run[i+1].x-dx)} ${rnd(run[i+1].y-t[i+1]*dx)} ${rnd(run[i+1].x)} ${rnd(run[i+1].y)}`;
      }
      return d;
    };
    const pts=played.map(i=>({i,x:xOf(i),y:yOf(list[i]),v:list[i]}));
    const runs=[];
    let run=[pts[0]];
    for(let k=1;k<pts.length;k++){
      if(pts[k].i===pts[k-1].i+1)run.push(pts[k]);
      else{runs.push(run);run=[pts[k]]}
    }
    runs.push(run);
    const solids=[],dashes=[];
    let fillD='';
    if(pts.length===1){
      const p=pts[0];
      const x1=padL,x2=w-padR;
      solids.push(`M ${rnd(x1)} ${rnd(p.y)} L ${rnd(x2)} ${rnd(p.y)}`);
      if(area)fillD=`M ${rnd(x1)} ${rnd(p.y)} L ${rnd(x2)} ${rnd(p.y)} L ${rnd(x2)} ${rnd(base)} L ${rnd(x1)} ${rnd(base)} Z`;
      p.x=(x1+x2)/2;
    }else{
      fillD=`M ${rnd(pts[0].x)} ${rnd(pts[0].y)}`;
      runs.forEach((part,r)=>{
        if(r>0){
          const prev=runs[r-1][runs[r-1].length-1];
          dashes.push(`M ${rnd(prev.x)} ${rnd(prev.y)} L ${rnd(part[0].x)} ${rnd(part[0].y)}`);
          fillD+=` L ${rnd(part[0].x)} ${rnd(part[0].y)}`;
        }
        if(part.length>1){
          solids.push(`M ${rnd(part[0].x)} ${rnd(part[0].y)}`+curve(part));
          fillD+=curve(part);
        }
      });
      if(area)fillD+=` L ${rnd(pts[pts.length-1].x)} ${rnd(base)} L ${rnd(pts[0].x)} ${rnd(base)} Z`;
    }
    const step=yMax-yMin<=40?10:yMax-yMin<=80?20:yMax-yMin<=160?40:50;
    const ticks=[];
    for(let v=Math.ceil(yMin/step)*step;v<=yMax+1e-6;v+=step)ticks.push(v);
    const marks=[];
    const want=span+1>8?6:span+1;
    const jump=Math.max(1,Math.round(span/Math.max(1,want-1)));
    for(let i=first;i<=last;i+=jump)marks.push(i);
    if(marks[marks.length-1]!==last)marks.push(last);
    const showDots=pts.length<=40;
    const dots=pts.filter((p,i)=>showDots||i===0||i===pts.length-1);
    const label=pts[pts.length-1];
    const captions=[];
    pts.forEach(p=>{const prev=captions[captions.length-1];if(!prev||p.x-prev.x>64)captions.push(p)});
    if(captions[captions.length-1]!==label){if(label.x-captions[captions.length-1].x<64)captions.pop();captions.push(label)}
    let svg=host.querySelector('.trend-svg');
    if(!svg){
      svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
      svg.setAttribute('class','trend-svg absolute inset-0 h-full w-full');
      host.appendChild(svg);
    }
    svg.setAttribute('viewBox',`0 0 ${w} ${h}`);
    svg.setAttribute('role','img');
    svg.setAttribute('aria-label','Denní průměr na 3 šipky');
    svg.style.cursor='crosshair';
    svg.style.fontFamily=font;
    const path=(d,extra)=>d?`<path d="${d}" fill="none" stroke="${stroke}" ${extra}/>`:'';
    svg.innerHTML=`<defs><linearGradient id="trend-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${stroke}" stop-opacity=".4"/><stop offset="1" stop-color="${stroke}" stop-opacity="0"/></linearGradient></defs>`
      +ticks.map(v=>{const y=rnd(yOf(v));return `<line x1="${padL}" x2="${w-padR}" y1="${y}" y2="${y}" stroke="${grid}" stroke-width="1"/><text x="${padL-8}" y="${y}" fill="${ink}" font-size="10" text-anchor="end" dominant-baseline="middle">${v}</text>`}).join('')
      +marks.map(i=>{const x=rnd(pts.length===1?(padL+w-padR)/2:xOf(i));const anchor=pts.length===1?'middle':i===first?'start':i===last?'end':'middle';return `<text x="${x}" y="${h-8}" fill="${ink}" font-size="10" text-anchor="${anchor}">${escapeHtml(labels[i])}</text>`}).join('')
      +(area&&fillD?`<path d="${fillD}" fill="url(#trend-fill)"/>`:'')
      +solids.map(d=>path(d,'stroke-width="7" stroke-opacity=".16" stroke-linecap="round" stroke-linejoin="round"')+path(d,'stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"')).join('')
      +dashes.map(d=>path(d,'stroke-width="2" stroke-dasharray="4 5" stroke-linecap="round" stroke-opacity=".7"')).join('')
      +dots.map(p=>{const lastDot=p===label;return `<circle cx="${rnd(p.x)}" cy="${rnd(p.y)}" r="${lastDot?5:3.5}" fill="${lastDot?stroke:paper}" stroke="${stroke}" stroke-width="2"/>`}).join('')
      +captions.map(p=>{const anchor=p.x>w-48?'end':p.x<48?'start':'middle';return `<text x="${rnd(p.x)}" y="${rnd(Math.max(13,p.y-12))}" fill="${stroke}" font-size="11" font-weight="600" text-anchor="${anchor}">${fmt(p.v)}</text>`}).join('')
      +`<line data-guide x1="0" x2="0" y1="${padT}" y2="${base}" stroke="${stroke}" stroke-opacity=".35" stroke-width="1" opacity="0"/><circle data-hover r="6" fill="none" stroke="${stroke}" stroke-width="2" opacity="0"/>`;
    svg.classList.remove('chart-reveal');
    if(animate&&!reduced){void svg.offsetWidth;svg.classList.add('chart-reveal')}
    let tip=host.querySelector('.trend-tip');
    if(!tip){tip=document.createElement('div');tip.className='trend-tip pointer-events-none absolute z-10 rounded-xl px-2.5 py-1.5 text-[11px] leading-snug shadow-xl';tip.style.display='none';host.appendChild(tip)}
    tip.style.background=dark?'#09090b':'#ffffff';
    tip.style.color=dark?'#fafafa':'#18181b';
    tip.style.border=dark?'1px solid rgba(255,255,255,.12)':'1px solid rgba(0,0,0,.08)';
    tip.style.display='none';
    const guide=svg.querySelector('[data-guide]');
    const hover=svg.querySelector('[data-hover]');
    const hide=()=>{tip.style.display='none';guide.setAttribute('opacity','0');hover.setAttribute('opacity','0')};
    svg.onpointermove=e=>{
      const box=svg.getBoundingClientRect();
      const x=(e.clientX-box.left)*(w/box.width);
      const ratio=Math.max(0,Math.min(1,(x-padL)/plotW));
      const idx=pts.length===1?first:Math.max(first,Math.min(last,Math.round(first+ratio*span)));
      const px=pts.length===1?pts[0].x:xOf(idx);
      const value=list[idx];
      guide.setAttribute('x1',rnd(px));guide.setAttribute('x2',rnd(px));guide.setAttribute('opacity','1');
      if(value===null){hover.setAttribute('opacity','0')}
      else{hover.setAttribute('cx',rnd(px));hover.setAttribute('cy',rnd(yOf(value)));hover.setAttribute('opacity','1')}
      tip.innerHTML=`<span style="display:block;color:${ink};font-size:10px">${escapeHtml(labels[idx])}</span><b>${value===null?'Bez hry':avg(value)}</b>`;
      tip.style.display='block';
      const tw=tip.offsetWidth,th=tip.offsetHeight;
      const y=value===null?base:yOf(value);
      let left=px-tw/2;left=Math.max(4,Math.min(w-tw-4,left));
      let top=y-th-10;if(top<4)top=Math.min(h-th-4,y+12);
      tip.style.left=left+'px';tip.style.top=top+'px';
    };
    svg.onpointerleave=hide;
  };
  const trendHost=$('#stat-chart')?.parentElement;
  if(trendHost&&!trendHost._trendWatch){
    trendHost._trendWatch=new ResizeObserver(()=>{
      if(trendKind==='bar')return;
      const w=trendHost.clientWidth,h=trendHost.clientHeight;
      if(w<2||h<2||(w===trendHost._trendW&&h===trendHost._trendH))return;
      drawTrend(false);
    });
    trendHost._trendWatch.observe(trendHost);
  }
  const paintBands=bands=>{
    const rows=bands||[],total=rows.reduce((s,b)=>s+(+b[1]||0),0)||1;
    if($('#score-total'))$('#score-total').textContent=total+' kol';
    if($('#score-grid'))$('#score-grid').innerHTML=rows.map(b=>`<div class="tile px-2 py-2 text-center"><strong class="num block text-lg">${b[1]}</strong><span class="mt-0.5 inline-flex items-center gap-1 text-[10px] text-zinc-400"><i class="inline-block size-1.5 rounded-full" style="background:${b[2]}"></i>${escapeHtml(b[0])}</span></div>`).join('');
    mountChart('score',$('#score-chart'),{type:'bar',data:{labels:rows.map(b=>b[0]),datasets:[{data:rows.map(b=>+b[1]||0),backgroundColor:rows.map(b=>b[2]),borderRadius:6,borderSkipped:false,barThickness:14}]},options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{displayColors:false,callbacks:{label:c=>{const n=+c.raw||0;return n+' kol · '+Math.round(n/total*100)+' %'}}}},scales:{x:{beginAtZero:true,grid:{color:'rgba(255,255,255,.06)'},ticks:{color:'#71717a',font:{size:10},precision:0},border:{display:false}},y:{grid:{display:false},ticks:{color:'#e4e4e7',font:{size:11}},border:{display:false}}}}});
  };
  const paintFocus=p=>{
    const c=p.closing||{rate:0,hits:0,attempts:0,best:['—',0,1],worst:['—',0,1],doubles:[],ranges:[],count:0,highest:'—',average:'—'};
    const w=p.wins||{rate:0,won:0,played:0,form:[]};
    if($('#co-rate'))$('#co-rate').textContent=c.rate+' %';
    if($('#co-ratio'))$('#co-ratio').textContent=c.hits+' / '+c.attempts;
    if($('#co-bar'))$('#co-bar').style.width=c.rate+'%';
    const extreme=(title,row,kind)=>{
      const rate=row[2]?Math.round(row[1]/row[2]*100):0;
      const box=kind==='best'?'bg-emerald-400/[.07] ring-emerald-400/25':'bg-rose-400/[.07] ring-rose-400/25';
      const ink=kind==='best'?'text-emerald-300':'text-rose-300';
      return `<div class="rounded-2xl p-4 ring-1 ring-inset ${box}"><span class="text-[10px] font-semibold uppercase tracking-widest ${ink}">${title}</span><div class="mt-1 flex items-end justify-between gap-2"><strong class="num text-2xl">${escapeHtml(row[0])}</strong><b class="num ${ink}">${rate} %</b></div><small class="text-xs text-zinc-500">${row[1]} z ${row[2]} pokusů</small></div>`;
    };
    if($('#co-extremes'))$('#co-extremes').innerHTML=extreme('Nejlepší double',c.best,'best')+extreme('Nejslabší double',c.worst,'worst');
    const doubles=c.doubles||[];
    if($('#co-list'))$('#co-list').innerHTML=doubles.map(r=>{
      const rate=r[2]?Math.round(r[1]/r[2]*100):0;
      const [fill,ink]=r[0]===c.best[0]?['#4ade80','text-emerald-300']:r[0]===c.worst[0]?['#fb7185','text-rose-300']:['#faff00','text-zinc-100'];
      return `<div class="tile flex items-center gap-3 px-3 py-2"><strong class="num w-9 shrink-0 text-sm">${escapeHtml(r[0])}</strong><div class="meter flex-1"><i style="width:${rate}%;background:${fill}"></i></div><small class="num w-11 shrink-0 text-right text-[11px] text-zinc-500">${r[1]}/${r[2]}</small><b class="num w-12 shrink-0 text-right text-sm whitespace-nowrap ${ink}">${rate} %</b></div>`;
    }).join('');
    if($('#co-ranges'))$('#co-ranges').innerHTML=(c.ranges||[]).map(r=>`<div class="tile px-2 py-2 text-center"><strong class="num block text-lg">${r[1]}</strong><span class="mt-0.5 block text-[10px] text-zinc-400">${escapeHtml(r[0])}</span></div>`).join('');
    if($('#co-meta'))$('#co-meta').textContent=`${c.count} zavření · nejvyšší ${c.highest} · Ø ${c.average}`;
    if($('#co-total'))$('#co-total').textContent=c.attempts+' pokusů';
    if($('#win-rate'))$('#win-rate').textContent=w.rate+' %';
    if($('#win-ratio'))$('#win-ratio').textContent=`${w.won} z ${w.played} zápasů`;
    if($('#win-bar'))$('#win-bar').style.width=w.rate+'%';
    if($('#win-won'))$('#win-won').textContent=w.won;
    if($('#win-lost'))$('#win-lost').textContent=Math.max(0,w.played-w.won);
    if($('#win-played'))$('#win-played').textContent=w.played;
    if($('#hero-win'))$('#hero-win').textContent=w.rate+' %';
    if($('#hero-co'))$('#hero-co').textContent=c.rate+' %';
    if($('#hero-played'))$('#hero-played').textContent=w.played;
    if($('#win-form'))$('#win-form').innerHTML=(w.form||[]).map(on=>`<i class="grid size-8 place-items-center rounded-lg text-[11px] font-bold not-italic ${on?'bg-emerald-400/90 text-black':'bg-white/[.06] text-zinc-500'}">${on?'V':'P'}</i>`).join('');
  };
  const paintShares=(board,misses)=>DartBoard.paintShares($('#map-shares'),$('#map-fields'),board,misses);
  const paintAim=board=>{aimPick=DartBoard.paintAim({chart:$('#aim-chart'),detail:$('#aim-detail'),min:$('#aim-min'),max:$('#aim-max'),bull:$('#aim-bull')},board,aimPick)};
  const paintHeat=(board,seedKey,misses)=>DartBoard.paintHeat($('#heat-board'),board,seedKey,$('#heat-stats'),misses);
  const paintPeriod=name=>{
    period=name;
    const p=dash.periods[name];
    if(!p)return;
    $('#stat-average').textContent=p.average;
    $('#stat-delta').textContent=p.delta;
    $('#stat-delta-note').textContent=p.deltaNote;
    paintChart(p.chart);
    paintFocus(p);
    paintBands(p.bands);
    $('#kpi-grid').innerHTML=p.kpis.map(([label,value,detail])=>`<article class="panel p-4! sm:p-5!"><span class="eyebrow tracking-[.12em]">${escapeHtml(label)}</span><strong class="num mt-3 block text-3xl leading-none">${escapeHtml(value)}</strong><small class="mt-2 block text-xs text-zinc-500">${escapeHtml(detail)}</small></article>`).join('');
    currentBoard=p.board||null;
    aimPick=null;
    if(currentBoard){paintAim(currentBoard);paintHeat(currentBoard,name,p.misses||0);paintShares(currentBoard,p.misses||0)}
    const timeSum=p.time.reduce((s,t)=>s+t[1],0);
    const share=m=>timeSum?Math.round(m/timeSum*100):0;
    const timeTop=p.time.reduce((top,t)=>!top||t[1]>top[1]?t:top,null);
    $('#time-total').textContent=minutes(timeSum);
    $('#time-daily').textContent=minutes(Math.round(timeSum/Math.max(1,(p.chart||[]).length)));
    mountChart('time',$('#time-chart'),{type:'doughnut',data:{labels:p.time.map(t=>t[0]),datasets:[{data:p.time.map(t=>t[1]),backgroundColor:p.time.map(t=>t[2]),borderWidth:0,spacing:4,borderRadius:8,hoverOffset:6}]},options:{responsive:true,maintainAspectRatio:false,cutout:'76%',layout:{padding:6},plugins:{legend:{display:false},tooltip:{displayColors:false,callbacks:{label:c=>c.label+' · '+minutes(+c.raw||0)+' · '+share(+c.raw||0)+' %'}}}}});
    $('#time-legend').innerHTML=p.time.map(t=>`<div class="tile px-4 py-3"><div class="flex items-center justify-between gap-3 text-sm"><span class="flex items-center gap-2.5 text-zinc-300"><i class="size-2.5 rounded-full" style="background:${t[2]}"></i>${escapeHtml(t[0])}</span><span class="flex items-baseline gap-3"><b class="num text-white">${minutes(t[1])}</b><small class="num w-9 text-right text-xs text-zinc-500">${share(t[1])} %</small></span></div><div class="meter mt-2.5"><i style="width:${share(t[1])}%;background:${t[2]}"></i></div></div>`).join('');
    if(timeTop)$('#time-note').innerHTML=`Nejvíc času trávíš <b class="text-zinc-200">${escapeHtml(timeTop[0].toLowerCase())}</b> – ${share(timeTop[1])} % z celku.`;
    $$('[data-period]').forEach(b=>b.classList.toggle('active',b.dataset.period===name));
    paintGames();
  };
  const paintGames=()=>{
    const maxDays=dash.maxDays[period]??9999;
    let shown=0;
    $$('[data-game]').forEach(row=>{
      const days=+row.dataset.days;
      const dayOk=period==='Dnes'?days===0:days<=maxDays;
      const resOk=result==='all'||(result==='online'?row.dataset.online==='1':row.dataset.result===result);
      const ok=dayOk&&resOk;
      row.hidden=!ok;
      if(ok)shown++;
    });
    const empty=$('#games-empty');
    if(empty)empty.hidden=shown!==0;
  };
  const pickAim=el=>{if(!el||!currentBoard)return;aimPick=+el.dataset.aim;paintAim(currentBoard)};
  $('#aim-chart')?.addEventListener('click',e=>pickAim(e.target.closest('[data-aim]')));
  $('#aim-chart')?.addEventListener('keydown',e=>{if(e.key!=='Enter'&&e.key!==' ')return;const el=e.target.closest('[data-aim]');if(!el)return;e.preventDefault();pickAim(el)});
  $$('[data-heat-zoom]').forEach(b=>b.onclick=()=>{heatZoom=Math.min(2.3,Math.max(1,+((heatZoom+(+b.dataset.heatZoom)).toFixed(2))));const size=500/heatZoom,o=(500-size)/2;$('#heat-board')?.setAttribute('viewBox',`${o} ${o} ${size} ${size}`)});
  $$('[data-period]').forEach(b=>b.onclick=()=>paintPeriod(b.dataset.period));
  $$('[data-trend]').forEach(b=>b.onclick=()=>{trendKind=b.dataset.trend;$$('[data-trend]').forEach(x=>{const on=x===b;x.classList.toggle('active',on);x.setAttribute('aria-pressed',on?'true':'false')});const p=dash.periods[period];if(p)paintChart(p.chart)});
  new MutationObserver(()=>{const p=dash.periods[period];if(p)paintChart(p.chart)}).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
  $$('[data-result]').forEach(b=>b.onclick=()=>{result=b.dataset.result;$$('[data-result]').forEach(x=>x.classList.toggle('active',x===b));paintGames()});
  paintPeriod(dash.default);
}

const gamesPage=$('#games-page');
if(gamesPage){
  let result='all',query='';
  const paint=()=>{
    const q=query.trim().toLowerCase();
    let shown=0;
    $$('[data-game]',gamesPage).forEach(row=>{
      const ok=(result==='all'||(result==='online'?row.dataset.online==='1':row.dataset.result===result))&&(!q||(row.dataset.search||'').includes(q));
      row.hidden=!ok;
      if(ok)shown++;
    });
    const empty=$('#games-empty');
    if(empty)empty.hidden=shown!==0;
    const count=$('#games-count');
    if(count)count.textContent=shown===1?'1 hra':shown>=2&&shown<=4?shown+' hry':shown+' her';
  };
  $$('[data-result]',gamesPage).forEach(b=>b.onclick=()=>{result=b.dataset.result;$$('[data-result]',gamesPage).forEach(x=>x.classList.toggle('active',x===b));paint()});
  const input=$('#games-query');
  if(input)input.oninput=()=>{query=input.value;paint()};
}

const matchNode=$('#match-data');
if(matchNode&&typeof DartBoard!=='undefined'){
  const match=JSON.parse(matchNode.textContent);
  useChartTheme();
  const board=match.board||{segments:{},bull:[0,0]};
  let aimPick=null,heatZoom=1;
  const aimEls=()=>({chart:$('#aim-chart'),detail:$('#aim-detail'),min:$('#aim-min'),max:$('#aim-max'),bull:$('#aim-bull')});
  const paintAim=()=>{aimPick=DartBoard.paintAim(aimEls(),board,aimPick)};
  paintAim();
  DartBoard.paintHeat($('#heat-board'),board,match.id||'match',$('#heat-stats'),match.misses||0);
  DartBoard.paintShares($('#map-shares'),$('#map-fields'),board,match.misses||0);
  const bands=match.bands||[];
  const total=bands.reduce((s,b)=>s+(+b[1]||0),0);
  if($('#score-total'))$('#score-total').textContent=total+' '+(match.unit||'kol');
  if($('#score-grid'))$('#score-grid').innerHTML=bands.map(b=>`<div class="tile px-2 py-2 text-center"><strong class="num block text-lg">${b[1]}</strong><span class="mt-0.5 inline-flex items-center gap-1 text-[10px] text-zinc-400"><i class="inline-block size-1.5 rounded-full" style="background:${b[2]}"></i>${escapeHtml(b[0])}</span></div>`).join('');
  if($('#score-chart')&&typeof Chart!=='undefined'&&bands.length){
    const sum=total||1;
    new Chart($('#score-chart'),{type:'bar',data:{labels:bands.map(b=>b[0]),datasets:[{data:bands.map(b=>+b[1]||0),backgroundColor:bands.map(b=>b[2]),borderRadius:6,borderSkipped:false,barThickness:14}]},options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{displayColors:false,callbacks:{label:c=>{const n=+c.raw||0;return n+' · '+Math.round(n/sum*100)+' %'}}}},scales:{x:{beginAtZero:true,grid:{color:'rgba(255,255,255,.06)'},ticks:{color:'#71717a',font:{size:10},precision:0},border:{display:false}},y:{grid:{display:false},ticks:{color:'#e4e4e7',font:{size:11}},border:{display:false}}}}});
  }
  $('#aim-chart')?.addEventListener('click',e=>{const el=e.target.closest('[data-aim]');if(!el)return;aimPick=+el.dataset.aim;paintAim()});
  $('#aim-chart')?.addEventListener('keydown',e=>{if(e.key!=='Enter'&&e.key!==' ')return;const el=e.target.closest('[data-aim]');if(!el)return;e.preventDefault();aimPick=+el.dataset.aim;paintAim()});
  $$('[data-heat-zoom]').forEach(b=>b.onclick=()=>{heatZoom=Math.min(2.3,Math.max(1,+((heatZoom+(+b.dataset.heatZoom)).toFixed(2))));const size=500/heatZoom,o=(500-size)/2;$('#heat-board')?.setAttribute('viewBox',`${o} ${o} ${size} ${size}`)});
}

const rail=$('#app-rail');
const railToggle=$('#rail-toggle');
if(rail&&railToggle){
  let peekTimer;
  const pinnedClosed=()=>document.documentElement.dataset.rail==='closed';
  const peeking=()=>rail.classList.contains('is-peek');
  const paintRail=()=>{
    const open=!pinnedClosed()||peeking();
    railToggle.setAttribute('aria-expanded',open?'true':'false');
    railToggle.setAttribute('aria-label',open?'Sbalit menu':'Rozbalit menu');
  };
  const fitCharts=()=>{
    if(typeof Chart==='undefined')return;
    $$('#app-main canvas').forEach(node=>{
      node.style.width='100%';
      Chart.getChart(node)?.resize();
    });
  };
  const storeRail=closed=>{try{localStorage.setItem('dartiqo-rail',closed?'closed':'open')}catch{}};
  paintRail();
  rail.addEventListener('pointerenter',()=>{
    clearTimeout(peekTimer);
    if(!pinnedClosed()||document.documentElement.hasAttribute('data-rail-hold'))return;
    peekTimer=setTimeout(()=>{rail.classList.add('is-peek');paintRail()},80);
  });
  rail.addEventListener('pointerleave',()=>{
    clearTimeout(peekTimer);
    rail.classList.remove('is-peek');
    document.documentElement.removeAttribute('data-rail-hold');
    paintRail();
  });
  railToggle.onclick=()=>{
    const wasClosed=pinnedClosed();
    clearTimeout(peekTimer);
    if(!wasClosed||peeking()){
      document.documentElement.dataset.rail='closed';
      document.documentElement.dataset.railHold='';
      rail.classList.remove('is-peek');
      storeRail(true);
    }else{
      delete document.documentElement.dataset.rail;
      document.documentElement.removeAttribute('data-rail-hold');
      storeRail(false);
    }
    paintRail();
    if(wasClosed===pinnedClosed())return;
    fitCharts();
    setTimeout(fitCharts,320);
  };
}

const liveBanner=$('#live-banner');
const livePage=$('#live-page');
if(liveBanner&&typeof EventSource!=='undefined'){
  const dismissKey='dartiqo-live-dismissed';
  let current=null;
  const clock={played:0,running:false,at:0};
  const clockParts=seconds=>{
    const total=Math.max(0,Math.floor(seconds));
    return {h:Math.floor(total/3600),m:Math.floor((total%3600)/60),s:total%60};
  };
  const clockText=seconds=>{
    const {h,m,s}=clockParts(seconds);
    const pad=n=>String(n).padStart(2,'0');
    return h>0?`${h}:${pad(m)}:${pad(s)}`:`${m}:${pad(s)}`;
  };
  const clockSeconds=()=>clock.played+(clock.running?Math.max(0,Date.now()-clock.at)/1000:0);
  const bindClock=m=>{
    const played=Math.max(0,Math.round(+m?.played||0));
    const running=!!(m&&m.running&&m.status==='live'&&!m.paused);
    const shown=clock.running?clockSeconds():clock.played;
    if(!(running&&clock.running&&played<shown-1)){
      clock.played=played;
      clock.at=Date.now();
    }
    clock.running=running;
    paintClock();
  };
  const liveStamp=m=>{
    if(!m) return '';
    const last=(m.visits||[]).at(-1);
    return [m.id,m.status,m.leg,m.set,m.active,m.winner??'',m.legWinner??'',m.paused?1:0,m.bullOff?1:0,(m.currentDarts||[]).join(','),m.players.map(p=>[p.score,p.legs,p.sets,p.darts,p.checkout,p.setup].join(':')).join('|'),(m.visits||[]).length,last?[last.player,last.score,(last.darts||[]).join(''),last.checkout?1:0,last.bust?1:0].join(':'):''].join(';');
  };
  const paintClock=()=>{
    const box=$('#live-clock'),value=$('#live-clock-value');
    if(!box||!value) return;
    const on=!!current;
    box.hidden=!on;
    if(!on) return;
    const seconds=clockSeconds();
    const text=clockText(seconds);
    if(value.textContent!==text) value.textContent=text;
    const parts=clockParts(seconds);
    const pad=n=>String(n).padStart(2,'0');
    const hours=$('[data-clock-hours]');
    if(hours) hours.hidden=parts.h<1;
    const colon=$('[data-clock-colon]');
    if(colon) colon.hidden=parts.h<1;
    const set=(sel,next)=>{const el=$(sel);if(el&&el.textContent!==next) el.textContent=next};
    set('[data-clock-h]',String(parts.h));
    set('[data-clock-m]',parts.h>0?pad(parts.m):String(parts.m));
    set('[data-clock-s]',pad(parts.s));
  };
  setInterval(paintClock,250);
  const matchup=m=>m.players.length===2?m.players[0].name+' vs '+m.players[1].name:m.players.map(p=>p.name).join(' · ');
  const scoreline=m=>m.players.map(p=>escapeHtml(p.score)).join('<span class="px-1.5 text-zinc-600">:</span>');
  const winnerName=m=>m.winner!=null&&m.players[m.winner]?m.players[m.winner].name:null;
  const progress=m=>(m.setsToWin>1?'Set '+m.set+' · ':'')+'Leg '+m.leg;
  const dartValue=d=>{if(d==='MISS')return 0;if(d==='BULL')return 50;if(d==='25')return 25;return +d.slice(1)*({S:1,D:2,T:3}[d[0]]||1)};
  const safePhoto=src=>/^data:image\/jpeg;base64,[A-Za-z0-9+/]+={0,2}$/.test(String(src||''))?String(src):'';
  const botPhoto=p=>{const level=+p?.level;return p?.bot&&level>=1&&level<=20?url('/assets/images/bots/'+level+'.jpg'):''};
  const portrait=p=>botPhoto(p)||safePhoto(p?.photo);
  const face=(name,photo,box,ink='')=>{
    const raw=String(photo||'');
    const src=safePhoto(raw)||(raw.includes('/assets/images/bots/')?raw:'');
    const letter=escapeHtml(String(name||'?').slice(0,1).toUpperCase());
    const inner=src?`<img class="size-full object-cover" src="${src}" alt="">`:`<span class="font-semibold leading-none">${letter}</span>`;
    return `<span class="grid shrink-0 place-items-center overflow-hidden rounded-full ${box}" ${ink}>${inner}</span>`;
  };
  const dismissed=()=>{try{return sessionStorage.getItem(dismissKey)}catch{return null}};

  const liveHero=$('#live-hero');
  const heroArrow='<svg class="size-4 transition group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
  const heroLegs=(m,p,align)=>{
    const total=Math.min(m.legsToWin,7),won=Math.min(p.legs,total);
    const dots=Array.from({length:total},(_,i)=>`<i class="h-1.5 w-4 rounded-full ${i<won?'bg-accent shadow-[0_0_8px_#faff0099]':'bg-white/10'}"></i>`).join('');
    const sets=m.setsToWin>1?`<span class="text-[10px] font-semibold text-zinc-400">S${p.sets}</span>`:'';
    return `<span class="flex items-center gap-1.5 ${align==='right'?'flex-row-reverse':''}">${sets}${dots}</span>`;
  };
  const heroSide=(m,p,i,align)=>{
    const finished=m.status==='finished';
    const active=!finished&&m.active===i&&m.winner==null;
    const won=m.winner===i;
    const right=align==='right';
    const src=portrait(p);
    const avatar=src
      ?`<span class="grid size-10 shrink-0 overflow-hidden rounded-2xl ${won?'ring-2 ring-emerald-400':active?'ring-2 ring-accent':''}"><img class="size-full object-cover" src="${src}" alt=""></span>`
      :`<span class="grid size-10 shrink-0 place-items-center rounded-2xl text-sm font-bold ${won?'bg-emerald-400 text-black':active?'bg-accent text-black shadow-[0_0_24px_-4px_#faff00aa]':'bg-white/[.07] text-zinc-300'}">${escapeHtml(p.name.slice(0,1).toUpperCase())}</span>`;
    const state=won?'<span class="text-emerald-300">Vítěz</span>':active?'<span class="flex items-center gap-1.5 text-accent"><i class="size-1.5 animate-pulse rounded-full bg-accent"></i>Na tahu</span>':`<span>Ø ${p.average.toFixed(1)}</span>`;
    return `<div class="flex min-w-0 flex-col gap-3 ${right?'items-end text-right':''}">
<span class="flex max-w-full min-w-0 items-center gap-3 ${right?'flex-row-reverse':''}">${avatar}<span class="min-w-0"><strong class="block truncate text-sm font-semibold">${escapeHtml(p.name)}</strong><small class="block text-[11px] font-medium text-zinc-500">${state}</small></span></span>
<strong class="num text-6xl leading-[.85] transition-colors @2xl/dash:text-7xl @5xl/dash:text-8xl ${won?'text-emerald-300':active?'text-accent drop-shadow-[0_0_24px_#faff0055]':'text-zinc-500'}">${escapeHtml(p.score)}</strong>
${heroLegs(m,p,align)}
</div>`;
  };
  const heroRow=(m,p,i)=>{
    const finished=m.status==='finished';
    const active=!finished&&m.active===i&&m.winner==null;
    const won=m.winner===i;
    const src=portrait(p);
    const avatar=src
      ?`<span class="grid size-8 shrink-0 overflow-hidden rounded-xl"><img class="size-full object-cover" src="${src}" alt=""></span>`
      :`<span class="grid size-8 shrink-0 place-items-center rounded-xl text-xs font-bold ${won?'bg-emerald-400 text-black':active?'bg-accent text-black':'bg-white/[.07] text-zinc-300'}">${escapeHtml(p.name.slice(0,1).toUpperCase())}</span>`;
    return `<div class="flex items-center gap-3 rounded-2xl px-3 py-2.5 ${active?'bg-accent/[.07] ring-1 ring-accent/30 ring-inset':won?'bg-emerald-400/10':''}">
${avatar}
<strong class="min-w-0 flex-1 truncate text-sm">${escapeHtml(p.name)}</strong>${heroLegs(m,p)}
<b class="num w-16 text-right text-3xl ${won?'text-emerald-300':active?'text-accent':'text-zinc-400'}">${escapeHtml(p.score)}</b>
</div>`;
  };
  const paintHero=m=>{
    if(!m){liveHero.hidden=true;liveHero.replaceChildren();return}
    const finished=m.status==='finished';
    const winner=winnerName(m);
    const duel=m.players.length===2;
    const badge=finished
      ?'<span class="inline-flex items-center gap-1.5 rounded-md bg-emerald-400 px-2 py-1 text-[10px] font-bold tracking-[.14em] text-black uppercase">Konec</span>'
      :'<span class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-2 py-1 text-[10px] font-bold tracking-[.14em] text-white uppercase shadow-[0_0_20px_-4px_#f43f5e]"><span class="relative flex size-1.5"><i class="absolute inline-flex size-full animate-ping rounded-full bg-white opacity-80"></i><i class="relative inline-flex size-1.5 rounded-full bg-white"></i></span>Živě</span>';
    const center=duel?`<div class="flex flex-col items-center gap-2 px-1 text-center">
<span class="text-[10px] font-semibold tracking-[.18em] text-zinc-500 uppercase">${m.setsToWin>1?'Set '+m.set+' · ':''}Leg ${m.leg}</span>
<span class="num flex items-center gap-2 rounded-2xl bg-white/[.04] px-3 py-2 text-2xl ring-1 ring-white/[.06] ring-inset @2xl/dash:px-4 @2xl/dash:text-3xl">${m.players[0].legs}<i class="text-base text-zinc-600 not-italic">:</i>${m.players[1].legs}</span>
<span class="text-[10px] tracking-[.18em] text-zinc-600 uppercase">Legy</span>
</div>`:'';
    const board=duel
      ?`<div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3 @2xl/dash:gap-8">${heroSide(m,m.players[0],0,'left')}${center}${heroSide(m,m.players[1],1,'right')}</div>`
      :`<div class="flex flex-col gap-1">${m.players.map((p,i)=>heroRow(m,p,i)).join('')}</div>`;
    const darts=m.currentDarts||[];
    const slots=[0,1,2].map(i=>darts[i]
      ?`<span class="grid h-8 min-w-11 place-items-center rounded-lg bg-accent/15 px-2 text-xs font-bold text-accent ring-1 ring-accent/30 ring-inset ${i===darts.length-1?'animate-reveal':''}">${escapeHtml(darts[i])}</span>`
      :'<span class="grid h-8 min-w-11 place-items-center rounded-lg border border-dashed border-white/10 text-xs text-zinc-600">–</span>').join('');
    const activePlayer=m.players[m.active];
    const hint=finished
      ?`<span class="text-sm text-zinc-300">${winner?`Vyhrál <b class="text-emerald-300">${escapeHtml(winner)}</b>`:'Zápas skončil'}</span>`
      :activePlayer?.checkout?`<span class="truncate text-xs text-zinc-400">Zavření <b class="font-semibold text-accent">${escapeHtml(activePlayer.checkout)}</b></span>`:'';
    const wasHidden=liveHero.hidden;
    liveHero.innerHTML=`<a class="group relative isolate block overflow-hidden rounded-[28px] border border-white/[.08] bg-zinc-900/80 shadow-[0_30px_60px_-40px_rgb(0_0_0/0.9)] transition duration-300 hover:-translate-y-0.5 hover:border-white/15 ${wasHidden?'animate-reveal':''}" href="${escapeHtml(liveHero.dataset.href)}" aria-label="${escapeHtml((finished?'Výsledek zápasu ':'Živý zápas ')+matchup(m))}">
<span class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent ${finished?'via-emerald-400/70':'via-rose-400/80'} to-transparent" aria-hidden="true"></span>
<span class="pointer-events-none absolute -top-32 left-1/2 -z-10 h-64 w-[36rem] -translate-x-1/2 rounded-full ${finished?'bg-emerald-400/10':'bg-rose-500/[.12]'} blur-3xl" aria-hidden="true"></span>
<span class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(#ffffff08_1px,transparent_1px)] [mask-image:linear-gradient(to_bottom,#000,transparent)] bg-[size:18px_18px]" aria-hidden="true"></span>
<div class="flex items-center justify-between gap-3 px-5 pt-5 sm:px-7">
<span class="flex min-w-0 items-center gap-3">${badge}<span class="truncate text-xs text-zinc-400">${escapeHtml(m.title||matchup(m))}</span></span>
<span class="hidden shrink-0 items-center gap-1.5 text-xs font-semibold text-zinc-300 group-hover:text-accent sm:flex">${finished?'Výsledek':'Sledovat živě'}${heroArrow}</span>
</div>
<div class="px-5 py-6 sm:px-7">${board}</div>
<div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/[.06] bg-black/20 px-5 py-3.5 sm:px-7">
${finished?hint:`<span class="flex items-center gap-3"><span class="text-[10px] font-semibold tracking-[.16em] text-zinc-500 uppercase">${escapeHtml(activePlayer?.name||'Kolo')}</span><span class="flex gap-1.5">${slots}</span></span>${hint}`}
<span class="flex items-center gap-1.5 text-xs font-semibold text-accent sm:hidden">${finished?'Výsledek':'Sledovat'}${heroArrow}</span>
</div>
</a>`;
    liveHero.hidden=false;
  };

  const paintBanner=m=>{
    if(livePage||liveHero||!m||dismissed()===m.id+':'+m.status){liveBanner.hidden=true;return}
    const finished=m.status==='finished';
    const winner=winnerName(m);
    const detail=finished?(winner?'Vyhrál '+winner:'Zápas skončil'):progress(m)+(m.players.length>1?' · na tahu '+m.players[m.active].name:'');
    const badge=finished
      ?'<span class="chip bg-emerald-400/15 text-emerald-300 ring-1 ring-emerald-400/30 ring-inset">Konec zápasu</span>'
      :'<span class="chip bg-rose-500/15 text-rose-300 ring-1 ring-rose-400/30 ring-inset"><i class="size-1.5 animate-pulse rounded-full bg-rose-400"></i>Živě z mobilu</span>';
    const wasHidden=liveBanner.hidden;
    liveBanner.innerHTML=`<div class="panel border-white/15! bg-zinc-900/95! p-4! shadow-[0_30px_60px_-20px_rgb(0_0_0/0.8)]! backdrop-blur-xl sm:p-5! ${wasHidden?'animate-reveal':''}">
<div class="flex items-center justify-between gap-3">${badge}<button class="icon-btn size-8" type="button" data-live-dismiss aria-label="Skrýt">×</button></div>
<div class="mt-3 flex items-center gap-4"><span class="min-w-0 flex-1"><strong class="block truncate text-sm">${escapeHtml(matchup(m))}</strong><small class="block truncate text-xs text-zinc-400">${escapeHtml(m.title||'')}</small><small class="block truncate text-xs text-zinc-500">${escapeHtml(detail)}</small></span><span class="num shrink-0 text-3xl leading-none">${scoreline(m)}</span></div>
<a class="btn-primary mt-4 h-10! w-full" href="${escapeHtml(url('/app/live'))}">${finished?'Zobrazit výsledek':'Sledovat na obrazovce'}</a>
</div>`;
    liveBanner.hidden=false;
    $('[data-live-dismiss]',liveBanner).onclick=()=>{try{sessionStorage.setItem(dismissKey,m.id+':'+m.status)}catch{}liveBanner.hidden=true};
  };

  // Barvy zápasové obrazovky z iOS aplikace (MatchColors, Theme.playerColors)
  const MC={coral:'#ff5233',amber:'#ff991a',ink:'#0b1a13',green:'#21cc7d',red:'#ff453a',positive:'#4dd984',bull:'#ff9f0a'};
  const playerColors=['#fefc03','#59c7ff','#ff8c40','#f273d9'];
  const playerColor=i=>playerColors[i%playerColors.length];
  const onTurn=(m,i)=>m.status==='live'&&m.winner==null&&m.active===i;
  const cpuIcon='<svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><rect x="6" y="6" width="12" height="12" rx="2"/><path d="M10 2v4M14 2v4M10 18v4M14 18v4M2 10h4M2 14h4M18 10h4M18 14h4"/></svg>';
  const dartColor=d=>d==='MISS'?null:d==='BULL'||d==='25'?MC.bull:d[0]==='T'?MC.red:d[0]==='D'?MC.positive:'#ffffff';

  // Velikosti rostou s výškou okna, aby šel zápas číst i z dálky na monitoru nebo televizi
  const progressStrip=m=>{
    const finished=m.status==='finished';
    const darts=(m.currentDarts||[]).length;
    const caption=finished?(winnerName(m)?'Vyhrál '+winnerName(m):'Zápas skončil'):(m.setsToWin>1?'Set '+m.set+' · ':'')+'Leg '+m.leg+' · Šipky '+darts+'/3';
    const tint=i=>m.players.length<=2?(onTurn(m,i)?MC.coral:MC.amber):playerColor(i);
    const divider='<i class="mx-[.5em] h-[1.35em] w-px shrink-0 bg-white/20" aria-hidden="true"></i>';
    const score=(title,values,total)=>`${divider}<span class="flex min-w-0 flex-1 items-center justify-center gap-[.35em] whitespace-nowrap"><span class="font-semibold text-white/70" style="font-size:.58em">${title}</span><span class="flex items-center gap-[.16em] leading-none font-extrabold tabular-nums" style="font-size:1.85em">${values.map((v,i)=>`${i?'<span class="text-white/40">:</span>':''}<span style="color:${tint(i)}">${v}</span>`).join('')}</span><span class="font-semibold text-white/45 tabular-nums" style="font-size:.5em">(do ${total})</span></span>`;
    return `<div class="match-glass flex min-h-[2.4em] items-center rounded-[14px] px-[.55em] py-[.3em] 2xl:rounded-[20px]" style="font-size:clamp(22px,3.5vh,52px)"><span class="min-w-0 flex-[.7] truncate text-center font-semibold text-white/80 tabular-nums" style="font-size:.58em">${escapeHtml(caption)}</span>${m.setsToWin>1?score('Sety',m.players.map(p=>p.sets),m.setsToWin):''}${m.setsToWin>1||m.legsToWin>1?score('Legy',m.players.map(p=>p.legs),m.legsToWin):''}</div>`;
  };

  const sideStat=(title,value,attr='')=>`<span class="flex flex-col items-end leading-none"><span class="font-extrabold tracking-wide uppercase opacity-55" style="font-size:clamp(11px,1.2vh,18px)">${title}</span><b class="leading-none font-extrabold tabular-nums" style="font-size:clamp(32px,5vh,84px)" ${attr}>${value}</b></span>`;
  const panelChips=(m,p,i)=>{
    const won=m.winner===i?`<span class="inline-flex items-center rounded-full px-[.55em] py-[.18em] text-[.68em] font-extrabold uppercase" style="background:${MC.ink};color:${MC.green}">Vítěz</span>`:'';
    if(m.mode==='cricket') return won+sideStat('Zavřeno',m.numbers.filter(n=>(p.marks[n]||0)>=3).length+'/'+m.numbers.length);
    if(m.mode==='aroundClock') return won+sideStat('Hotovo',(p.score==='Bull'?20:Math.max(0,+p.score-1))+'/21');
    const result=m.setsToWin>1?sideStat('Sety',p.sets)+sideStat('Legy',p.legs):(m.legsToWin>1?sideStat('Legy',p.legs):'');
    return won+sideStat('Ø','—','data-avg')+result;
  };

  // Telefon posílá průměr jen z uzavřených kol. Rozhozená šipka se přičte hned, stejně jako na hřišti v aplikaci.
  const liveAverage=(m,p,i)=>{
    let points=0,darts=0;
    for(const v of m.visits||[]){
      if(v.player!==i) continue;
      points+=+v.score||0;
      darts+=(v.darts||[]).length;
    }
    const open=onTurn(m,i)?(m.currentDarts||[]):[];
    if(darts===(p.darts||0)){
      for(const d of open){points+=dartValue(d);darts+=1}
      return darts?points/darts*3:null;
    }
    const extra=open.reduce((sum,d)=>sum+dartValue(d),0);
    const total=(p.darts||0)+open.length;
    if(!total) return null;
    return (((+p.average||0)/3)*(p.darts||0)+extra)/total*3;
  };
  const formatAverage=n=>n==null?'—':n.toFixed(1);

  // Karty se staví jen jednou na zápas, pak se mění jen hodnoty, aby mohly běžet animace
  const buildPanels=(grid,m,cols,rows)=>{
    // Skóre se řídí velikostí scoreboardu (cqw/cqh), ne celého okna
    const base=`clamp(14px,min(${cols===2?1.9:2.6}cqw,${(5/rows).toFixed(2)}cqh),44px)`;
    const big=`min(${cols===2?19:30}cqw,${(54/rows).toFixed(1)}cqh)`;
    grid.className='relative grid flex-1 auto-rows-fr overflow-hidden rounded-[22px] 2xl:rounded-[32px] '+(cols===2?'grid-cols-2':'grid-cols-1');
    grid.style.background=MC.amber;
    grid.innerHTML='<i class="pointer-events-none absolute top-0 left-0 z-0 transition-[transform,width,height,background-color] duration-500 ease-[cubic-bezier(.65,0,.35,1)]" data-focus aria-hidden="true"></i>'
      +m.players.map((p,i)=>`<article class="relative z-[1] flex min-h-0 min-w-0 flex-col p-[1em]" style="color:${MC.ink};font-size:${base}" data-i="${i}">
<div class="flex min-w-0 items-center gap-[.45em]"><span class="grid size-[1.7em] shrink-0 place-items-center overflow-hidden rounded-full text-[.7em] font-bold" style="background:${MC.ink}26" data-avatar>${escapeHtml(p.name.slice(0,1).toUpperCase())}</span><strong class="min-w-0 flex-1 truncate font-semibold">${escapeHtml(p.name)}</strong>${p.bot?cpuIcon.replace('size-3','size-[1em]'):''}</div>
<div class="flex min-h-0 flex-1 items-center gap-[.35em]"><strong class="flex min-w-0 flex-1 items-center leading-none font-bold tracking-tight tabular-nums transition-colors duration-500" style="font-size:${big}" data-score></strong>
<div class="flex shrink-0 flex-col items-end justify-center gap-[.22em]" data-chips></div></div>
</article>`).join('');
  };

  const placeFocus=(grid,focus,color,instant)=>{
    const ind=$('[data-focus]',grid),panel=grid.querySelector(`article[data-i="${focus}"]`);
    if(!ind)return;
    ind.hidden=!panel;
    if(!panel)return;
    if(instant)ind.style.transition='none';
    Object.assign(ind.style,{width:panel.offsetWidth+'px',height:panel.offsetHeight+'px',transform:`translate(${panel.offsetLeft}px,${panel.offsetTop}px)`,background:color});
    if(instant){ind.offsetWidth;ind.style.transition=''}
  };

  // Skóre se k nové hodnotě dopočítá, místo aby skočilo
  const countTo=(el,text)=>{
    const prev=el.dataset.value;
    el.dataset.value=text;
    cancelAnimationFrame(el._raf);
    if(reduced||prev===undefined||prev===text||!/^\d+$/.test(prev)||!/^\d+$/.test(text)){el.textContent=text;return}
    const from=+prev,to=+text,start=performance.now(),duration=Math.min(1100,400+Math.abs(to-from)*5);
    const step=now=>{
      const t=Math.min(1,(now-start)/duration);
      el.textContent=Math.round(from+(to-from)*(1-Math.pow(1-t,3)));
      if(t<1)el._raf=requestAnimationFrame(step);
    };
    el._raf=requestAnimationFrame(step);
  };

  // Průměr dojede po desetinách. První číslo zápasu naskočí, každá další šipka ho rozpohybuje.
  const countAvg=(el,text)=>{
    cancelAnimationFrame(el._raf);
    const shown=el.dataset.avgReady?el.textContent:null;
    el.dataset.avgReady='1';
    el.dataset.value=text;
    const from=shown==null?NaN:shown==='—'?0:+String(shown).replace(',','.');
    const to=text==='—'?NaN:+text;
    if(reduced||shown==null||shown===text||!Number.isFinite(from)||!Number.isFinite(to)){el.textContent=text;return}
    const start=performance.now(),duration=Math.min(720,380+Math.abs(to-from)*28);
    const step=now=>{
      const t=Math.min(1,(now-start)/duration);
      el.textContent=(from+(to-from)*(1-Math.pow(1-t,3))).toFixed(1);
      if(t<1)el._raf=requestAnimationFrame(step);
      else el.textContent=text;
    };
    el._raf=requestAnimationFrame(step);
  };

  const paintPlayers=m=>{
    const grid=$('#live-players');
    const cols=Math.min(2,m.players.length),rows=Math.ceil(m.players.length/cols);
    const key=[m.id,cols,...m.players.map(p=>p.name)].join('|');
    const fresh=grid.dataset.key!==key;
    if(fresh){buildPanels(grid,m,cols,rows);grid.dataset.key=key}
    m.players.forEach((p,i)=>{
      const panel=grid.querySelector(`article[data-i="${i}"]`);
      const avatar=$('[data-avatar]',panel);
      const src=portrait(p);
      if(avatar&&avatar.dataset.src!==src){
        avatar.dataset.src=src;
        avatar.innerHTML=src?`<img class="size-full object-cover" src="${src}" alt="">`:escapeHtml(p.name.slice(0,1).toUpperCase());
      }
      const active=onTurn(m,i);
      panel.setAttribute('aria-current',active?'true':'false');
      const score=$('[data-score]',panel);
      score.style.color=active?'#fff':MC.ink;
      countTo(score,String(p.score));
      const chips=$('[data-chips]',panel);
      if(m.mode==='cricket'||m.mode==='aroundClock'){
        chips.innerHTML=panelChips(m,p,i);
        delete chips.dataset.key;
      }else{
        const key=[m.winner===i?1:0,p.sets,p.legs,m.setsToWin,m.legsToWin].join(':');
        const current=$('[data-avg]',chips);
        const prevText=current?.textContent??'';
        const prevReady=current?.dataset.avgReady||'';
        if(chips.dataset.key!==key){
          chips.innerHTML=panelChips(m,p,i);
          chips.dataset.key=key;
          const fresh=$('[data-avg]',chips);
          if(fresh&&prevReady){fresh.dataset.avgReady=prevReady;fresh.textContent=prevText}
        }
        const avg=$('[data-avg]',chips);
        if(avg) countAvg(avg,formatAverage(liveAverage(m,p,i)));
      }
    });
    const focus=m.winner??m.active;
    grid._focus=[focus,m.winner!=null?MC.green:MC.coral];
    placeFocus(grid,...grid._focus,fresh);
    if(!grid._ro&&typeof ResizeObserver!=='undefined'){
      grid._ro=new ResizeObserver(()=>grid._focus&&placeFocus(grid,...grid._focus,true));
      grid._ro.observe(grid);
    }
    const notch=$('#live-notch');
    notch.hidden=focus==null||!m.players[focus];
    if(!notch.hidden)notch.style.left=((focus%cols)+.5)/cols*100+'%';
  };

  const splitRoute=text=>String(text||'').split(/\s+/).filter(Boolean);
  const sameRoute=(a,b)=>a.length===b.length&&a.every((dart,i)=>dart===b[i]);
  // Zavření a sehrávka jako v aplikaci. Když je telefon pošle, mají přednost před výpočtem v prohlížeči.
  const liveGuide=m=>{
    if(m.status!=='live'||m.mode!=='x01'||m.winner!=null) return null;
    const player=m.players[m.active];
    const left=3-(m.currentDarts||[]).length;
    if(!player||left<=0) return null;
    const rule=player.out==='straight'||player.out==='master'?player.out:'double';
    const score=+player.score;
    const known=Number.isFinite(score)&&score>0&&score<=180;
    const finish=splitRoute(player.checkout);
    if(finish.length){
      const alts=known&&typeof checkoutAlternatives==='function'?checkoutAlternatives(score,left,rule):[finish];
      const list=[finish,...alts.filter(route=>!sameRoute(route,finish))].slice(0,3);
      return {kind:'finish',route:finish,alts:list,leave:null};
    }
    const setup=splitRoute(player.setup);
    if(setup.length) return {kind:'setup',route:setup,alts:[setup],leave:player.setupLeave||''};
    if(!known||typeof checkoutRoute!=='function') return null;
    const route=checkoutRoute(score,left,rule);
    if(route) return {kind:'finish',route,alts:checkoutAlternatives(score,left,rule),leave:null};
    const hinted=typeof checkoutSetup==='function'?checkoutSetup(score,left,rule):null;
    if(hinted) return {kind:'setup',route:hinted.darts,alts:[hinted.darts],leave:hinted.leave};
    return null;
  };

  const throwSlot=(i,dart,tip,fresh,leave)=>{
    if(dart)return `<div class="flex flex-1 flex-col items-center justify-center gap-[.15em] ${fresh?'animate-reveal':''}"><span class="text-[.6em] font-bold text-white/45">${i+1}</span><b class="text-[1.9em] leading-none font-bold tabular-nums">${dartValue(dart)}</b><span class="text-[.8em] font-bold text-white/70">${escapeHtml(dart)}</span></div>`;
    if(tip){
      const setup=leave!=null;
      const color=setup?'#ff991a':MC.green;
      const tag=setup?'Sehrávka':'AI';
      const icon=setup?'<svg class="size-[.9em]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h9a4 4 0 0 1 0 8H9"/><path d="M11 11 7 15l4 4"/></svg>':'<svg class="size-[.9em]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4z"/></svg>';
      const sub=setup?'na '+escapeHtml(leave):dartValue(tip);
      return `<div class="flex flex-1 flex-col items-center justify-center gap-[.15em] rounded-[.55em]" style="color:${color};background:${color}1f"><span class="flex items-center gap-[.25em] text-[.55em] font-extrabold tracking-wide uppercase">${icon}${tag}</span><b class="text-[1.7em] leading-none font-extrabold">${escapeHtml(tip)}</b><span class="text-[.7em] font-bold tabular-nums opacity-80">${sub}</span></div>`;
    }
    return `<div class="flex flex-1 flex-col items-center justify-center gap-[.15em]"><span class="text-[.6em] font-bold text-white/40">${i+1}</span><b class="text-[1.9em] leading-none font-bold text-white/30">—</b><span class="text-[.8em] font-semibold text-white/50">${i+1}. šipka</span></div>`;
  };

  const throwStrip=m=>{
    const darts=m.currentDarts||[];
    const guide=liveGuide(m);
    const route=guide?.route||[];
    const leave=guide?.kind==='setup'?guide.leave:'';
    const slots=[0,1,2].map(i=>{
      const dart=darts[i];
      const tip=dart?null:route[i-darts.length]||null;
      return (i?'<i class="my-auto h-[2.6em] w-px shrink-0 bg-white/20" aria-hidden="true"></i>':'')+throwSlot(i,dart,tip,i===darts.length-1,tip&&guide?.kind==='setup'?leave:null);
    }).join('');
    return `<div class="match-glass flex h-[7.5em] items-stretch gap-[.4em] rounded-[14px] px-[.6em] py-[.4em] text-[clamp(16px,2.9vh,46px)] 2xl:rounded-[20px]" aria-label="Aktuální hod">${slots}</div>`;
  };

  const cricketCard=m=>{
    const symbol=n=>['—','/','×','⊗'][Math.min(3,Math.max(0,n))];
    const head=`<tr><th class="w-[4em]"></th>${m.numbers.map(n=>`<th class="px-[.3em] pb-[.4em] text-[.8em] font-bold" style="color:${MC.ink}73">${n===25?'B':n}</th>`).join('')}</tr>`;
    const rows=m.players.map((p,i)=>`<tr><td class="max-w-[4em] truncate pr-[.5em] text-left text-[.75em] font-bold" style="color:${onTurn(m,i)?MC.coral:MC.ink+'b3'}">${escapeHtml(p.name)}</td>${m.numbers.map(n=>{const k=p.marks[n]||0;return `<td class="h-[1.7em] px-[.3em] text-center font-bold" style="color:${k>=3?MC.green:MC.ink+'b8'}">${symbol(k)}</td>`}).join('')}</tr>`).join('');
    return `<div class="overflow-x-auto rounded-[22px] bg-[#fff] px-[.8em] py-[.6em] text-[clamp(15px,2.1vh,34px)]"><table class="w-full border-collapse text-center">${head}${rows}</table></div>`;
  };


  // Jedna řádka = jedno kolo. Nejnovější leg i hod jsou nahoře.
  const visitRow=(m,v,open,n)=>{
    const name=m.players[v.player]?.name||'';
    const tint=playerColor(v.player);
    const who=portrait(m.players[v.player])
      ?face(name,portrait(m.players[v.player]),'size-6 text-[10px] text-white',`style="background:${tint}"`)
      :`<i class="size-2 shrink-0 rounded-full" style="background:${tint}" aria-hidden="true"></i>`;
    const total=v.darts.reduce((s,d)=>s+dartValue(d),0);
    const score=open?total:v.bust?null:v.score;
    const scoreColor=v.bust||score===180?MC.red:v.checkout?MC.positive:open?'#fefc03':'#fff';
    const marks=v.darts.length
      ?v.darts.map(d=>{const c=dartColor(d)||'#ffffffaa';return `<span class="font-bold tabular-nums" style="color:${c}">${d==='MISS'?'–':escapeHtml(d)}</span>`}).join('<span class="text-white/20">·</span>')
      :'<span class="text-white/30">—</span>';
    const note=v.bust?'Přehoz':v.checkout?'Zavřeno':open?'Hází':'';
    return `<div class="grid shrink-0 grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_auto] items-center gap-x-2 rounded-xl px-1.5 py-2 text-[clamp(13px,1.55vh,22px)] ${open?'bg-[#fefc03]/18 ring-1 ring-[#fefc03]/35 ring-inset':v.bust?'bg-[#ff453a]/12':v.checkout?'bg-[#4dd984]/12':n%2?'bg-white/[.03]':''}">
<span class="flex min-w-0 items-center gap-1.5">${who}<strong class="truncate font-semibold">${escapeHtml(name)}</strong>${open?'<span class="shrink-0 rounded bg-[#fefc03] px-1 py-px text-[9px] font-extrabold tracking-wide text-black uppercase">teď</span>':''}</span>
<span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 leading-none">${marks}${note&&!open?`<span class="text-[.65em] font-semibold text-white/40">${note}</span>`:''}</span>
<span class="text-right leading-none"><b class="text-[1.35em] font-extrabold tabular-nums" style="color:${scoreColor}">${score==null?'BUST':score}</b></span>
</div>`;
  };

  const visitPoints=v=>v.bust?0:(+v.score||0);
  // Tříšipkový průměr z kol jednoho legu. Přehoz body nepřidá, šipky se počítají.
  const averageFromRows=(rows,i)=>{
    let points=0,darts=0;
    for(const v of rows){
      if(v._open||v.player!==i) continue;
      points+=visitPoints(v);
      darts+=(v.darts||[]).length;
    }
    return darts?points/darts*3:null;
  };
  const legHeader=(m,sheet,live)=>{
    const playsSets=m.setsToWin>1;
    const title=playsSets?`Set ${sheet.set} · Leg ${sheet.leg}`:`Leg ${sheet.leg}`;
    const bits=(sheet.score||[]).map((n,i)=>`${i?'<span class="px-0.5 text-white/30">:</span>':''}<span class="inline-flex items-center gap-1"><i class="size-1.5 rounded-full" style="background:${playerColor(i)}" aria-hidden="true"></i><b class="tabular-nums" style="color:${playerColor(i)}">${n}</b></span>`).join('');
    const winner=sheet.winner!=null&&m.players[sheet.winner]?`<span class="mt-0.5 block text-[10px] font-semibold tracking-normal text-white/45 normal-case 2xl:text-xs">${escapeHtml(m.players[sheet.winner].name)} · ${sheet.checkoutScore==null?'bere leg':'zavřeno '+sheet.checkoutScore}</span>`:'';
    const averages=sheet.winner==null||m.mode!=='x01'?'':m.players.map((p,i)=>{
      const n=averageFromRows(sheet.rows,i);
      if(n==null) return '';
      return `<span class="inline-flex min-w-0 items-baseline gap-1.5"><span class="max-w-[8em] truncate font-semibold text-white/55">${escapeHtml(p.name)}</span><b class="tabular-nums" style="color:${playerColor(i)}">${n.toFixed(1)}</b></span>`;
    }).filter(Boolean).join('');
    const avgLine=averages?`<div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-[clamp(16px,2.1vh,30px)]"><span class="text-[10px] font-bold tracking-[.14em] text-white/35 uppercase 2xl:text-xs">Ø za leg</span>${averages}</div>`:'';
    return `<div class="mt-3 shrink-0 first:mt-0"><div class="flex items-center gap-2"><span class="text-[11px] font-extrabold tracking-[.14em] text-white/70 uppercase 2xl:text-sm">${title}</span>${live?'<span class="rounded bg-[#fefc03] px-1.5 py-0.5 text-[9px] font-extrabold tracking-wide text-black uppercase">teď</span>':''}<i class="h-px flex-1 bg-white/10" aria-hidden="true"></i><span class="flex items-center leading-none font-extrabold" style="font-size:clamp(18px,2.4vh,36px)">${bits}</span></div>${winner}${avgLine}</div>`;
  };

  // Když telefon ještě neposílá leg u kola, odhadneme ho podle zavření
  const withLegs=(m,list)=>{
    let leg=1,set=1,setLegs=m.players.map(()=>0);
    return list.map(v=>{
      if(v.leg!=null)return {...v,leg:+v.leg,set:+(v.set||1)};
      const row={...v,leg,set};
      if(v.checkout&&!v.bust){
        setLegs[v.player]=(setLegs[v.player]||0)+1;
        leg+=1;
        if(m.setsToWin>1&&setLegs[v.player]>=m.legsToWin){set+=1;setLegs=m.players.map(()=>0)}
      }
      return row;
    });
  };

  const legSheets=(m,rows)=>{
    const groups=[];
    for(const v of rows){
      const key=`${v.set||1}:${v.leg||1}`;
      let group=groups[groups.length-1];
      if(!group||group.key!==key){group={key,leg:+(v.leg||1),set:+(v.set||1),rows:[]};groups.push(group)}
      group.rows.push(v);
    }
    const legs=m.players.map(()=>0);
    for(const group of groups){
      let winner=null,checkoutScore=null;
      for(const v of group.rows) if(v.checkout&&!v.bust&&!v._open){winner=v.player;checkoutScore=v.score}
      const shown=legs.slice();
      if(winner!=null) shown[winner]++;
      group.winner=winner;group.checkoutScore=checkoutScore;group.score=shown;
      if(winner!=null){
        legs[winner]++;
        if(m.setsToWin>1&&legs[winner]>=m.legsToWin) legs.fill(0);
      }
    }
    return groups.reverse().map(group=>({...group,rows:group.rows.slice().reverse()}));
  };

  const visitLog=(m,finished)=>{
    const open=!finished&&(m.currentDarts||[]).length;
    const rows=withLegs(m,m.visits||[]);
    if(open)rows.push({player:m.active,darts:m.currentDarts,leg:m.leg,set:m.set||1,_open:true});
    if(!rows.length)return '<span class="block py-6 text-center text-sm text-white/50">Zatím nepadla žádná šipka.</span>';
    let html='';
    for(const sheet of legSheets(m,rows)){
      const live=!finished&&sheet.leg===m.leg&&sheet.set===(m.set||1);
      html+=legHeader(m,sheet,live);
      sheet.rows.forEach((v,n)=>{html+=visitRow(m,v,!!v._open,n)});
    }
    return html;
  };

  const czWord=(n,one,few,many)=>n===1?one:(n>=2&&n<=4)?few:many;
  const cz=(n,one,few,many)=>`${n} ${czWord(n,one,few,many)}`;
  const legAverages=(m,leg,set)=>{
    if(m.mode!=='x01') return m.players.map(()=>null);
    const rows=withLegs(m,m.visits||[]).filter(v=>+v.leg===+leg&&+v.set===+(set||1));
    return m.players.map((_,i)=>averageFromRows(rows,i));
  };
  const legAvgSig=m=>m.mode==='x01'?legAverages(m,m.leg,m.set||1).map(n=>n==null?'-':n.toFixed(1)).join(','):'';
  // Poslední uzavřený leg, když už běží další a na hřišti ještě není šipka.
  const previousLeg=(m)=>{
    if(m.mode!=='x01') return null;
    const prev=legSheets(m,withLegs(m,m.visits||[])).find(s=>s.winner!=null&&(s.leg!==m.leg||s.set!==(m.set||1)));
    if(!prev) return null;
    return {leg:prev.leg,set:prev.set,winner:prev.winner,avgs:m.players.map((_,i)=>averageFromRows(prev.rows,i))};
  };
  // Telefon po zavření legu chvíli drží ceremonii. Než přijde další leg, legWinner sedí na vítězi.
  const ceremonyOf=m=>{
    if(!m) return null;
    let winner=Number.isInteger(m.legWinner)?m.legWinner:null;
    const hit=(m.visits||[]).filter(v=>(v.set||1)===(m.set||1)&&(v.leg||1)===m.leg&&v.checkout&&!v.bust);
    if(winner==null&&hit.length) winner=hit[hit.length-1].player;
    if(winner==null||!m.players[winner]) return null;
    if(m.status==='live'&&winner==null) return null;
    const visit=hit.filter(v=>v.player===winner).at(-1)||null;
    const legs=m.players.map(p=>p.legs||0);
    const sets=m.players.map(p=>p.sets||0);
    return {
      winner,
      matchFinished:m.status==='finished',
      setClosed:m.setsToWin>1&&m.status!=='finished'&&legs[winner]>=m.legsToWin,
      setJustWon:m.setsToWin>1&&legs[winner]>=m.legsToWin,
      leg:m.leg,
      legs,sets,
      playsSets:m.setsToWin>1,
      isCheckout:!!visit,
      byBullOff:!!m.bullOff&&!visit,
      checkoutScore:visit?+visit.score||0:0,
      checkoutDarts:visit?visit.darts||[]:[],
      legSlots:m.legSlots>0?m.legSlots:Math.max(m.legsToWin,...legs,1),
      setSlots:m.setSlots>0?m.setSlots:Math.max(m.setsToWin,...sets,1)
    };
  };
  const trophy='<svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 2h12v2h2.2c.7 0 1.3.6 1.3 1.3 0 2.1-1.4 3.9-3.3 4.5A7 7 0 0 1 13 16.9V19h3.2v2H7.8v-2H11v-2.1a7 7 0 0 1-5.2-7.1A4.8 4.8 0 0 1 2.5 5.3C2.5 4.6 3.1 4 3.8 4H6V2zm0 4H4.7c.4 1.3 1.4 2.2 2.6 2.6A7 7 0 0 1 6 6.4V6zm12 0v.4a7 7 0 0 1-1.3 2.2c1.2-.4 2.2-1.3 2.6-2.6H18z"/></svg>';
  const pauseView=m=>{
    const parts=clockParts(clockSeconds());
    const pad=n=>String(n).padStart(2,'0');
    const unit=(value,label,part)=>`<div class="flex min-w-16 flex-col items-center" ${part==='h'?'data-clock-hours':''} ${part==='h'&&parts.h<1?'hidden':''}><b class="text-[clamp(48px,8vh,84px)] leading-none font-extrabold tabular-nums" data-clock-${part}>${value}</b><span class="mt-1 text-[11px] font-bold tracking-wider text-white/45 uppercase">${label}</span></div>`;
    const turn=m.legWinner==null&&m.players[m.active]?m.players[m.active].name:'';
    const status=[m.title,turn?`na tahu ${turn}`:''].filter(Boolean).join(' · ');
    const caption=m.mode==='x01'?'zbývá':m.mode==='aroundClock'?'cíl':'body';
    const rows=m.players.map((p,i)=>{
      const on=m.legWinner==null&&m.active===i;
      const avg=m.mode==='x01'?`<span class="flex flex-col items-center gap-1"><b class="text-base font-bold tabular-nums">${formatAverage(liveAverage(m,p,i))??'—'}</b><span class="text-[10px] font-bold tracking-wide text-white/45 uppercase">Ø</span></span>`:'';
      return `<article class="rounded-[22px] p-4 ${on?'bg-[#ff5233]/12 ring-1 ring-[#ff5233]/55':'bg-white/[.05]'}"><div class="flex items-center gap-3">${face(p.name,portrait(p),'size-11 text-base text-white',`style="background:${playerColor(i)}"`)}<div class="min-w-0 flex-1"><b class="block truncate text-lg">${escapeHtml(p.name)}</b>${on?'<span class="mt-1 inline-flex rounded-full bg-[#ff5233] px-2 py-0.5 text-[10px] font-bold tracking-wide text-[#0b1a13] uppercase">Na tahu</span>':''}</div><div class="text-right"><b class="block text-[clamp(32px,4vh,48px)] leading-none font-extrabold tabular-nums" style="color:${on?MC.coral:'#fff'}">${escapeHtml(String(p.score))}</b><span class="text-[10px] font-bold tracking-wide text-white/45 uppercase">${caption}</span></div></div><div class="mt-3 flex border-t border-white/10 pt-3">${avg}<span class="flex flex-1 flex-col items-center gap-1"><b class="text-base font-bold tabular-nums">${p.last??'—'}</b><span class="text-[10px] font-bold tracking-wide text-white/45 uppercase">Max</span></span><span class="flex flex-1 flex-col items-center gap-1"><b class="text-base font-bold tabular-nums">${p.darts||0}</b><span class="text-[10px] font-bold tracking-wide text-white/45 uppercase">Šipky</span></span></div></article>`;
    }).join('');
    const hero=`<section class="flex min-h-[280px] flex-col items-center justify-center rounded-[22px] px-6 py-8 text-center lg:h-full 2xl:rounded-[32px]" style="background:radial-gradient(ellipse at top, rgba(255,153,26,.45), #0e1a14 68%)"><div class="inline-flex items-center gap-2 rounded-full bg-[#ff991a]/16 px-4 py-2 text-sm font-semibold text-[#ff991a]">Pozastaveno</div><div class="mt-6 flex items-start justify-center gap-3">${unit(String(parts.h),'hod','h')}<span class="pt-3 text-4xl font-bold text-white/25" data-clock-colon ${parts.h<1?'hidden':''}>:</span>${unit(parts.h>0?pad(parts.m):String(parts.m),'min','m')}<span class="pt-3 text-4xl font-bold text-white/25">:</span>${unit(pad(parts.s),'s','s')}</div><p class="mt-4 text-sm text-white/60">${escapeHtml(status)}</p></section>`;
    const side=`<aside class="match-glass flex min-h-0 flex-col gap-3 overflow-y-auto rounded-[22px] p-4 lg:h-full lg:[scrollbar-width:none] 2xl:rounded-[32px] 2xl:p-5"><h3 class="shrink-0 text-xs font-bold tracking-wider text-white/55 uppercase">Hráči</h3><div class="flex flex-col gap-3">${rows}</div></aside>`;
    return `<div class="${stageGrid} bg-[#0e1a14]">${hero}${side}</div>`;
  };
  const stageGrid='grid h-full min-h-0 gap-3 overflow-y-auto lg:grid-cols-[minmax(0,1fr)_clamp(300px,24vw,480px)] lg:gap-4 lg:overflow-hidden';
  const ceremonyView=(m,c)=>{
    const accent=c.matchFinished?MC.amber:c.isCheckout?MC.green:MC.coral;
    const name=m.players[c.winner].name;
    const badge=c.matchFinished?'Konec zápasu':c.setClosed?'Set hotový':c.byBullOff?`Leg ${c.leg} · rozhoz na střed`:c.isCheckout?`Leg ${c.leg} · zavřeno`:`Leg ${c.leg}`;
    const outcome=c.matchFinished?'vyhrává zápas':c.setClosed?'vyhrává set':`vyhrává leg ${c.leg}`;
    const mined=legAverages(m,c.leg,m.set||1);
    const hasEach=mined.some(n=>n!=null);
    const phone=m.mode==='x01'&&m.legAverage!=null&&Number.isFinite(+m.legAverage)?(+m.legAverage).toFixed(1):null;
    const cols=m.players.length>3?2:m.players.length;
    const numClass=m.players.length>2?'text-[clamp(40px,6.5vh,84px)]':'text-[clamp(64px,11vh,132px)]';
    const averageBoard=hasEach
      ?`<div class="mt-4 w-full max-w-3xl"><div class="text-[11px] font-bold tracking-[.18em] text-white/50 uppercase">Průměr za leg · na 3 šipky</div><div class="mt-2 grid gap-2" style="grid-template-columns:repeat(${cols},minmax(0,1fr))">${m.players.map((p,i)=>{
          const win=i===c.winner;
          const text=mined[i]==null?'—':mined[i].toFixed(1);
          return `<div class="min-w-0 rounded-[22px] px-4 py-3 ${win?'bg-white/15':'bg-black/25'}"><div class="truncate text-[11px] font-bold tracking-[.12em] uppercase" style="color:${win?accent:'rgba(255,255,255,.5)'}">${escapeHtml(p.name)}</div><b class="mt-1 block leading-none font-extrabold tabular-nums ${numClass}" style="color:${win?accent:'rgba(255,255,255,.84)'}">${text}</b></div>`;
        }).join('')}</div></div>`
      :(phone?`<div class="mt-4"><div class="text-[11px] font-bold tracking-[.18em] text-white/50 uppercase">Průměr za leg · na 3 šipky</div><b class="mt-1 block text-[clamp(72px,12vh,140px)] leading-none font-extrabold tabular-nums" style="color:${accent}">${phone}</b></div>`:'');
    const pips=(value,total,pulse)=>total>7?'':`<span class="flex items-center gap-1" aria-hidden="true">${Array.from({length:total},(_,n)=>{
      const on=n<value,newest=pulse&&value>0&&n===value-1;
      return `<i class="rounded-full ${newest&&!reduced?'live-pip':''}" style="width:${newest?10:8}px;height:${newest?10:8}px;background:${on?accent:'rgba(255,255,255,.15)'}"></i>`;
    }).join('')}</span>`;
    const cell=(value,total,pulse)=>`<span class="flex min-w-24 items-center justify-end gap-2">${pips(value,total,pulse)}<b class="min-w-6 text-right text-[clamp(22px,3.2vh,40px)] leading-none tabular-nums" style="color:${pulse?accent:'#fff'}">${value}</b></span>`;
    const rows=m.players.map((p,i)=>{
      const win=i===c.winner;
      const avg=!hasEach?'':`<span class="min-w-[4.2rem] text-right text-[clamp(22px,3.2vh,40px)] leading-none font-extrabold tabular-nums" style="color:${win?accent:'#fff'}">${mined[i]==null?'—':mined[i].toFixed(1)}</span>`;
      return `<div class="flex items-center gap-3 px-4 py-3 ${i?'border-t border-white/10':''}">${face(p.name,portrait(p),'size-10 text-sm text-white',`style="background:${playerColor(i)}"`)}<span class="min-w-0 flex-1 truncate text-[clamp(15px,1.8vh,22px)] ${win?'font-semibold text-white':'text-white/70'}">${escapeHtml(p.name)}</span>${avg}${c.playsSets?cell(c.sets[i]||0,c.setSlots,win&&c.setJustWon):''}${cell(c.legs[i]||0,c.legSlots,win)}</div>`;
    }).join('');
    const heads=(c.playsSets||hasEach)?`<div class="flex items-center gap-3 px-4 pt-3 text-[10px] font-bold tracking-wide text-white/45 uppercase"><span class="flex-1"></span>${hasEach?'<span class="min-w-[4.2rem] text-right">Za leg</span>':''}${c.playsSets?'<span class="min-w-24 text-right">Sety</span>':''}<span class="min-w-24 text-right">Legy</span></div>`:'';
    const checkout=c.isCheckout&&c.checkoutScore>0?`<div class="rounded-[22px] bg-white/[.07] px-4 py-5 text-center"><div class="text-[11px] font-bold tracking-[.14em] text-white/55 uppercase">Checkout</div><div class="mt-1 text-[clamp(52px,8vh,92px)] leading-none font-extrabold tabular-nums" style="color:${accent}">${c.checkoutScore}</div>${c.checkoutDarts.length?`<div class="mt-3 flex flex-wrap justify-center gap-2">${c.checkoutDarts.map(d=>`<span class="rounded-full bg-white/10 px-3 py-1.5 text-sm font-semibold tabular-nums">${escapeHtml(d)}</span>`).join('')}</div>`:''}</div>`:'';
    const mark=face(name,portrait(m.players[c.winner]),`${averageBoard?'size-[clamp(64px,9vh,104px)] text-3xl':'size-[clamp(88px,14vh,148px)] text-4xl'} text-white`,`style="background:${accent}24;box-shadow:0 0 0 6px ${accent}24"`);
    const hero=`<section class="flex min-h-[280px] flex-col overflow-y-auto rounded-[22px] px-6 py-6 text-center lg:h-full 2xl:rounded-[32px]" style="background:radial-gradient(ellipse at top, ${accent}73, #0e1a14 68%)"><div class="m-auto flex w-full flex-col items-center"><div class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold" style="color:${accent};background:${accent}29">${c.matchFinished?trophy:''}${escapeHtml(badge)}</div>${averageBoard}<div class="relative mt-5 w-fit">${mark}${c.matchFinished?`<span class="absolute -right-1 -bottom-1 grid size-9 place-items-center rounded-full text-[#0b1a13]" style="background:${accent}">${trophy}</span>`:''}</div><h2 class="mt-4 text-[clamp(32px,4.6vh,56px)] leading-none font-extrabold">${escapeHtml(name)}</h2><p class="mt-1 text-[clamp(16px,2.2vh,26px)] text-white/65">${outcome}</p></div></section>`;
    const side=`<aside class="match-glass flex min-h-0 flex-col justify-center gap-4 overflow-y-auto rounded-[22px] p-4 lg:h-full lg:[scrollbar-width:none] 2xl:rounded-[32px] 2xl:p-5">${checkout}<div class="overflow-hidden rounded-[20px] bg-white/[.07]">${heads}${rows}</div></aside>`;
    return `<div class="${stageGrid} bg-[#0e1a14]">${hero}${side}</div>`;
  };
  const resultView=m=>{
    const winner=Number.isInteger(m.winner)?m.winner:null;
    const name=winner!=null?m.players[winner].name:'Vyrovnaná hra';
    const playsSets=m.setsToWin>1;
    const order=m.players.map((_,i)=>i).sort((a,b)=>{
      if(winner===a) return -1;
      if(winner===b) return 1;
      if(playsSets&&m.players[a].sets!==m.players[b].sets) return m.players[b].sets-m.players[a].sets;
      return m.players[b].legs-m.players[a].legs;
    });
    const line=m.players.map((p,i)=>{
      const primary=playsSets?p.sets:p.legs;
      const word=playsSets?czWord(primary,'set','sety','setů'):czWord(primary,'leg','legy','legů');
      return `<div class="flex min-w-0 flex-1 flex-col items-center gap-1">${face(p.name,portrait(p),'size-11 text-base text-white','style="background:rgba(255,255,255,.08)"')}<b class="text-[clamp(40px,6vh,72px)] leading-none font-extrabold tabular-nums" style="color:${winner===i?MC.amber:'#fff'}">${primary}</b><span class="text-[11px] font-bold tracking-wide text-white/45 uppercase">${word}</span><span class="max-w-full truncate text-sm text-white/70">${escapeHtml(p.name)}</span></div>${i<m.players.length-1?'<span class="self-center px-1 text-3xl font-bold text-white/30">:</span>':''}`;
    }).join('');
    const chip=(value,label)=>`<span class="flex flex-col items-center gap-1 rounded-2xl bg-white/[.06] px-2 py-3"><b class="text-[clamp(20px,2.6vh,32px)] leading-none font-extrabold tabular-nums">${value}</b><span class="text-center text-[10px] font-bold tracking-wide text-white/45 uppercase">${label}</span></span>`;
    const cards=order.map(i=>{
      const p=m.players[i];
      const visits=(m.visits||[]).filter(v=>v.player===i);
      const darts=visits.reduce((n,v)=>n+(v.darts||[]).length,0);
      const best=visits.reduce((n,v)=>Math.max(n,v.bust?0:+v.score||0),0);
      const checks=visits.filter(v=>v.checkout&&!v.bust);
      const checkout=checks.reduce((n,v)=>Math.max(n,+v.score||0),0);
      const n180=visits.filter(v=>!v.bust&&+v.score===180).length;
      const busts=visits.filter(v=>v.bust).length;
      const win=winner===i;
      const avg=m.mode==='x01'?formatAverage(liveAverage(m,p,i)):null;
      const stats=m.mode==='x01'
        ?chip(best,'Nejlepší kolo')+chip(checkout||'—','Checkout')+chip(n180,'180')+chip(busts,'Přehozy')+chip(darts,'Šipky')+chip(checks.length,'Zavření')
        :chip(escapeHtml(String(p.score)),'Skóre')+chip(visits.length,'Kola')+chip(darts,'Šipky');
      const record=playsSets?`${cz(p.sets,'set','sety','setů')} · ${cz(p.legs,'leg','legy','legů')}`:cz(p.legs,'leg','legy','legů');
      return `<article class="rounded-[22px] p-4 ${win?'bg-white/[.07] ring-1 ring-[#ff991a]/40':'bg-white/[.05]'}"><div class="flex items-center gap-3">${face(p.name,portrait(p),'size-11 text-base text-white','style="background:rgba(255,255,255,.08)"')}<div class="min-w-0 flex-1"><div class="flex items-center gap-2"><b class="truncate text-lg">${escapeHtml(p.name)}</b>${win?`<span class="text-[#ff991a]">${trophy}</span>`:''}</div><div class="text-sm text-white/55">${record}${darts?` · ${cz(darts,'šipka','šipky','šipek')}`:''}</div></div>${avg!=null?`<div class="text-right"><b class="block text-3xl leading-none font-extrabold text-[#4dd984] tabular-nums">${avg}</b><span class="text-xs text-white/45">průměr</span></div>`:''}</div><div class="mt-4 grid grid-cols-3 gap-2">${stats}</div></article>`;
    }).join('');
    const hero=winner!=null
      ?`<div class="relative mx-auto w-fit">${face(name,portrait(m.players[winner]),'size-[clamp(88px,14vh,148px)] text-4xl text-white','style="background:rgba(255,153,26,.16);box-shadow:0 0 0 3px #ff991a"')}<span class="absolute -right-1 -bottom-1 grid size-9 place-items-center rounded-full bg-[#ff991a] text-[#0b1a13]">${trophy}</span></div>`
      :`<span class="grid size-24 place-items-center rounded-full bg-white/10 text-4xl font-bold text-white/70">=</span>`;
    const spot=`<section class="flex min-h-[280px] flex-col items-center justify-center rounded-[22px] px-6 py-8 text-center lg:h-full 2xl:rounded-[32px]" style="background:radial-gradient(ellipse at top, rgba(255,153,26,.45), #0e1a14 68%)">${hero}<div class="mt-5 text-sm font-semibold text-[#ff991a]">${winner!=null?'Vítěz zápasu':'Remíza'}</div><h2 class="mt-1 text-[clamp(40px,6vh,76px)] leading-none font-extrabold">${escapeHtml(name)}</h2><p class="mt-2 text-sm text-white/55">${escapeHtml([m.mode==='x01'?'X01':m.mode==='cricket'?'Cricket':m.mode==='aroundClock'?'Kolem hodin':'Count Up',m.title].filter(Boolean).join(' · '))}</p><div class="mx-auto mt-6 flex w-full max-w-xl items-center justify-center">${line}</div></section>`;
    const side=`<aside class="match-glass flex min-h-0 flex-col gap-3 overflow-y-auto rounded-[22px] p-4 lg:h-full lg:[scrollbar-width:none] 2xl:rounded-[32px] 2xl:p-5"><h3 class="shrink-0 text-xs font-bold tracking-wider text-white/55 uppercase">Hráči</h3><div class="flex flex-col gap-3">${cards}</div></aside>`;
    return `<div class="${stageGrid} bg-[#0e1a14]">${spot}${side}</div>`;
  };
  let cover={key:'',timer:0};
  const hideCover=()=>{
    clearTimeout(cover.timer);
    cover={key:'',timer:0};
    const el=$('#live-cover');
    if(!el) return;
    el.hidden=true;
    el.dataset.key='';
    el.innerHTML='';
    $('#live-board')?.removeAttribute('aria-hidden');
  };
  const showCover=(key,html)=>{
    const el=$('#live-cover');
    if(!el) return;
    if(el.dataset.key===key&&!el.hidden) return;
    el.dataset.key=key;
    el.innerHTML=html;
    el.hidden=false;
    $('#live-board')?.setAttribute('aria-hidden','true');
  };
  const paintCover=(m,fromLive)=>{
    if(!$('#live-cover')) return;
    if(!m){hideCover();return}
    if(m.status==='live'&&m.paused){
      clearTimeout(cover.timer);
      cover={key:'',timer:0};
      showCover('p:'+m.id+':'+m.seq,pauseView(m));
      return;
    }
    const ceremony=ceremonyOf(m);
    const photos=m.players.map(p=>portrait(p)?1:0).join('');
    if(m.status==='finished'){
      const known=cover.key==='c:'+m.id||cover.key==='r:'+m.id;
      if(!known){
        clearTimeout(cover.timer);
        if(fromLive&&ceremony){
          cover.key='c:'+m.id;
          cover.timer=setTimeout(()=>{
            if(cover.key!=='c:'+m.id) return;
            cover.key='r:'+m.id;
            if(current&&current.id===m.id&&current.status==='finished') paintCover(current,false);
          },4500);
        }else cover.key='r:'+m.id;
      }
      const phase=cover.key.startsWith('c:')?'ceremony':'result';
      if(phase==='ceremony'&&ceremony) showCover('c:'+m.id+':'+photos+':'+legAvgSig(m),ceremonyView(m,ceremony));
      else showCover('r:'+m.id+':'+photos,resultView(m));
      return;
    }
    clearTimeout(cover.timer);
    cover={key:'',timer:0};
    if(ceremony) showCover('l:'+m.id+':'+m.set+':'+m.leg+':'+ceremony.winner+':'+photos+':'+legAvgSig(m),ceremonyView(m,ceremony));
    else hideCover();
  };

  // Než padne první šipka dalšího legu, průměr toho předchozího zůstane pod scoreboardem.
  const lastLegBar=m=>{
    if(m.mode!=='x01'||m.status!=='live'||m.paused||m.winner!=null) return '';
    if((m.currentDarts||[]).length||ceremonyOf(m)) return '';
    const started=withLegs(m,m.visits||[]).some(v=>+v.leg===+m.leg&&+v.set===(m.set||1));
    if(started) return '';
    const prev=previousLeg(m);
    if(!prev||prev.avgs.every(n=>n==null)) return '';
    const title=(m.setsToWin>1?`Set ${prev.set} · `:'')+`Leg ${prev.leg}`;
    const bits=m.players.map((p,i)=>{
      const n=prev.avgs[i];
      const win=i===prev.winner;
      return `<span class="flex min-w-0 items-center gap-[.35em]"><i class="size-[.35em] shrink-0 rounded-full" style="background:${playerColor(i)}" aria-hidden="true"></i><span class="max-w-[8em] truncate font-semibold text-white/70" style="font-size:.42em">${escapeHtml(p.name)}</span><b class="leading-none font-extrabold tabular-nums" style="color:${win?playerColor(i):'#fff'}">${n==null?'—':n.toFixed(1)}</b></span>`;
    }).join('');
    return `<div class="match-glass flex flex-wrap items-center justify-center gap-x-[.8em] gap-y-1 rounded-[14px] px-[.55em] py-[.35em] text-[clamp(28px,4.2vh,64px)] 2xl:rounded-[20px]" aria-label="Průměr za předchozí leg"><span class="font-bold tracking-[.14em] text-white/45 uppercase" style="font-size:.34em">${escapeHtml(title)} · průměr</span>${bits}</div>`;
  };

  const paintBadge=m=>{
    const badge=$('#live-badge');
    const base='inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-bold tracking-wider uppercase 2xl:text-xs ';
    if(!m){badge.className=base+'bg-white/10 text-white/60';badge.textContent='Bez zápasu';return}
    if(m.status==='live'&&m.paused){badge.className=base+'bg-[#ff991a] text-[#0b1a13]';badge.textContent='Pauza';return}
    const finished=m.status==='finished';
    badge.className=base+(finished?'bg-[#21cc7d] text-[#0b1a13]':'bg-[#ff5233] text-white');
    badge.innerHTML=finished?'Konec':'<i class="size-1.5 animate-pulse rounded-full bg-white"></i>Živě';
  };

  const paintPage=(m,fromLive=false)=>{
    const board=$('#live-board'),empty=$('#live-empty');
    paintBadge(m);
    if(!m){
      board.hidden=true;empty.hidden=false;$("#live-players").dataset.key="";
      $('#live-meta').textContent='';      $('#live-title').textContent='Živý zápas';
      bindClock(null);
      hideCover();
      return;
    }
    bindClock(m);
    const finished=m.status==='finished';
    board.hidden=false;empty.hidden=true;
    const started=new Date(m.startedAt);
    $('#live-meta').textContent=[m.title,progress(m),'začátek '+started.toLocaleTimeString('cs-CZ',{hour:'2-digit',minute:'2-digit'})].filter(Boolean).join(' · ');
    $('#live-title').textContent=matchup(m);
    $('#live-progress').innerHTML=progressStrip(m);
    paintPlayers(m);
    $('#live-strip').innerHTML=(m.mode==='cricket'&&m.numbers.length?cricketCard(m):'')+(finished?'':lastLegBar(m)+throwStrip(m));
    const box=$('#live-visits');
    const nearTop=box.scrollTop<48;
    const height=box.scrollHeight,top=box.scrollTop;
    box.innerHTML=visitLog(m,finished);
    box.scrollTop=nearTop?0:top+(box.scrollHeight-height);
    paintCover(m,fromLive);
  };

  let watchedLive=false,reloadQueued=false,lastEvent=0,pulling=false,source=null;
  const paint=m=>{
    const fromLive=!!(current&&m&&current.id===m.id&&current.status==='live'&&m.status==='finished');
    current=m;paintBanner(m);if(livePage)paintPage(m,fromLive);
    if(!liveHero)return;
    const finished=m?.status==='finished';
    // Dohraný zápas už je v Posledních hrách, výsledek ukážeme jen při sledování konce
    if(finished&&!watchedLive){paintHero(null);return}
    if(m&&!finished)watchedLive=true;
    paintHero(m);
    if(finished&&!reloadQueued&&liveHero.hasAttribute('data-reload-on-finish')){reloadQueued=true;setTimeout(()=>location.reload(),6000)}
  };
  const apply=m=>{
    if(m&&current&&m.id===current.id&&m.seq<current.seq) return;
    lastEvent=Date.now();
    if(m&&current&&liveStamp(m)===liveStamp(current)){
      current=m;
      if(livePage){bindClock(m);paintBadge(m)}
      return;
    }
    paint(m);
  };
  const markWaiting=()=>{
    const badge=$('#live-badge');
    if(!badge) return;
    badge.className='inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[10px] font-bold tracking-wider text-white/60 uppercase 2xl:text-xs';
    badge.textContent=current?'Obnovuji spojení…':'Připojuji…';
  };
  const pull=async()=>{
    if(!livePage||pulling||!liveBanner.dataset.state||document.hidden) return;
    pulling=true;
    try{
      const response=await fetch(liveBanner.dataset.state,{cache:'no-store',credentials:'same-origin',headers:{Accept:'application/json'}});
      if(!response.ok) return;
      const data=await response.json();
      apply(data.match??null);
    }catch{}
    finally{pulling=false}
  };
  const openStream=()=>{
    if(typeof EventSource==='undefined') return;
    if(source){source.onerror=null;source.close()}
    source=new EventSource(liveBanner.dataset.stream);
    source.onmessage=e=>{try{apply(JSON.parse(e.data).match??null)}catch{}};
    source.onopen=()=>{if(livePage)paintBadge(current)};
    source.onerror=()=>{
      if(livePage&&Date.now()-lastEvent>2000) markWaiting();
      if(livePage) pull();
      if(source.readyState===EventSource.CLOSED) setTimeout(openStream,700);
    };
  };
  openStream();
  if(livePage){
    pull();
    setInterval(()=>{if(!document.hidden) pull()},1000);
    document.addEventListener('visibilitychange',()=>{if(!document.hidden){pull();if(!source||source.readyState===EventSource.CLOSED) openStream()}});
    window.addEventListener('online',()=>{pull();if(!source||source.readyState===EventSource.CLOSED) openStream()});
    const fs=$('[data-live-fullscreen]'),page=document.documentElement;
    if(fs&&page.requestFullscreen){
      fs.onclick=()=>document.fullscreenElement?document.exitFullscreen():page.requestFullscreen().catch(()=>{});
      document.addEventListener('fullscreenchange',()=>{
        const on=!!document.fullscreenElement;
        $('[data-live-fullscreen-label]',fs).textContent=on?'Ukončit':'Celá obrazovka';
        fs.title=on?'Ukončit celou obrazovku':'Celá obrazovka';
      });
    }else if(fs)fs.hidden=true;
  }
}

const visibilityCopy={private:'Kamarádi uvidí jen jméno a fotku. Průměry, zápasy ani vzájemná bilance se jim neukážou.',public:'Kamarádi uvidí tvoje statistiky, průměry i vzájemné zápasy.'};
function paintAccountVisibility(value){
  const box=$('#account-visibility');
  if(!box)return;
  const next=value==='private'?'private':'public';
  box.dataset.value=next;
  $$('[data-visibility]',box).forEach(btn=>{
    const on=btn.dataset.visibility===next;
    btn.classList.toggle('active',on);
    btn.setAttribute('aria-pressed',on?'true':'false');
  });
  const copy=$('#visibility-copy');
  if(copy)copy.textContent=visibilityCopy[next];
}
if($('#account-visibility')){
  paintAccountVisibility($('#account-visibility').dataset.value);
  $('#account-visibility').addEventListener('click',async ev=>{
    const btn=ev.target.closest('[data-visibility]');
    const box=$('#account-visibility');
    if(!btn||!currentUser||btn.dataset.visibility===box.dataset.value)return;
    const next=btn.dataset.visibility;
    const previous=box.dataset.value;
    paintAccountVisibility(next);
    box.setAttribute('aria-busy','true');
    $$('[data-visibility]',box).forEach(el=>{el.disabled=true});
    let res;
    try{res=await api('/app/settings/visibility',{visibility:next})}catch{res={ok:false,message:'Server je teď nedostupný. Zkus to za chvíli.'}}
    box.removeAttribute('aria-busy');
    $$('[data-visibility]',box).forEach(el=>{el.disabled=false});
    if(!res.ok){paintAccountVisibility(previous);toast(res.message||'Viditelnost se nepodařilo uložit.');return}
    applyServerUser(res.user||{visibility:next});
    toast(next==='private'?'Účet je soukromý. Kamarádi statistiky neuvidí.':'Účet je veřejný. Kamarádi statistiky uvidí.');
  });
}
