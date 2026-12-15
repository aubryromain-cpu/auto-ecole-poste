(function(){
"use strict";
var $=function(s,r){return (r||document).querySelector(s)},$$=function(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s))};
var eur=function(n){return n.toLocaleString("fr-FR",{minimumFractionDigits:n%1?2:0,maximumFractionDigits:2})+" €"};
var T=window.TARIFS||{},H=window.HORAIRES||{semaine:{},fermetures:[]};
/* Sécurité : toute donnée dynamique (data/*.js, saisie utilisateur, URL) passe par esc() avant d'être insérée en HTML. */
function esc(t){return String(t==null?"":t).replace(/[&<>"'`]/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;","`":"&#96;"}[c]})}
var own=function(o,k){return Object.prototype.hasOwnProperty.call(o,k)};
var okPage=function(p){return /^[a-z0-9-]+\.html(#[a-z0-9-]+)?$/.test(p)?p:"tarifs.html"};/* liens internes uniquement : pas de redirection ouverte via les données */
var okTime=function(s){return typeof s==="string"&&/^([01]?\d|2[0-3]):[0-5]\d$/.test(s)};
var okDate=function(s){return typeof s==="string"&&/^\d{4}-\d{2}-\d{2}$/.test(s)};

/* densité d'affichage */
var dens=$("#dens");
if(dens)dens.addEventListener("click",function(){var d=document.documentElement.dataset.density==="large"?"compact":"large";document.documentElement.dataset.density=d;try{localStorage.setItem("aeDensity",d)}catch(e){}dens.setAttribute("aria-pressed",d==="large");dens.title=d==="large"?"Affichage large (cliquer pour compact)":"Affichage compact (cliquer pour large)"});
/* menu mobile */
$$(".menu nav a").forEach(function(a){a.addEventListener("click",function(){$(".menu").removeAttribute("open")})});
/* header qui se cache en descendant */
var top=$("header.top"),ly=0;
addEventListener("scroll",function(){var y=scrollY;if(top){top.classList.toggle("hide",y>ly&&y>400&&!$(".menu[open]"));}ly=y},{passive:true});
/* révélation */
var io=("IntersectionObserver" in window)?new IntersectionObserver(function(es){es.forEach(function(e){if(!e.isIntersecting)return;e.target.classList.add("in");io.unobserve(e.target);$$("[data-n]",e.target).forEach(count);if(e.target.dataset.n)count(e.target)})},{threshold:.15}):null;
$$(".rv,.tl").forEach(function(e){io?io.observe(e):e.classList.add("in")});
function count(el){var n=+el.dataset.n,s=el.dataset.s||"",t0=performance.now();(function f(t){var k=Math.min((t-t0)/1500,1);el.textContent=Math.round(n*(1-Math.pow(1-k,4)))+s;if(k<1)requestAnimationFrame(f)})(t0)}
$$(".chip b[data-n]").forEach(function(c){setTimeout(function(){count(c)},900)});

/* horaires, ouvert/fermé, fermetures exceptionnelles */
(function(){
  var fmt=new Intl.DateTimeFormat("fr-FR",{timeZone:H.tz||"Europe/Paris",year:"numeric",month:"2-digit",day:"2-digit",weekday:"short",hour:"numeric",minute:"numeric",hour12:false}).formatToParts(new Date());
  var g=function(t){return fmt.filter(function(p){return p.type===t})[0].value};
  var wd={"dim.":0,"lun.":1,"mar.":2,"mer.":3,"jeu.":4,"ven.":5,"sam.":6}[g("weekday")];
  var iso=g("year")+"-"+g("month")+"-"+g("day"),hr=(+g("hour"))+(+g("minute"))/60;
  var toH=function(s){var p=s.split(":");return +p[0]+(+p[1]||0)/60};
  var names=["dimanche","lundi","mardi","mercredi","jeudi","vendredi","samedi"];
  var fr=function(d){var p=d.split("-");return +p[2]+"/"+p[1]};
  var FER=(H.fermetures||[]).filter(function(f){return f&&okDate(f.du)&&okDate(f.au)});
  var closed=FER.filter(function(f){return iso>=f.du&&iso<=f.au})[0];
  var soon=FER.filter(function(f){if(f.du<=iso)return false;var dd=(new Date(f.du)-new Date(iso))/864e5;return dd<=21})[0];
  var al=$("#alert");
  if(al){var m=H.annonce||"";if(closed)m="Bureau fermé du "+fr(closed.du)+" au "+fr(closed.au)+(closed.message?" · "+closed.message:"");else if(soon)m="Fermeture du "+fr(soon.du)+" au "+fr(soon.au)+(soon.message?" · "+soon.message:"");
    try{if(m&&sessionStorage.getItem("aeAlert")===m)m=""}catch(e){}
    if(m){$("span",al).textContent=m;al.classList.add("on");$("button",al).onclick=function(){al.classList.remove("on");try{sessionStorage.setItem("aeAlert",m)}catch(e){}}}}
  var slots=(H.semaine[wd]||[]).filter(function(x){return x&&okTime(x[0])&&okTime(x[1])}),open=!closed&&slots.filter(function(s){return hr>=toH(s[0])&&hr<toH(s[1])})[0],txt;
  if(closed)txt="Fermé jusqu'au "+fr(closed.au);
  else if(open)txt="Ouvert · ferme à "+open[1].replace(":00","").replace(":"," h ")+(open[1].indexOf(":00")>0?" h":"");
  else{var nd=wd,k=0,nx=slots.filter(function(s){return hr<toH(s[0])})[0];while(!nx&&k<7){nd=(nd+1)%7;k++;nx=(H.semaine[nd]||[]).filter(function(x){return x&&okTime(x[0])&&okTime(x[1])})[0]}
    txt=nx?"Fermé · rouvre "+(k===0?"aujourd'hui":k===1?"demain":names[nd])+" à "+nx[0].replace(":00"," h").replace(":"," h "):"Fermé"}
  $$("[data-status]").forEach(function(s){s.classList.toggle("open",!!open);$("span",s).textContent=txt});
  var hrs=$("#hrs");
  if(hrs){hrs.innerHTML=[1,2,3,4,5,6,0].map(function(d){var s=(H.semaine[d]||[]).filter(function(x){return x&&okTime(x[0])&&okTime(x[1])});return '<tr'+(d===wd?' class="today"':'')+'><td>'+esc(names[d][0].toUpperCase()+names[d].slice(1))+'</td><td>'+(s.length?s.map(function(x){return esc(x[0].replace(":00"," h").replace(":"," h ")+" – "+x[1].replace(":00"," h").replace(":"," h "))}).join(" · "):"Fermé")+'</td></tr>'}).join("")}
})();

/* formations : défilement horizontal */
var trk=$("#trk"),hz=$("#formations");
function hzScroll(){if(!trk||!hz||innerWidth<=860)return;var r=hz.getBoundingClientRect(),tot=hz.offsetHeight-innerHeight,p=Math.min(Math.max(-r.top/tot,0),1);trk.style.transform="translateX("+(-p*(trk.scrollWidth-innerWidth+innerWidth*.05))+"px)";var b=$("#pbar");if(b)b.style.width=p*100+"%"}
if(trk){addEventListener("scroll",hzScroll,{passive:true});addEventListener("resize",hzScroll);hzScroll()}

/* assistant « quel permis ? » */
var res=$("#res");
if(res&&T.f){
  var LF=T.f;
  var age=$("#age"),veh=$("#veh"),b2=$("#b2"),a22=$("#a22");
  var go=function(){
    var a=+age.value,v=veh.value,out=[],note="";
    if(v==="scoot"){if(a<14){note="Le permis AM est possible à partir de 14 ans. D'ici là, rendez-vous dans quelques années !"}else out=["am"]}
    else if(v==="moto"){
      if(a<14)note="La formation moto commence à 14 ans avec le permis AM (scooter).";
      else if(a<16){out=["am"];note="La moto 125 cm³ (permis A1) commence à 16 ans. Le permis AM permet de rouler en scooter dès 14 ans."}
      else if(a<18)out=["a1"];
      else{out=a22.checked?["a"]:["a2"];if(b2.checked)out.push("f125");if(!a22.checked)note="Le permis A2 est obligatoire avant le permis A (gros cube) : il faut ensuite 2 ans de A2 et une formation de 7 h."}
    }
    else if(v==="car"){
      if(a<15)note="La conduite accompagnée est possible dès 15 ans. D'ici là, vous pouvez déjà commencer par le code (dès 15 €).";
      else if(a<17)out=["aac"];
      else if(a<17.5)out=["aac"];
      else if(a<18)out=["b","aac"];
      else out=["b","auto","aac_auto"];
      if(a>=17.5&&a<18)note="Le permis B est accessible dès 17 ans et demi.";
      if(a>=17&&a<17.5)note="Le permis B s'ouvre à 17 ans et demi. La conduite accompagnée permet de passer l'examen dès 17 ans.";
      if(a>=18)note="Pas encore le code ? Les formules avec code comprennent le code en salle pendant 6 mois.";
    }
    else{out=["b96","b96duo","be"];note="Pour tracter une remorque, il faut déjà avoir le permis B. Le choix entre B96 et BE dépend du poids total véhicule + remorque."}
    res.innerHTML=out.filter(function(k){return own(LF,k)}).map(function(k){var o=LF[k];return '<a href="'+esc(okPage(o.page))+'"><h3>'+esc(o.nom)+'</h3><span class="pr">'+esc(o.pxt)+'<svg class="ico" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span><p>'+esc(o.court)+'</p></a>'}).join("")+(note?'<p class="note">'+esc(note)+'</p>':"");
    var m=$("#mot"),car=$("#carq");if(m)m.hidden=v!=="moto";if(car)car.hidden=false;
  };
  [age,veh,b2,a22].forEach(function(e){e.addEventListener("change",go)});go();
}

/* comparateur remorque */
var cmp=$("#cmp");
if(cmp){var r=$("#kg",cmp),n=$("#kgn",cmp),o=$("#cmpout",cmp);
  var up=function(v){v=+v||0;r.value=Math.min(Math.max(v,3000),7000);n.value=v;
    o.innerHTML=v>4250?'<span class="out">Permis BE</span><p class="s" style="margin-top:.4rem">La somme véhicule + remorque dépasse 4 250 kg : la formation a lieu sur plusieurs journées, suivie de l\'examen. <a href="#be" style="font-weight:700">Voir le détail</a></p>':'<span class="out">Formation B96</span><p class="s" style="margin-top:.4rem">La somme véhicule + remorque ne dépasse pas 4 250 kg : la simple formation B96 suffit, sans examen, en une seule journée. <a href="#b96" style="font-weight:700">Voir le détail</a></p>'};
  r.addEventListener("input",function(){up(r.value)});n.addEventListener("input",function(){up(n.value)});up(4000)}

/* simulateur de budget */
var sim=$("#sim");
if(sim&&T.f){var sel=$("#sf"),ex=$$("[data-x]",sim);
  sel.innerHTML=Object.keys(T.f).filter(function(k){return T.f[k].sim}).map(function(k){return '<option value="'+esc(k)+'">'+esc(T.f[k].nom+" — "+T.f[k].pxt)+"</option>"}).join("");
  var calc=function(){var f=T.f[sel.value],rows=[[f.nom,f.px]],tot=f.px;
    if(sel.value==="be"&&$("#bered").checked){tot=T.f.be.px_reduit;rows=[[f.nom+" (code de moins de 5 ans)",tot]]}
    ex.forEach(function(c){if(c.checked){var x=T.f[c.dataset.x];rows.push([x.nom,x.px]);tot+=x.px}});
    $("#lines").innerHTML=rows.map(function(r){return "<div><span>"+esc(r[0])+"</span><b>"+esc(eur(r[1]))+"</b></div>"}).join("");
    $("#total").textContent=eur(tot);
    var m=Math.floor(tot/3*100)/100;$("#three").textContent=eur(m)+" × 3"+(Math.abs(m*3-tot)>.01?" (arrondi, le solde sur le dernier règlement)":"");
    $("#bered-w").hidden=sel.value!=="be";$("#from").hidden=!f.dès;
  };
  sel.addEventListener("change",calc);$$("input",sim).forEach(function(i){i.addEventListener("change",calc)});calc()}

/* formulaires */
var ENDPOINT="php/send.php";
var FIELDS=["nom","prenom","email","tel","sujet","message","creneau","naissance","formation","consentement","pieces_pretes","pieces_manquantes","website"];
/* Objet sans prototype + liste blanche de noms : pas de pollution de prototype (__proto__, constructor...) */
function formData(f){var d=Object.create(null);$$("input,select,textarea",f).forEach(function(i){if(!i.name||FIELDS.indexOf(i.name)<0)return;if(i.type==="checkbox")d[i.name]=i.checked?"oui":"non";else if(i.type==="radio"){if(i.checked)d[i.name]=i.value}else d[i.name]=i.value});return d}
/* Repli mailto : sujet/corps encodés, longueur bornée, aucun jeton ni champ technique, destinataire fixe */
function mailto(d){var skip={website:1,tok:1,type:1,consentement:1};var body=Object.keys(d).filter(function(k){return !skip[k]&&d[k]}).map(function(k){return k+" : "+String(d[k]).replace(/[\r\n]+/g," ")}).join("\n").slice(0,1200);return "mailto:aeposte@gmail.com?subject="+encodeURIComponent("[Site] "+String(d.type||"Contact").slice(0,40))+"&body="+encodeURIComponent(body)}
/* Jeton horodaté signé par le serveur (anti-robot) : demandé à l'affichage du formulaire */
function fetchTok(f){f.dataset.tok="";return fetch(ENDPOINT+"?t=1",{credentials:"omit",cache:"no-store"}).then(function(r){return r.json()}).then(function(j){if(j&&typeof j.tok==="string"){f.dataset.tok=j.tok;f._t0=Date.now()}}).catch(function(){})}
function setBtn(btn,busy){if(!btn)return;if(busy){btn.disabled=true;btn.dataset.t=btn.textContent;btn.textContent="Envoi…"}else{btn.disabled=false;if(btn.dataset.t)btn.textContent=btn.dataset.t}}
function send(f,msg,type,extra,done){
  var d=formData(f);d.type=type;if(extra)Object.keys(extra).forEach(function(k){if(FIELDS.indexOf(k)>-1)d[k]=extra[k]});
  var btn=$("[type=submit]",f);setBtn(btn,true);msg.className="msg";
  var fail=function(){msg.className="msg err on";msg.textContent="L'envoi automatique n'est pas disponible pour le moment. ";var a=document.createElement("a");a.href=mailto(d);a.textContent="Envoyer par email";a.style.fontWeight="800";msg.appendChild(a);msg.appendChild(document.createTextNode(" ou appelez le 04 67 74 67 34."));setBtn(btn,false);fetchTok(f)};
  var post=function(){d.tok=f.dataset.tok||"";var ctl=window.AbortController?new AbortController():null,to=ctl?setTimeout(function(){ctl.abort()},15000):0;
    fetch(ENDPOINT,{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify(d),credentials:"omit",cache:"no-store",referrerPolicy:"same-origin",signal:ctl?ctl.signal:undefined}).then(function(r){clearTimeout(to);if(!/json/i.test(r.headers.get("content-type")||""))throw 0;return r.json()}).then(function(j){
      if(j&&j.ok){msg.className="msg on";msg.textContent=typeof j.message==="string"&&j.message?j.message:"Merci, votre message est bien envoyé. Nous vous répondons rapidement.";f.reset();setBtn(btn,false);fetchTok(f);if(done)done()}
      else if(j&&typeof j.error==="string"&&j.error){msg.className="msg err on";msg.textContent=j.error;setBtn(btn,false);fetchTok(f)}else fail()}).catch(function(){clearTimeout(to);fail()})};
  /* le serveur impose 3 s minimum entre l'affichage et l'envoi : on attend si besoin (clic très rapide / saisie automatique) */
  post_wait(f,post)}
function post_wait(f,post){var w=f._t0?Math.max(0,3300-(Date.now()-f._t0)):0;w?setTimeout(post,w):post()}
$$("form[data-form]").forEach(function(f){fetchTok(f);var msg=$(".msg",f);
  f.addEventListener("submit",function(e){e.preventDefault();var em=$("[name=email]",f),ph=$("[name=tel]",f);
    if(em&&em.value&&!em.validity.valid){msg.className="msg err on";msg.textContent="Indiquez une adresse email valide.";em.focus();return}
    if(!f.checkValidity()){f.reportValidity();return}
    send(f,msg,f.dataset.form)})});
/* onglets contact */
$$("[role=tablist]").forEach(function(tl){var tabs=$$("[role=tab]",tl);tabs.forEach(function(t){t.addEventListener("click",function(){tabs.forEach(function(x){x.setAttribute("aria-selected",x===t);$("#"+x.getAttribute("aria-controls")).hidden=x!==t})})})});

/* pré-inscription */
var ins=$("#ins");
if(ins&&T.f){
  var steps=$$(".step",ins),bars=$$("#bars li"),cur=0,docsList=$("#docs"),fsel=$("#if");
  fsel.innerHTML='<option value="">Choisissez…</option>'+Object.keys(T.f).filter(function(k){return T.f[k].insc}).map(function(k){return '<option value="'+esc(k)+'">'+esc(T.f[k].nom)+"</option>"}).join("");
  var show=function(i){cur=i;steps.forEach(function(s,k){s.classList.toggle("on",k===i)});bars.forEach(function(b,k){b.className=k===i?"on":k<i?"done":""});if(i===2)buildDocs();if(i===3)recap();scrollTo({top:ins.offsetTop-90,behavior:"smooth"})};
  var age18=function(){var b=$("#dn").value;if(!b)return null;var d=new Date(b),n=new Date();var a=n.getFullYear()-d.getFullYear();var m=n.getMonth()-d.getMonth();if(m<0||(m===0&&n.getDate()<d.getDate()))a--;return a};
  var docs=[];
  function buildDocs(){
    var f=fsel.value,a=age18(),b=$("#dn").value,l=[];
    var photos="2 e-photos obligatoires : code photo et 2 photos au format ANTS (cocher l'option au photomaton pour obtenir le code photo)";
    if(f==="f125"){l.push(["Photocopie du permis de conduire"],["1 photo d'identité « papier » (sans code photo, elle sera apposée sur la carte 125)"])}
    else{
      l.push([photos]);
      l.push(["Photocopie de la carte d'identité ou du passeport, recto/verso"+(a!==null&&a<18?" + celle des parents (candidat mineur)":""),a!==null&&a<18?"Candidat mineur : joindre aussi la pièce d'identité des parents.":""]);
      if(a!==null&&a>=17)l.push(["Photocopie de la JDC (Journée d'appel à la défense)"]);else if(a!==null&&a>=16)l.push(["Photocopie de l'attestation de recensement"]);
      l.push(["Justificatif de domicile de moins de 3 mois (facture EDF, eau ou impôts)"]);
      l.push(["Attestation d'hébergement si le justificatif n'est pas au nom du candidat, avec la carte d'identité de l'hébergeur et le livret de famille"]);
      l.push(["Photocopie recto/verso de tous les autres permis existants (AM, 125…)","Si vous en avez."]);
      if(b&&b>="1988-01-01")l.push(["ASSR 2 (obtenue en classe de 3e)","Obligatoire pour les personnes nées après le 1er janvier 1988."]);
      l.push(["2 timbres d'affranchissement lettre verte"]);
      if(T.f[f]&&T.f[f].sc){l.push(["AIPC : dossier d'inscription","À obtenir sur l'ANTS, auprès d'une ancienne auto-école ou sur le site Démarches simplifiées."],["Pièce d'identité recto/verso"],["Résultat d'obtention du code"])}
    }
    docs=l;docsList.innerHTML=l.map(function(x,i){return '<li><label><input type="checkbox" data-d="'+i+'"><span>'+esc(x[0])+(x[1]?"<small>"+esc(x[1])+"</small>":"")+"</span></label></li>"}).join("");
    $$("input",docsList).forEach(function(c){c.addEventListener("change",function(){c.closest("li").classList.toggle("ok",c.checked);var k=$$("input:checked",docsList).length;$("#dc").textContent=k+" / "+docs.length+" pièces prêtes"})});$("#dc").textContent="0 / "+l.length+" pièces prêtes"}
  function recap(){var g=function(i){return $(i).value||"—"};var items=[["Formation",fsel.options[fsel.selectedIndex].text],["Nom",g("#in")+" "+g("#ip")],["Naissance",g("#dn")],["Email",g("#ie")],["Téléphone",g("#it")]];
    $("#recap").innerHTML=items.map(function(x){return "<div><span>"+esc(x[0])+"</span><b>"+esc(x[1])+"</b></div>"}).join("")+"<div><span>Pièces prêtes</span><b>"+$$("input:checked",docsList).length+" / "+docs.length+"</b></div>"}
  $$("[data-next]",ins).forEach(function(b){b.addEventListener("click",function(){var s=steps[cur],bad=$$("[required]",s).filter(function(i){return !i.checkValidity()})[0];if(bad){bad.reportValidity();return}show(cur+1)})});
  $$("[data-prev]",ins).forEach(function(b){b.addEventListener("click",function(){show(cur-1)})});
  fetchTok(ins);
  ins.addEventListener("submit",function(e){e.preventDefault();var ready=$$("input:checked",docsList).map(function(c){return docs[c.dataset.d][0]}).join(" | "),miss=$$("input:not(:checked)",docsList).map(function(c){return docs[c.dataset.d][0]}).join(" | ");
    send(ins,$("#insmsg"),"preinscription",{formation:fsel.options[fsel.selectedIndex].text,pieces_pretes:ready||"aucune",pieces_manquantes:miss||"aucune"},function(){show(0);steps[0]&&0})});
  /* ?f=… : n'est pris en compte que s'il désigne une formation connue (propriété propre, pré-inscriptible) */
  var q=new URLSearchParams(location.search).get("f");if(q&&own(T.f,q)&&T.f[q].insc)fsel.value=q;
}

/* carte (Leaflet chargé à l'apparition) */
var mp=$("#map");
if(mp&&window.PLACES){
  var loaded=false,mio=new IntersectionObserver(function(es){if(es[0].isIntersecting&&!loaded){loaded=true;mio.disconnect();load()}},{rootMargin:"300px"});mio.observe(mp);
  function load(){var l=document.createElement("link");l.rel="stylesheet";l.href="vendor/leaflet/leaflet.css";document.head.appendChild(l);var s=document.createElement("script");s.src="vendor/leaflet/leaflet.js";s.onload=init;s.onerror=function(){mp.innerHTML='<p style="padding:2rem;color:#a3b0a1">La carte n\'a pas pu se charger. Utilisez les liens « Itinéraire » de la liste.</p>'};document.head.appendChild(s)}
  function init(){var P=window.PLACES,map=L.map(mp,{scrollWheelZoom:false});L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png",{maxZoom:18,attribution:'© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
    var mk=P.map(function(p){var m=L.marker([+p.lat,+p.lon],{icon:L.divIcon({className:"",html:'<div class="pin"></div>',iconSize:[24,24],iconAnchor:[12,24]})}).addTo(map);m.bindPopup("<b>"+esc(p.nom)+"</b><br>"+esc(p.adr)+(p.approx?"<br><i>Position indicative</i>":""));return m});
    map.fitBounds(L.latLngBounds(P.map(function(p){return[+p.lat,+p.lon]})).pad(.2));
    $$(".places button").forEach(function(b,i){b.addEventListener("click",function(){$$(".places button").forEach(function(x){x.classList.toggle("on",x===b)});map.setView([+P[i].lat,+P[i].lon],15);mk[i].openPopup()})})}
}
/* avis */
var qs=$$(".q"),ds=$$("#dots button"),qi=0,tm;
function gq(i){qi=i;qs.forEach(function(q,k){q.classList.toggle("on",k===i)});ds.forEach(function(d,k){d.classList.remove("on");void d.offsetWidth;d.classList.toggle("on",k===i)});clearTimeout(tm);tm=setTimeout(function(){gq((qi+1)%qs.length)},6000)}
if(qs.length){ds.forEach(function(d,i){d.onclick=function(){gq(i)}});gq(0)}
/* équipe */
var tmEl=$("#team");
if(tmEl&&window.EQUIPE){tmEl.innerHTML=window.EQUIPE.map(function(p){var nom=String(p.nom||""),ini=nom.replace(/[^A-Za-zÀ-ÿ]/g,"").charAt(0).toUpperCase(),ph=typeof p.photo==="string"&&/^img\/[\w\/.-]+\.(webp|png|jpe?g)$/.test(p.photo)&&p.photo.indexOf("..")<0?p.photo:"";return '<div class="tm"><div class="av">'+(ph?'<img src="'+esc(ph)+'" alt="'+esc(nom)+'" width="58" height="58" loading="lazy">':esc(p.nombre||ini))+'</div><div><b>'+esc(nom)+'</b><span>'+esc(p.role)+'</span></div></div>'}).join("")}
})();
