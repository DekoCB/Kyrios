<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kyrios — Iluminación</title>
<meta name="description" content="Kyrios: luminarias de diseño para proyectos residenciales y comerciales.">
<link rel="icon" href="{{ asset('img/favicon-kyrios.png') }}">
<link rel="preload" href="{{ asset('fonts/landing/inter-tight.woff2') }}" as="font" type="font/woff2" crossorigin>
<style>
@font-face{font-family:'Inter';src:url('{{ asset('fonts/landing/inter.woff2') }}') format('woff2');font-weight:100 900;font-display:block}
@font-face{font-family:'Inter Tight';src:url('{{ asset('fonts/landing/inter-tight.woff2') }}') format('woff2');font-weight:800;font-display:block}
:root{--bg:#F6F1EC;--ink:#21170F}
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;overflow:hidden;background:var(--bg);color:var(--ink);font-family:'Inter',system-ui,sans-serif;-webkit-font-smoothing:antialiased}
#stage{position:fixed;inset:0;overflow:hidden}
#track{position:absolute;left:0;top:0;width:100%;will-change:transform}
.sec{position:relative;width:100%;height:100vh;height:100lvh;overflow:hidden}
.abs{position:absolute}
.logo{display:block}
.nav a{position:absolute;color:var(--ink);text-decoration:none;font-weight:450;white-space:nowrap}
.soc{position:absolute;display:flex}
.soc svg{display:block}
.giant{position:absolute;white-space:nowrap;font-family:'Inter Tight',sans-serif;font-weight:800;letter-spacing:-.045em;line-height:1.16;color:var(--ink);pointer-events:none}
.giant .strip{position:absolute;top:0;height:100%;overflow:hidden}
.giant .strip span{position:absolute;top:0;display:block;will-change:transform}
.giant .ghost{visibility:hidden;display:inline-block}
.price{font-weight:700;letter-spacing:-.02em;white-space:nowrap}
.copy p{font-weight:400}
.btn{position:absolute;display:flex;align-items:center;justify-content:space-between;border:1.5px solid var(--ink);color:var(--ink);text-decoration:none;font-weight:700;letter-spacing:-.01em;background:transparent;cursor:pointer;transition:background .25s,color .25s}
.btn:hover{background:var(--ink);color:var(--bg)}
.btn svg{display:block}
.lamp{position:absolute;background-repeat:no-repeat}
.lamp::before{content:'';position:absolute;bottom:calc(100% - 2px);height:3000px;left:var(--cx);width:var(--cw);transform:translateX(-50%);background:var(--cc)}
html.port .soc{display:none}
html.port .lamp::before,html.port .line-art::before{-webkit-mask-image:linear-gradient(to bottom,transparent var(--ft),#000 calc(var(--ft) + 50px));mask-image:linear-gradient(to bottom,transparent var(--ft),#000 calc(var(--ft) + 50px))}
.specs-l{font-weight:700;white-space:nowrap}
.bul{position:absolute}
.bul::before{content:'';position:absolute;border-radius:50%;background:var(--ink)}
.head{font-weight:600;letter-spacing:-.025em;white-space:nowrap}
.line-art{position:absolute}
.line-art svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
.line-art::before{content:'';position:absolute;bottom:calc(100% - 1px);height:3000px;left:50%;width:var(--lw);transform:translateX(-50%);border-left:var(--lt) solid var(--ink);border-right:var(--lt) solid var(--ink)}
.line-art path,.line-art ellipse,.line-art line,.line-art rect{fill:none;stroke:var(--ink);stroke-linecap:round;stroke-linejoin:round}
html:not(.ready) .intro-hide{opacity:0}
@media (prefers-reduced-motion:reduce){html:not(.ready) .intro-hide{opacity:1}}
</style>
</head>
<body>
<div id="stage">
<div id="track">

@php
    $logo = '<svg class="abs logo" data-k="logo" viewBox="0 0 24 22"><path d="M12 0 24 10H0Z M12 9 24 19H0Z" fill="#21170F"/></svg>';
    $nav = '<nav class="nav"><a href="'.route('login').'" data-k="n1">Catálogo</a><a href="#" data-k="n2">Nosotros</a><a href="'.route('login').'" data-k="n3">Ingresar</a></nav>';
    $arrow = '<svg viewBox="0 0 16 16"><path d="M2 8h11M9 4l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>';
@endphp

<!-- 1 inicio -->
<section class="sec" id="s0" data-sec="0">
  <svg class="abs logo intro-hide ui0" data-k="logo" viewBox="0 0 24 22"><path d="M12 0 24 10H0Z M12 9 24 19H0Z" fill="#21170F"/></svg>
  <nav class="nav intro-hide ui0"><a href="{{ route('login') }}" data-k="n1">Catálogo</a><a href="#" data-k="n2">Nosotros</a><a href="{{ route('login') }}" data-k="n3">Ingresar</a></nav>
  <div class="soc intro-hide ui0" data-k="soc"></div>
  <div class="lamp intro-hide" data-k="L1" data-q="3"></div>
  <div class="lamp intro-hide" data-k="L4" data-q="1"></div>
  <div class="giant" data-k="w0" data-text="kyrios"></div>
  <div class="lamp intro-hide" data-k="L2" data-q="2"></div>
  <div class="lamp intro-hide" data-k="L3" data-q="0"></div>
  <div class="abs price intro-hide ui1" data-k="price">LED</div>
  <div class="abs copy intro-hide ui1" data-k="copy0"><p>Luminarias de diseño para dar calidez a cada espacio, con acabados cuidados, luz suave y un catálogo pensado para proyectos residenciales y comerciales.</p></div>
  <a href="{{ route('login') }}" class="btn intro-hide ui0" data-k="btn0"><span>Ingresar</span>{!! $arrow !!}</a>
</section>

<!-- 2 concepto -->
<section class="sec" id="s1" data-sec="1">
  {!! $logo !!}
  {!! $nav !!}
  <div class="soc" data-k="soc"></div>
  <div class="lamp" data-k="B1" data-q="3"></div>
  <div class="lamp" data-k="B2" data-q="2"></div>
  <div class="lamp" data-k="C" data-img="b"></div>
  <div class="abs copy" data-k="copy1"><p>Kyrios reúne luminarias que destilan la luz a lo esencial, buscando el equilibrio entre forma, material y atmósfera.</p><p>Cada pieza se selecciona para espacios actuales, con variantes de acabado y tamaño que se adaptan a cada proyecto.</p></div>
  <div class="giant" data-k="w1" data-text="concepto"></div>
</section>

<!-- 3 especificaciones -->
<section class="sec" id="s2" data-sec="2">
  {!! $logo !!}
  {!! $nav !!}
  <div class="soc" data-k="soc"></div>
  <div class="abs copy" data-k="copy2"><p>Trabajamos con catálogos por temporada y una gama amplia de luminarias LED, con la información técnica de cada producto a la mano para que elegir sea simple.</p></div>
  <a href="{{ route('login') }}" class="btn" data-k="btn2"><span>Ingresar</span>{!! $arrow !!}</a>
  <div class="abs specs-l" data-k="specsL">Info</div>
  <div class="bul" data-k="b1">Luminarias LED<br>de bajo consumo</div>
  <div class="bul" data-k="b2">Variantes de<br>acabado y tamaño</div>
  <div class="bul" data-k="b3">Catálogos por<br>temporada</div>
  <div class="bul" data-k="b4">Proyectos residenciales<br>y comerciales</div>
  <div class="bul" data-k="b5">Ficha técnica<br>de cada producto</div>
  <div class="bul" data-k="b6">Atención<br>personalizada</div>
  <div class="lamp" data-k="X" data-img="c"></div>
</section>

<!-- 4 cierre -->
<section class="sec" id="s3" data-sec="3">
  {!! $logo !!}
  {!! $nav !!}
  <div class="soc" data-k="soc"></div>
  <div class="abs head" data-k="head">Ilumina tu próximo proyecto</div>
  <a href="{{ route('login') }}" class="btn" data-k="btn3"><span>Ingresar</span>{!! $arrow !!}</a>
  <div class="line-art" data-k="LA"><svg viewBox="0 0 306 300"></svg></div>
  <div class="line-art" data-k="LB"><svg viewBox="0 0 306 300"></svg></div>
  <div class="giant" data-k="w3" data-text="catálogo"></div>
</section>

</div>
</div>

<script>
(()=>{
const RM = matchMedia('(prefers-reduced-motion: reduce)').matches;
const IMG = {
  a: @json(asset('img/landing/a.webp')),
  b: @json(asset('img/landing/b.webp')),
  c: @json(asset('img/landing/c.webp'))
};
const CROP = {
  q0:{img:'a',x:76,  y:4,   w:872,h:849, nat:2048,cx:.501,cw:.0298,cc:'#c88f6f'},
  q1:{img:'a',x:1100,y:4,   w:872,h:849, nat:2048,cx:.501,cw:.0298,cc:'#d58767'},
  q2:{img:'a',x:76,  y:1028,w:872,h:849, nat:2048,cx:.501,cw:.0298,cc:'#715849'},
  q3:{img:'a',x:1100,y:1028,w:872,h:849, nat:2048,cx:.501,cw:.0298,cc:'#ccbcaa'},
  b: {img:'b',x:230, y:0,   w:1515,h:1294,nat:2048,cx:.528,cw:.0284,cc:'#c58159'},
  c: {img:'c',x:72,  y:0,   w:1212,h:1956,nat:1360,cx:.5,  cw:.0305,cc:'#775540'}
};

// Marcos de diseño: horizontal 1440x810, vertical 390x844
const L = {
  land:{ W:1440, H:810,
    logo:[60,36,24], nav:[[144,34],[240,34],[342,34],17], soc:[1288,38,20,26],
    s0:{ w0:[48,424,640], L1:[1076,259,302], L2:[877,443,314], L4:[1220,620,320], L3:[768,783,375],
         price:[58,505,0,28], copy0:[190,508,330,17,26], btn0:[190,662,178,48,18] },
    s1:{ C:[455,576,550], B1:[1175,190,330,14], B2:[1425,905,470,18], copy1:[822,199,372,17,27], w1:[36,756,1022] },
    s2:{ copy2:[133,175,420,18,27], btn2:[133,355,182,48,18], specsL:[55,540,0,18],
         b1:[147,540,170,16,24], b2:[333,540,170,16,24], b3:[538,540,170,16,24],
         b4:[147,652,170,16,24], b5:[333,652,170,16,24], b6:[538,652,170,16,24], X:[997,790,447] },
    s3:{ head:[108,128,0,46], btn3:[109,222,172,48,18], LA:[909,330,306,52], LB:[1202,234,228,52], w3:[44,700,1024] }
  },
  port:{ W:390, H:844,
    logo:[20,22,20], nav:[[64,22],[130,22],[196,22],13], soc:[300,24,16,22],
    s0:{ w0:[16,530,358], L1:[318,150,104], L2:[200,240,128], L4:[332,322,112], L3:[218,424,172],
         price:[20,570,0,22], copy0:[20,610,350,15,22], btn0:[20,722,156,44,16] },
    s1:{ C:[225,372,300], B1:[338,110,150,10], B2:[392,800,210,12], copy1:[20,410,350,14,21], w1:[12,790,366] },
    s2:{ copy2:[20,452,350,14,21], btn2:[20,560,156,44,15], specsL:[20,642,0,15],
         b1:[34,672,100,12,17], b2:[154,672,100,12,17], b3:[274,672,100,12,17],
         b4:[34,740,100,12,17], b5:[154,740,100,12,17], b6:[274,740,100,12,17], X:[250,428,196] },
    s3:{ head:[20,440,0,24], btn3:[20,492,156,44,15], LA:[292,380,170,40], LB:[226,205,90,40], w3:[12,700,366] }
  }
};

const $ = (s,r=document)=>r.querySelector(s), $$ = (s,r=document)=>[...r.querySelectorAll(s)];
const secs = $$('.sec'), track = $('#track');
let LY, X=1, Y=1, S=1, VH = innerHeight;

const SOC = '<svg viewBox="0 0 20 20"><rect x="1.5" y="1.5" width="17" height="17" rx="5" fill="#21170F"/><rect x="5.5" y="5.5" width="9" height="9" rx="4.5" fill="none" stroke="#F6F1EC" stroke-width="1.7"/><circle cx="14.6" cy="5.4" r="1" fill="#F6F1EC"/></svg>'
 + '<svg viewBox="0 0 20 20"><path d="M19 4.4c-.7.3-1.4.5-2.1.6.8-.5 1.3-1.2 1.6-2-.7.4-1.5.7-2.3.9a3.7 3.7 0 0 0-6.3 3.3C6.8 7.1 4.1 5.7 2.3 3.5c-1 1.7-.5 3.8 1.1 4.9-.6 0-1.2-.2-1.7-.5 0 1.8 1.3 3.3 3 3.6-.5.2-1.1.2-1.7.1.5 1.5 1.9 2.5 3.5 2.6A7.4 7.4 0 0 1 1 15.7 10.4 10.4 0 0 0 17 6.4v-.5c.8-.4 1.5-1 2-1.5Z" fill="#21170F"/></svg>'
 + '<svg viewBox="0 0 20 20"><rect x="1.5" y="1.5" width="17" height="17" rx="4" fill="#21170F"/><path d="M13.4 18.5v-6.1h2l.3-2.4h-2.3V8.6c0-.7.2-1.1 1.2-1.1h1.2V5.3a16 16 0 0 0-1.8-.1c-1.8 0-3 1.1-3 3.1V10h-2v2.4h2v6.1Z" fill="#F6F1EC"/></svg>';
$$('.soc').forEach(e=>e.innerHTML = SOC);

function drawLine(svg){
  svg.innerHTML =
    '<line x1="151" y1="-1" x2="151" y2="88"/><line x1="155" y1="-1" x2="155" y2="88"/>' +
    '<path d="M145 88 h16 l2 12 h-20 Z"/>' +
    '<path d="M6 262 C 6 170, 70 100, 153 100 C 236 100, 300 170, 300 262"/>' +
    '<ellipse cx="153" cy="264" rx="149" ry="30"/><ellipse cx="153" cy="268" rx="138" ry="24"/>';
}
$$('.line-art svg').forEach(drawLine);

// Palabras gigantes: tiras verticales que se deslizan dentro de una máscara
const words = {};
function seeded(n){ let s = n*9301+49297; return ()=>((s = (s*9301+49297)%233280)/233280); }
function buildWord(el){
  const t = el.dataset.text; el.innerHTML = '<span class="ghost">'+t+'</span>';
  words[el.dataset.k] = { el, t, strips:[] };
}
$$('.giant').forEach(buildWord);
function splitWord(w){
  const el = w.el, gw = el.querySelector('.ghost').offsetWidth;
  el.querySelectorAll('.strip').forEach(s=>s.remove());
  const sw = Math.max(6, 26*S); const n = Math.ceil(gw/sw)+1; const rnd = seeded(w.t.length*7 + w.t.charCodeAt(0));
  w.strips = [];
  for (let i=0;i<n;i++){
    const s = document.createElement('div'); s.className = 'strip';
    s.style.left = (i*sw)+'px'; s.style.width = (sw+0.6)+'px';
    const sp = document.createElement('span'); sp.textContent = w.t; sp.style.left = (-i*sw)+'px';
    s.appendChild(sp); el.appendChild(s); w.strips.push({ sp, r: rnd() });
  }
  w.state && setWord(w, w.state);
}
function setWord(w, state){
  w.state = state;
  w.strips.forEach(s=>{ s.sp.getAnimations().forEach(a=>a.cancel()); s.sp.style.transform = state==='in' ? 'none' : state==='outUp' ? 'translateY(-105%)' : 'translateY(105%)'; });
}
function animWord(w, to, delay, dir){
  const up = 'translateY(-105%)', dn = 'translateY(105%)';
  const from = to==='in' ? (dir>0 ? dn : up) : 'none';
  const end  = to==='in' ? 'none' : (dir>0 ? up : dn);
  w.state = to==='in' ? 'in' : (dir>0 ? 'outUp' : 'outDown');
  w.strips.forEach(s=>{
    s.sp.getAnimations().forEach(a=>a.cancel());
    s.sp.style.transform = end;
    if (RM) return;
    s.sp.animate([{transform:from},{transform:end}], { duration:330, delay: delay + s.r*260,
      easing: to==='in' ? 'cubic-bezier(.22,.8,.3,1)' : 'cubic-bezier(.6,0,.8,.4)', fill:'backwards' });
  });
}

// ---------- maquetación ----------
function px(v){ return v+'px'; }
function placeText(el, a){
  el.style.left = px(a[0]*X); el.style.top = px(a[1]*Y);
  if (a[2]) el.style.width = px(a[2]*S);
  if (a[3]) el.style.fontSize = px(Math.max(11, a[3]*S));
  if (a[4]) el.style.lineHeight = px(Math.max(14, a[4]*S));
}
function placeLamp(el, a){
  const c = CROP[el.dataset.q!==undefined ? 'q'+el.dataset.q : el.dataset.img];
  const w = a[2]*S, k = w/c.w, h = c.h*k;
  el.style.width = px(w); el.style.height = px(h);
  el.style.left = px(a[0]*X - w/2); el.style.top = px(a[1]*Y - h);
  el.style.backgroundImage = 'url("'+IMG[c.img]+'")';
  el.style.backgroundSize = px(c.nat*k)+' auto';
  el.style.backgroundPosition = px(-c.x*k)+' '+px(-c.y*k);
  el.style.setProperty('--cx', (c.cx*100)+'%'); el.style.setProperty('--cw', px(Math.max(1.5, c.cw*w))); el.style.setProperty('--cc', c.cc);
  el.style.filter = a[3] ? 'blur('+(a[3]*S)+'px)' : '';
  el.dataset.base = a[1]*Y;
  el.style.setProperty('--ft', px(3000 - (a[1]*Y - h) + 58*Y));
}
function placeGiant(el, a){
  const g = el.querySelector('.ghost'); el.style.fontSize = '100px'; el.style.left = '0'; el.style.top = '0';
  const w0 = g.offsetWidth; const fs = 100 * a[2]*X / w0;
  el.style.fontSize = px(fs);
  el.style.left = px(a[0]*X); el.style.top = px(a[1]*Y - fs*1.05);
  el.dataset.fs = fs;
}
function layout(){
  VH = innerHeight; const port = innerWidth/innerHeight < 1.05 || innerWidth < 820;
  LY = port ? L.port : L.land; document.documentElement.classList.toggle('port', port);
  X = innerWidth/LY.W; Y = VH/LY.H; S = Math.min(X, Y);
  secs.forEach((sec,i)=>{
    sec.style.height = px(VH);
    const lg = sec.querySelector('[data-k=logo]'); lg.style.left = px(LY.logo[0]*X); lg.style.top = px(LY.logo[1]*Y); lg.style.width = px(LY.logo[2]*S);
    sec.querySelectorAll('.nav a').forEach((a,j)=>{ a.style.left = px(LY.nav[j][0]*X); a.style.top = px(LY.nav[j][1]*Y); a.style.fontSize = px(Math.max(12, LY.nav[3]*S)); });
    const so = sec.querySelector('.soc'); so.style.left = px(LY.soc[0]*X); so.style.top = px(LY.soc[1]*Y); so.style.gap = px((LY.soc[3]-LY.soc[2])*S);
    so.querySelectorAll('svg').forEach(s=>{ s.style.width = s.style.height = px(Math.max(16, LY.soc[2]*S)); });
    const cfg = LY['s'+i];
    for (const k in cfg){
      const el = sec.querySelector('[data-k="'+k+'"]'); if (!el) continue; const a = cfg[k];
      if (el.classList.contains('lamp')) placeLamp(el, a);
      else if (el.classList.contains('giant')) placeGiant(el, a);
      else if (el.classList.contains('line-art')){ const w = a[2]*S, h = w*300/306; el.style.width = px(w); el.style.height = px(h); el.style.left = px(a[0]*X - w/2); el.style.top = px(a[1]*Y - h*282/300); el.querySelector('svg').style.strokeWidth = (1.6*306/w)+'px'; el.style.setProperty('--lw', px(6*w/306)); el.style.setProperty('--lt', px(1.4)); el.style.setProperty('--ft', px(3000 - (a[1]*Y - h*282/300) + 58*Y)); }
      else if (el.classList.contains('btn')){ el.style.left = px(a[0]*X); el.style.top = px(a[1]*Y); el.style.width = px(Math.max(120, a[2]*S)); el.style.height = px(Math.max(40, a[3]*S)); el.style.fontSize = px(Math.max(14, a[4]*S)); el.style.padding = '0 '+px(Math.max(14,18*S)); el.querySelector('svg').style.width = px(Math.max(13, 16*S)); }
      else if (el.classList.contains('bul')){ placeText(el, a); el.style.setProperty('--d', px(Math.max(3, 4*S))); }
      else placeText(el, a);
    }
  });
  $$('.copy p+p').forEach(p=>p.style.marginTop = px(30*S));
  Object.values(words).forEach(splitWord);
  render();
}
const st = document.createElement('style');
st.textContent = '.bul::before{left:calc(var(--d)*-3.2);top:.62em;width:var(--d);height:var(--d)}';
document.head.appendChild(st);

// ---------- paso por secciones (1 gesto = 1 sección, 1,6 s easeInOutCubic) ----------
const N = secs.length; let pos = 0, idx = 0, busy = false, anim = null;
const ease = t => t<.5 ? 4*t*t*t : 1 - Math.pow(-2*t+2, 3)/2;
const DUR = 1600;
function render(){
  track.style.transform = 'translate3d(0,'+(-pos*VH)+'px,0)';
  const p0 = Math.min(1, Math.max(0, pos));
  ['L1','L2','L3','L4'].forEach(k=>{ const el = $('#s0 [data-k="'+k+'"]'); el.style.translate = '0 '+(-0.82*p0*VH)+'px'; });
}
function go(dir){
  const to = idx + dir; if (to<0 || to>=N){ return false; }
  const from = idx; idx = to; busy = true;
  const wFrom = words['w'+from], wTo = words['w'+to];
  if (wFrom) animWord(wFrom, 'out', RM?0:400, dir);
  if (wTo) animWord(wTo, 'in', RM?0:1100, dir);
  onEnter(to, dir);
  if (RM){ pos = to; render(); busy = false; return true; }
  const p0 = pos, t0 = performance.now();
  cancelAnimationFrame(anim);
  const tick = now=>{ const t = Math.min(1, (now-t0)/DUR); pos = p0 + (to-p0)*ease(t); render(); if (t<1) anim = requestAnimationFrame(tick); else { busy = false; } };
  anim = requestAnimationFrame(tick);
  return true;
}
function onEnter(i, dir){
  if (i===1){
    const w = words.w1.el; w.getAnimations().forEach(a=>a.cancel());
    if (!RM && dir>0) w.animate([{transform:'translateY('+(0.1*VH)+'px)'},{transform:'none'}], {duration:2400, delay:900, easing:'cubic-bezier(.2,.7,.3,1)', fill:'backwards'});
  }
  if (i===2){
    $$('#s2 .bul').forEach((b,j)=>{ b.getAnimations().forEach(a=>a.cancel()); if (!RM) b.animate([{opacity:0,transform:'translateY('+(14*S)+'px)'},{opacity:1,transform:'none'}], {duration:420, delay:1000+j*100, easing:'cubic-bezier(.2,.7,.3,1)', fill:'backwards'}); });
  }
  if (i===3 && !RM){
    const h = $('#s3 .head'); h.getAnimations().forEach(a=>a.cancel());
    h.animate([{opacity:0,transform:'translateY('+(10*S)+'px)'},{opacity:1,transform:'none'}], {duration:500, delay:600, easing:'cubic-bezier(.2,.7,.3,1)', fill:'backwards'});
  }
}

// rueda: un impulso = una sección; nunca se espera a que cese la rueda
const GAP = DUR + 50;
let lastStep = -1e9, pending = 0, pendTimer = 0, introDone = false;
function step(dir){
  if (!introDone) return;
  const wait = lastStep + GAP - performance.now();
  if (wait > 0){ pending = dir; clearTimeout(pendTimer); pendTimer = setTimeout(()=>{ const d = pending; pending = 0; if (d) step(d); }, wait); return; }
  if (go(dir)) lastStep = performance.now();
}
const wh = []; let lastEvt = -1e9, armed = true;
addEventListener('wheel', e=>{
  e.preventDefault();
  let d = Math.abs(e.deltaY) >= Math.abs(e.deltaX) ? e.deltaY : e.deltaX;
  if (e.deltaMode === 1) d *= 33; else if (e.deltaMode === 2) d *= innerHeight;
  const now = performance.now(), a = Math.abs(d), gap = now - lastEvt;
  lastEvt = now;
  if (a < 1) return;
  if (gap > 180){ wh.length = 0; armed = true; }
  const prev = wh.slice(-4);
  const avg = prev.length ? prev.reduce((s,x)=>s + x, 0)/prev.length : 0;
  wh.push(a); if (wh.length > 8) wh.shift();
  if (prev.length && a < prev[prev.length-1]*0.97) armed = true;
  const impulse = armed && (!prev.length || a > avg*1.35 + 2);
  if (impulse) armed = false;
  const sustained = prev.length >= 2 && a >= avg*0.98 && a >= 8 && performance.now() - lastStep >= GAP;
  if (impulse || sustained) step(d > 0 ? 1 : -1);
}, { passive:false });
addEventListener('keydown', e=>{
  if (['ArrowDown','PageDown',' '].includes(e.key)){ e.preventDefault(); step(1); }
  if (['ArrowUp','PageUp'].includes(e.key)){ e.preventDefault(); step(-1); }
});
let ty = 0, tOn = false;
addEventListener('touchstart', e=>{ ty = e.touches[0].clientY; tOn = true; }, { passive:true });
addEventListener('touchmove', e=>{ e.preventDefault(); if (!tOn) return; const dy = e.touches[0].clientY - ty; if (Math.abs(dy) > 40){ tOn = false; step(dy < 0 ? 1 : -1); } }, { passive:false });
addEventListener('touchend', ()=>{ tOn = false; });
$$('a[href="#"]').forEach(a=>a.addEventListener('click', e=>e.preventDefault()));

// ---------- intro ----------
function intro(){
  const w = words.w0, el = w.el;
  const fin = { left: el.offsetLeft, width: el.querySelector('.ghost').offsetWidth }, fs = +el.dataset.fs;
  const sc = 0.345;
  const cx = innerWidth/2 - (fin.left + fin.width*sc/2);
  const start = 'translate('+cx+'px,0) scale('+sc+')';
  el.style.transformOrigin = '0 '+(fs*1.05)+'px';
  setWord(w, 'outDown');
  const T0 = 200;
  animWord(w, 'in', T0, 1);
  el.animate([{transform:start},{transform:'none'}], {duration:1600, delay:1600, easing:'cubic-bezier(.65,0,.35,1)', fill:'backwards'});
  $$('#s0 .ui0').forEach(e=>e.animate([{opacity:0},{opacity:1}], {duration:300, delay:1600, easing:'linear', fill:'backwards'}));
  $$('#s0 .ui1').forEach(e=>e.animate([{opacity:0,transform:'translateY('+(10*S)+'px)'},{opacity:1,transform:'none'}], {duration:400, delay:2200, easing:'cubic-bezier(.2,.7,.3,1)', fill:'backwards'}));
  ['L1','L2','L4','L3'].forEach((k,j)=>{
    const lp = $('#s0 [data-k="'+k+'"]'); const r = lp.getBoundingClientRect();
    lp.animate([{transform:'translateY('+(-(r.bottom+40))+'px)'},{transform:'none'}], {duration:850, delay:2000+j*200, easing:'cubic-bezier(.33,1,.68,1)', fill:'backwards'});
  });
  document.documentElement.classList.add('ready');
  setTimeout(()=>{ introDone = true; }, 3300);
}

let rz; addEventListener('resize', ()=>{ clearTimeout(rz); rz = setTimeout(layout, 80); });
Promise.all([document.fonts.load('800 100px "Inter Tight"'), document.fonts.load('400 16px Inter'), document.fonts.load('700 16px Inter')]).then(()=>{
  layout();
  ['w1','w3'].forEach(k=>setWord(words[k], 'outDown'));
  setWord(words.w0, 'in');
  if (RM){ document.documentElement.classList.add('ready'); introDone = true; return; }
  intro();
});
setTimeout(()=>{ document.documentElement.classList.add('ready'); introDone = true; }, 6000);
})();
</script>
</body>
</html>
