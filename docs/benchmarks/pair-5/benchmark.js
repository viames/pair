'use strict';

let data, runs;

/** Parse the fixed, unquoted numeric CSV files shipped with the benchmark. */
async function readResults(file) {
 const response = await fetch(file);
 if (!response.ok) throw new Error('Missing benchmark data');
 const [header, ...lines] = (await response.text()).trim().split(/\r?\n/);
 const names = header.split(',');
 return lines.map(line => {
  const values = line.split(',');
  if (values.length !== names.length || !/^[a-zA-Z0-9._, -]+$/.test(line)) throw new Error('Invalid row');
  return Object.fromEntries(names.map((name,i) => [name, Number.isFinite(+values[i]) ? +values[i] : values[i]]));
 });
}

const by=id=>document.getElementById(id);
let it=false;
const txt=(a,b)=>it?a:b;
/** Format a measurement in the selected language. */
function num(v,dec=0){return Number(v).toLocaleString(it?'it-IT':'en-US',{minimumFractionDigits:dec,maximumFractionDigits:dec})}
/** Retain selections valid in the new mode. */
function opts(id,options,alt){
 const x=by(id),was=x.value;x.innerHTML=Object.entries(options).map(([v,n])=>'<option value="'+v+'">'+n+'</option>').join('');
 x.value=(was in options)?was:alt; x.disabled=Object.keys(options).length===1
}
/** Show only comparable samples. The pinned summary always refers to Pair full. */
function draw(){
 document.documentElement.lang=it?'it':'en';
 by('lng').textContent=txt('EN','IT');
 by('print').textContent=txt('Stampa','Print');
 by('tRoute').textContent=txt('Richiesta','Workload');
 by('tClient').textContent=txt('Client simultanei','Concurrent clients');
 by('tChannel').textContent=txt('Tipo di prova','Test mode');
 by('tCompare').textContent=txt('Confronta con','Compare with');
 by('guide').textContent=txt('Riproduci il test','Reproduce this test');
 by('tSort').textContent=txt('Ordina per','Rank by');
 opts('channel',{
  http:'Apple M4 · HTTP',
  linux:'Linux · HTTP · 30 s',
  sustained:'Apple M4 · HTTP · 5 s',
  fpm:'Apple M4 · FastCGI'
 },new URLSearchParams(location.search).get('mode')==='linux'?'linux':'http');
 const mode=by('channel').value, main=mode==='http', single=mode==='sustained', linux=mode==='linux';
 const peers={all:txt('Tutti','All frameworks'),slim:'Slim',api:'Pair API'};
 if(!linux) Object.assign(peers,{laravel:'Laravel',symfony:'Symfony',cake:'CakePHP',ci:'CodeIgniter'});
 opts('compare',peers,'all');
 by('raw').textContent=linux?'GitHub Actions ↗':txt('Singole prove M4 ↓','M4 individual runs ↓');
 by('raw').href=linux?'https://github.com/viames/pair/actions/runs/52237164726':'runs.csv';
 by('raw').toggleAttribute('download',!linux);
 by('kit').hidden=linux;
 by('guide').hash=linux?'linux-http-results-for-alpha2':'reproduce-the-comparison';
 const routes={json:txt('JSON pubblico','Public JSON'),html:txt('HTML con escaping','Escaped HTML'),catalog:txt('20 righe pubbliche','20 public rows'),key:txt('Chiave API','API key'),profile:txt('Profilo Bearer','Bearer profile'),orders:txt('20 ordini con Bearer','20 orders with Bearer')};
 opts('route',main?routes:linux?{json:routes.json,profile:routes.profile,orders:routes.orders}:{json:routes.json,orders:routes.orders},'json');
 opts('client',linux?{32:32,64:64,128:128}:main?{1:1,4:4,16:16}:single?{16:16}:{1:1,16:16},linux?'32':'16');
 opts('sort',{rps:txt('Richieste/s','Requests/s'),p95_us:txt('Latenza p95','p95 latency'),p50_us:txt('Latenza p50','p50 latency'),p99_us:txt('Latenza p99','p99 latency'),vendor_bytes:txt('Ingombro','Install size'),peak_php_bytes:txt('Memoria PHP','PHP memory')},'rps');
 const key=by('sort').value,route=by('route').value,c=+by('client').value,series=linux?'linux':single?'sustained':'main',protocol=mode==='fpm'?'fpm':'http';
 const match=d=>d.protocol===protocol && d.route===route && d.clients===c && d.series===series;
 const compare=by('compare').value,size=key.endsWith('_bytes');
 const rows=data.filter(row=>match(row)&&(compare==='all'||['pair','api',compare].includes(row.app))).sort((a,b)=>key==='rps'?b[key]-a[key]:a[key]-b[key]);
 const pair=rows.find(d=>d.app==='pair');
 const count=rows.reduce((s,d)=>s+d.responses,0), max=Math.max(...rows.map(d=>d[key])),lat=key!=='rps';
 const f=v=>size?num(v/1024,1):lat?num(v/1000,3):num(v),ms=v=>num(v/1000,3)+' ms';
 const attr=txt('Richieste/s','Requests/s'),rep=txt('Risposte verificate','Verified responses');
 by('eyebrow').textContent='PHP BENCHMARK · '+(mode==='fpm'?'FASTCGI':'HTTP/1.1')+' · '+c+' CLIENT'+(!it&&c!==1?'S':'');
 by('title').textContent=routes[route];
 const cpu={32:'Xeon 8370C',64:'EPYC 7763',128:'Xeon 8573C'}[c];
 by('note').textContent=linux?txt(
  'Ubuntu 24.04 su '+cpu+' con 4 processi PHP-FPM. Ogni livello di concorrenza usa una macchina diversa. Qui sotto i dati di Pair 5 completa.',
  'Ubuntu 24.04 on '+cpu+' with 4 PHP-FPM workers. Each client count uses a different host. Figures below refer to the full edition of Pair 5.'
 ):txt('Confronto locale su Apple M4 con 4 processi PHP-FPM e OPcache. I valori qui sotto si riferiscono a Pair 5 completa.','Local comparison on Apple M4 with 4 PHP-FPM workers and OPcache. Figures below refer to the full edition of Pair 5.');
 by('stats').innerHTML=[[attr,num(pair.rps),txt('Edizione completa','Full edition')],['p50',ms(pair.p50_us),txt('Mediana','Median')],['p95',ms(pair.p95_us),txt('95° percentile','95th percentile')],[rep,num(pair.responses),linux?txt('Una finestra di 30 s','One 30 s window'):single?txt('Una finestra di 5 s','One 5 s window'):txt('5 avvii · 15 finestre','5 starts · 15 windows')]].map(v=>'<div class="stat"><span>'+v[0]+'</span><strong>'+v[1]+'</strong><small>'+v[2]+'</small></div>').join('');
 by('chartTitle').textContent=size?(key==='vendor_bytes'?txt('Installazione · KiB','Install size · KiB'):txt('Picco PHP · KiB','PHP peak · KiB')):lat?txt('Tempo di risposta','Response time'):txt('Richieste al secondo','Requests per second');
 by('chartNote').textContent=size?(key==='vendor_bytes'?linux?txt('File in vendor/ con autoload ottimizzato. La build locale e Packagist hanno metadati differenti.','Optimized vendor/ files. Local build metadata differs slightly from Packagist.'):txt('File regolari in vendor/ con autoload ottimizzato. Versioni del 27 dicembre 2026.','Regular vendor/ files with optimized autoloading. Snapshot from 27 December 2026.'):txt('Picco di memoria PHP su una richiesta FastCGI separata.','PHP peak memory from a separate FastCGI probe.')):(lat?txt('Valori inferiori indicano risposte più rapide.','Lower values indicate faster responses.'):txt('Valori maggiori indicano più risposte nello stesso tempo.','Higher values indicate more responses in the same time.'))+' '+num(count)+txt(' risposte su ',' responses across ')+rows.length+txt(' installazioni.',' installations.');
 by('badge').textContent=pair.sql+' '+txt('istruzioni SQL per richiesta','SQL statements per request');
 const aux=lat?['rps',key==='p95_us'?'p50_us':'p95_us']:['p50_us','p95_us'];
 const title=k=>k.endsWith('_bytes')?'KiB':k==='rps'?attr:k.substring(0,3)+' (ms)';
 const cell=(d,k)=>k==='rps'?num(d[k]):num(d[k]/1000,3);
 by('rows').innerHTML='<div class="row top"><div>Framework</div><div>'+title(key)+'</div><div>'+title(aux[0])+'</div><div>'+title(aux[1])+'</div><div>'+txt('Risposte','Responses')+'</div></div>'+rows.map((d,i)=>'<div class="row '+d.app+'"><div class="titleline"><span class="rank">'+(i+1)+'</span><div class="nm">'+d.framework+'<small>'+d.version+'</small></div></div><div class="bar"><div class="track"><div class="ink" style="width:'+100*d[key]/max+'%"></div></div><label>'+f(d[key])+'</label></div><div>'+cell(d,aux[0])+'</div><div>'+cell(d,aux[1])+'</div><div>'+num(d.responses)+'</div></div>').join('');
 by('caption').textContent=linux?txt(
  'Una finestra di 30 secondi dopo il preriscaldamento per ogni configurazione. Confronta i risultati solo a parità di client. Scarti piccoli possono variare tra prove.',
  'One 30-second window per case after warm-up. Compare results at the same client count. Small gaps may vary between runs.'
 ):single?txt('Prova di conferma separata. Ogni installazione riceve traffico per cinque secondi. Una sola finestra non misura la capacità di un servizio continuativo.','Separate confirmation. Each installation receives five seconds of traffic. One window cannot establish sustained production capacity.'):txt('Per ogni avvio si dividono le risposte per il tempo totale delle tre finestre. La classifica usa la mediana dei cinque avvii e i percentili delle singole latenze raccolte.','Each run divides completed responses by the combined time of three windows. Rates show the median of five runs. Latency percentiles use all individual samples.');
 const facts={
 json:txt('Un record di tre campi codificato a ogni richiesta, senza SQL o cache delle risposte. È la prova che evidenzia di più il costo di avvio e routing.','One three-field record encoded per request with no SQL or response caching. This isolates most of the startup and routing costs.'),
 html:txt('Un frammento di HTML con escaping. Una pagina completa aggiungerebbe il costo del layout, delle viste e dei dati.','An escaped HTML fragment. A complete page would add layout, view and data costs.'),
 catalog:txt('Una connessione MySQL, SET NAMES e la stessa SELECT parametrizzata per 20 righe su 1.000. Pair usa Database::load(), gli altri PDO.','One MySQL connection, SET NAMES and the same parameterized SELECT for 20 of 1,000 rows. Pair uses Database::load(), peers use PDO.'),
 key:txt('Stessa funzione PDO e stessa query per verificare la chiave sintetica in tutti i framework. Due identità si alternano.','Identical PDO helper and SQL for a synthetic API key on all frameworks. Two identities alternate.'),
 profile:txt('Pair verifica un token Bearer già emesso con la sua autenticazione nativa. Gli altri eseguono i controlli in una funzione PDO comune. Nessuna password viene validata.','Pair verifies an issued Bearer token using its built-in authentication. Peers run a shared PDO policy. Password login is excluded.'),
 orders:txt('Autenticazione Bearer e 20 ordini. Pair carica l’utente con il proprio ORM. Gli altri leggono i campi necessari via PDO. La quota del tempo spesa sul database cresce.','Bearer verification and 20 orders. Pair loads its user with its ORM. Peers read the necessary fields via PDO. Database work accounts for a larger share of the request.')
 };
 const minute=data.find(d=>d.series==='minute');
 by('insight').textContent=facts[route]+(route==='json'&&protocol==='http'&&c===16?txt(' Nella verifica aggiuntiva di 60 secondi Pair 5 completa ha servito '+num(minute.rps)+' richieste/s, con p95 di '+ms(minute.p95_us)+'.',' In a separate 60-second run, the full Pair 5 edition served '+num(minute.rps)+' requests/s at '+ms(minute.p95_us)+' p95.'):'');
 by('runTitle').textContent=txt('Richieste/s per singolo avvio','Throughput per run');
 by('runData').innerHTML='<table><thead><tr><th>Framework</th>'+Array.from({length:pair.runs},(_,i)=>'<th>'+txt('Avvio ','Run ')+(i+1)+'</th>').join('')+'<th>p99 (ms)</th></tr></thead><tbody>'+rows.map(d=>'<tr><td>'+d.framework+'</td>'+runs.filter(x=>match(x)&&x.app===d.app).map(x=>'<td>'+num(x.rps)+'</td>').join('')+'<td>'+num(d.p99_us/1000,3)+'</td></tr>').join('')+'</tbody></table>';
 by('method').textContent=txt('Metodo e limiti','Method and limitations');
 by('methods').innerHTML=(linux?[
 txt('PHP 8.5.13, quattro processi PHP-FPM, Apache 2.4.58 e MySQL 8.0.46. Un runner GitHub Actions con 4 CPU virtuali per ciascun livello di concorrenza.', 'PHP 8.5.13, four PHP-FPM workers, Apache 2.4.58 and MySQL 8.0.46. Each client count runs on a separate GitHub Actions runner with four virtual CPUs.'),
 txt('Client e server condividono la macchina. Ogni risposta viene verificata per stato, tipo e corpo. Le richieste autenticate alternano due utenti fittizi. Sono esclusi login, emissione di token, limiti di frequenza, scritture e TLS.', 'Clients share the server host. Status, media type and body are checked for every response. Authenticated calls alternate two synthetic users. Login, token issuance, throttling, writes and TLS are excluded.'),
 txt('Il grafico usa la revisione a4bfb09. Il CSV include anche la prova precedente 1e1413a, eseguita su altre macchine.', 'This chart shows revision a4bfb09. The CSV also contains the earlier 1e1413a run on separate hosts.')
 ]:[
 txt('PHP 8.5.12, quattro processi PHP-FPM, OPcache attivo, JIT disattivato. Apple M4 con 16 GB. MySQL 9.3.0 su socket privato. Apache 2.4.68 per HTTP locale con connessioni persistenti. FastCGI usa direttamente un socket Unix.','PHP 8.5.12, four PHP-FPM workers, OPcache on, JIT off. Apple M4 with 16 GB. MySQL 9.3.0 on a private socket. Apache 2.4.68 for local HTTP with keep-alive. FastCGI uses a Unix socket directly.'),
 txt('I client condividono la macchina con il server e inviano una richiesta alla volta. Ogni serie usa un ordine pseudocasuale, con preriscaldamento e verifica di stato, tipo e corpo. Le finestre principali durano circa 150 ms. Gli intervalli fra le finestre non contano.','Clients share the server host and issue one request at a time. Runs use seeded random order, warm-up and checks of status, media type and body. Main windows last about 150 ms. Gaps between windows are excluded.'),
 txt('Endpoint GET minimi in produzione, config e rotte di Laravel in cache, Symfony in modalità prod, cache di configurazione e file di CodeIgniter attive. Pair ha il limite di frequenza disattivato solo nel laboratorio. Credenziali e record sintetici.','Minimal production-mode GET endpoints. Laravel config and routes cached, Symfony in prod mode, CodeIgniter config and locator caches on. Pair rate limiting is off in the lab only. Synthetic credentials and records.'),
 txt('I risultati dipendono da hardware, configurazione e carico. Restano esclusi Internet, TLS, rendering di pagine complete, scritture e server con processi applicativi persistenti. Non si può dedurre un primato assoluto fra framework.','Results depend on hardware, configuration and workload. Internet, TLS, full page rendering, writes and long-lived application servers are outside this comparison. These figures cannot establish an overall framework ranking.')
 ]).map(p=>'<p>'+p+'</p>').join('');
 by('host').textContent=linux?'PHP 8.5.13 · MySQL 8.0.46 · a4bfb09':'PHP 8.5.12 · MySQL 9.3.0 · 1e92f7f';
 by('foot').textContent=linux?txt('28 dicembre 2026 · Linux','28 December 2026 · Linux'):txt('27 dicembre 2026 · Benchmark locale riproducibile','27 December 2026 · Reproducible local benchmark');
}
for(const id of ['channel','client','route','sort','compare'])by(id).onchange=draw;
by('lng').onclick=()=>{it=!it;draw()};
by('print').onclick=()=>window.print();

Promise.all([readResults('summary.csv'),readResults('runs.csv'),readResults('linux.csv')]).then(results => {
 [data, runs] = results;
 // Each Linux case is one complete run. Keep the earlier revision in the CSV only.
 const labels={pair:'Pair 5',api:'Pair 5 API',slim:'Slim'};
 const latest=results[2].filter(row=>row.revision==='a4bfb09');
 if(latest.length!==27) throw new Error('Missing Linux samples');
 for(const row of latest){
  const sample={...row, series:'linux', protocol:'http', framework:labels[row.app],
   version:row.app==='slim'?'4.16.3':'5.0.0-alpha.2', runs:1};
  data.push(sample);
  runs.push(sample);
 }
 draw();
}).catch(() => {
 by('title').textContent = 'Could not load comparison';
 by('note').textContent = 'Download the benchmark kit below for the offline viewer.';
});
