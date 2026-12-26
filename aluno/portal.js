const $=s=>document.querySelector(s), $$=s=>[...document.querySelectorAll(s)];
const titles={home:'Meu painel',guia:'Inscrição na Marinha',quiz:'Simulados',materiais:'Materiais de estudo',suporte:'Despachante náutica'};
const account=window.sealakeAccount||null;
let syncQueue=Promise.resolve();
function read(key,fallback){if(account)return account.state[key]??fallback;try{const v=JSON.parse(localStorage.getItem(key));return v??fallback}catch{return fallback}}
function showSyncError(){if(document.getElementById('syncWarning'))return;const el=document.createElement('div');el.id='syncWarning';el.setAttribute('role','alert');el.textContent='Não foi possível sincronizar seu progresso. Verifique sua conexão e entre novamente se necessário.';el.style.cssText='background:#fff3cf;color:#614813;padding:10px;border-radius:6px;margin:12px 0';document.querySelector('.content')?.prepend(el)}
function save(key,value){if(!account){try{localStorage.setItem(key,JSON.stringify(value))}catch{}return}account.state[key]=value;const body=JSON.stringify({key,value});syncQueue=syncQueue.catch(()=>{}).then(async()=>{try{const r=await fetch('/aluno/?view=state',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':account.csrf},body,credentials:'same-origin',keepalive:body.length<20000});if(!r.ok)throw Error('Falha de gravação');document.getElementById('syncWarning')?.remove()}catch{showSyncError()}})}
let checks=read('sealake.checks.v1',[]), history=read('sealake.history.v1',[]);
if(!Array.isArray(checks))checks=[];if(!Array.isArray(history))history=[];
function metrics(){const count=checks.filter(Boolean).length;$('#metricChecklist').textContent=count+'/5';$('#checkText').textContent=count+' de 5 concluídas';$('#checkBar').style.width=(count/5*100)+'%';const tests=history.filter(h=>h.mode!=='review');$('#metricTests').textContent=tests.length;$('#metricScore').textContent=tests.length?Math.max(...tests.map(h=>h.percent)).toLocaleString('pt-BR')+'%':'—'}
function show(page){if(!titles[page])page='home';$$('.page').forEach(el=>el.classList.toggle('hide',el.id!==page));$$('.nav-btn').forEach(b=>{const on=b.dataset.page===page;b.classList.toggle('active',on);if(on)b.setAttribute('aria-current','page');else b.removeAttribute('aria-current')});$('#barTitle').textContent=titles[page];if(location.hash!=='#'+page)window.history.replaceState(null,'','#'+page);metrics();window.scrollTo(0,0)}
$$('[data-page],[data-go]').forEach(b=>b.addEventListener('click',()=>show(b.dataset.page||b.dataset.go)));window.addEventListener('hashchange',()=>show(location.hash.slice(1)));
$$('[data-check]').forEach(el=>{const i=+el.dataset.check;el.checked=!!checks[i];el.addEventListener('change',()=>{checks[i]=el.checked;save('sealake.checks.v1',checks);metrics()})});
const q=(question,correct,wrong,why)=>({question,correct,options:[correct,...wrong],why});
const shared=[
q('Qual é a finalidade da vigilância durante a navegação?','Identificar riscos de colisão e mudanças ao redor',['Substituir a previsão do tempo','Permitir conduzir sem atenção ao tráfego','Aumentar a velocidade em áreas estreitas'],'Manter vigilância visual, auditiva e pelos meios disponíveis contribui para identificar riscos.'),
q('Antes de sair para navegar, o que é recomendável verificar?','Previsão meteorológica, equipamentos e condições da embarcação',['Somente o combustível','Apenas a cor da água','Somente a previsão para a próxima semana'],'O planejamento deve considerar as condições atuais, os equipamentos e os riscos da atividade.'),
q('O que informa o limite de lotação da embarcação?','A quantidade máxima de pessoas autorizada a bordo',['A quantidade de combustível a abastecer','A velocidade do vento','A distância do próximo porto'],'Respeitar a lotação e os limites da embarcação é parte da condução segura.'),
q('O que significa RIPEAM?','Regulamento Internacional para Evitar Abalroamentos no Mar',['Registro Interno de Pedidos de Embarcação Amadora','Rede de Informações de Previsões do Estado do Mar','Regulamento Individual para Emissão de Autorização de Marina'],'O RIPEAM contém regras de navegação destinadas a evitar colisões.'),
q('Para que servem as luzes de navegação?','Ajudar outras embarcações a identificar presença, situação e direção',['Decorar a embarcação','Substituir o motor','Indicar o preço da habilitação'],'As luzes previstas nas regras ajudam a identificar o tipo e a condição de navegação.'),
q('Qual é a atitude responsável caso o tempo piore antes do passeio?','Reavaliar as condições e adiar a saída se necessário',['Ignorar os avisos meteorológicos','Aumentar a lotação a bordo','Sair sem conferir equipamentos'],'Decisões preventivas reduzem a exposição a situações perigosas.'),
];
const arra=[
q('Como se chama a parte da frente de uma embarcação?','Proa',['Popa','Bombordo','Calado'],'A proa é a extremidade dianteira; a popa é a extremidade traseira.'),
q('O que é bombordo, olhando para a proa?','O lado esquerdo',['O lado direito','A parte inferior','O mastro'],'Bombordo é o lado esquerdo e boreste o lado direito de quem está voltado para a proa.'),
q('Qual é a categoria destinada à condução recreativa de embarcações, exceto moto aquática, na navegação interior?','Arrais Amador',['Motonauta','Capitão dos Portos','Aquaviário profissional'],'Segundo a DPC, o Arrais Amador é habilitado para navegação interior, exceto motos aquáticas.'),
q('O que é o calado de uma embarcação?','A medida da profundidade de sua parte submersa',['A largura da cabine','A altura da bandeira','A velocidade máxima'],'Conhecer o calado é importante para avaliar profundidade disponível.'),
...shared];
const moto=[
q('Qual categoria é específica para condução de moto aquática?','Motonauta',['Arrais Amador isoladamente','Mestre Amador isoladamente','Veleiro'],'A habilitação de Motonauta é específica para moto aquática, nos limites da navegação interior.'),
q('Qual é o propósito do dispositivo de segurança de desligamento do motor?','Interromper o funcionamento em situação prevista, como afastamento do condutor',['Aumentar a potência do motor','Dispensar o uso de colete','Aumentar a lotação'],'O dispositivo de desligamento deve ser utilizado conforme orientações do fabricante e normas vigentes.'),
q('Como conduzir próximo a áreas frequentadas por banhistas?','Respeitar áreas e limites de afastamento e evitar colocar pessoas em risco',['Aproximar-se em alta velocidade','Realizar manobras recreativas entre banhistas','Ignorar a sinalização'],'A condução deve respeitar as restrições locais e as normas para proteção de banhistas.'),
q('Qual equipamento individual de segurança deve ser adequado ao condutor?','Colete salva-vidas conforme as exigências vigentes',['Boia de piscina','Somente óculos escuros','Uma toalha'],'O colete apropriado é um equipamento essencial de segurança; consulte os requisitos da norma.'),
...shared];
const extraGeneral=[
q('Como se chama a extremidade traseira da embarcação?','Popa',['Proa','Quilha','Boca'],'Popa é a extremidade posterior da embarcação.'),
q('Qual é o nome do lado direito de quem está voltado para a proa?','Boreste',['Bombordo','Popa','Convés'],'Boreste, também chamado estibordo, é o lado direito nessa orientação.'),
q('O que é a boca de uma embarcação?','Sua largura transversal',['Sua profundidade submersa','Seu comprimento total','A altura do mastro'],'A boca é uma medida de largura da embarcação.'),
q('O que é o convés?','O piso ou cobertura que forma uma superfície da embarcação',['A extremidade dianteira','A parte inferior do motor','O volume do tanque'],'O convés é uma superfície estrutural da embarcação.'),
q('Para que é utilizada uma defensa junto ao cais?','Proteger as superfícies contra impactos e atrito',['Indicar a direção do vento','Medir profundidade','Substituir o cabo de amarração'],'As defensas amortecem o contato entre embarcação e cais ou outra embarcação.'),
q('O que significa fundear?','Manter a embarcação em posição com uma âncora',['Aumentar a potência do motor','Retirar a embarcação da água','Trocar a bandeira'],'O fundeio utiliza a âncora e seu sistema de retenção.'),
q('O que mede a unidade nó?','Velocidade equivalente a uma milha náutica por hora',['Distância em quilômetros','Profundidade em metros','Pressão atmosférica'],'Nó é uma unidade de velocidade náutica.'),
q('Qual é a função principal de uma carta náutica?','Representar informações úteis à navegação',['Registrar somente o nome dos tripulantes','Informar a validade do colete','Substituir a habilitação'],'Cartas náuticas mostram profundidades, perigos, auxílios e outras referências.'),
q('Qual instrumento indica direções magnéticas?','Bússola',['Barômetro','Termômetro','Higrômetro'],'A bússola permite determinar direções em relação ao norte magnético.'),
q('Qual instrumento mede a pressão atmosférica?','Barômetro',['Anemômetro','Ecobatímetro','Cronômetro'],'A pressão atmosférica é medida com um barômetro.'),
q('Qual instrumento mede a velocidade do vento?','Anemômetro',['Barômetro','Bússola','Termômetro'],'O anemômetro é usado para medir a velocidade do vento.'),
q('O que é maré?','Variação periódica do nível das águas',['Mudança na categoria da embarcação','A velocidade do motor','O comprimento da linha de fundeio'],'As marés correspondem a variações periódicas do nível das águas.'),
q('O que é uma corrente de água?','Movimento da massa de água em determinada direção',['Variação da cor do céu','A largura do casco','O peso da embarcação'],'Correntes podem alterar a trajetória e a velocidade sobre o fundo.'),
q('O que é velocidade segura no contexto do RIPEAM?','Velocidade que permite agir adequadamente diante do risco e parar em distância apropriada',['Sempre a velocidade máxima permitida pelo motor','Uma velocidade fixa para qualquer situação','A mesma velocidade em todas as embarcações'],'O conceito depende das condições de navegação e dos riscos existentes.'),
q('Uma embarcação que ultrapassa outra deve, em regra, fazer o quê?','Manter-se afastada da embarcação ultrapassada',['Exigir que a outra sempre pare','Aproximar-se sem observar o tráfego','Desconsiderar a distância entre elas'],'O RIPEAM atribui à embarcação que alcança a obrigação de se manter afastada.'),
q('Em situação de rumos diretamente opostos entre duas embarcações a motor, com risco de colisão, qual é a regra geral?','Ambas alteram o rumo para boreste',['Ambas alteram o rumo para bombordo','A maior sempre mantém o rumo','Ambas devem aumentar a velocidade'],'A regra de roda a roda orienta a alteração para boreste quando aplicável.'),
q('Em cruzamento com risco de colisão entre duas embarcações a motor, qual deve se manter afastada?','A que tem a outra por boreste',['A que tem a outra por bombordo','Sempre a menor embarcação','Sempre a que possui dois motores'],'A regra de rumos cruzados estabelece essa prioridade quando aplicável.'),
q('Qual é a cor da luz lateral de bombordo?','Vermelha',['Verde','Amarela','Azul'],'A luz lateral de bombordo é vermelha.'),
q('Qual é a cor da luz lateral de boreste?','Verde',['Vermelha','Azul','Amarela'],'A luz lateral de boreste é verde.'),
q('No sistema de balizamento IALA Região B, ao entrar vindo do mar pelo sentido convencional, qual cor marca o lado de boreste?','Vermelha',['Verde','Azul','Branca'],'Na Região B, a marca lateral de boreste é vermelha no sentido convencional de balizamento.'),
q('No sistema IALA Região B, qual cor identifica a marca lateral de bombordo no sentido convencional?','Verde',['Vermelha','Amarela','Azul'],'A marca lateral de bombordo é verde nessa região.'),
q('Qual é a finalidade das marcas de perigo isolado?','Sinalizar perigo localizado cercado por águas navegáveis',['Indicar o local de venda de combustível','Marcar exclusivamente áreas de pesca','Substituir a carta náutica'],'Elas assinalam um perigo isolado, cuja identificação deve ser complementada pela carta.'),
q('Qual expressão radiotelefônica indica situação de perigo grave e iminente com necessidade de socorro?','MAYDAY',['PAN PAN','SÉCURITÉ','ROGER'],'MAYDAY é o sinal radiotelefônico internacional de socorro.'),
q('Qual canal VHF marítimo é destinado, entre outros usos, a chamada e socorro por voz?','Canal 16',['Canal 6 exclusivamente','Canal 72 exclusivamente','Canal 77 exclusivamente'],'O canal 16 é utilizado internacionalmente para socorro, urgência, segurança e chamada por voz.'),
q('Qual é a função de um extintor de incêndio a bordo?','Combater princípios de incêndio compatíveis com sua classe',['Aumentar a potência do motor','Substituir o colete salva-vidas','Medir a profundidade'],'O extintor deve ser adequado ao tipo de incêndio e mantido em condições de uso.'),
q('Ao perceber uma pessoa em perigo na água, qual é uma prioridade?','Acionar socorro e avaliar uma assistência segura sem colocar outras pessoas em risco',['Ignorar porque não é tripulante','Retirar todos os coletes de bordo','Aumentar a velocidade nas proximidades'],'O socorro deve ser coordenado de modo a não agravar a emergência.'),
q('O que caracteriza o comportamento ambientalmente responsável a bordo?','Guardar resíduos para o descarte adequado em terra',['Lançar plásticos na água','Despejar óleo na lagoa','Abandonar embalagens no cais'],'Resíduos e substâncias poluentes devem receber destinação adequada.'),
q('O que significa navegabilidade de uma embarcação?','Condição adequada para navegar com segurança dentro de seus limites',['Possuir sempre o motor mais potente','Estar pintada de determinada cor','Ter o maior número de passageiros'],'A navegabilidade depende das condições da embarcação e do uso previsto.'),
q('Por que distribuir adequadamente o peso a bordo?','Para favorecer a estabilidade da embarcação',['Para dispensar a inspeção do casco','Para aumentar o limite de lotação','Para modificar a categoria de habilitação'],'Distribuir as cargas corretamente ajuda a preservar a estabilidade.'),
q('O que representa o comprimento total da embarcação?','A distância longitudinal entre suas extremidades',['A largura do convés','A quantidade de pessoas autorizadas','A pressão atmosférica a bordo'],'O comprimento total é uma dimensão longitudinal.'),
q('Qual é a finalidade de uma previsão meteorológica para a navegação?','Apoiar decisões sobre condições e riscos esperados',['Determinar o número de inscrição do barco','Substituir os equipamentos de emergência','Definir a classe do colete por si só'],'A previsão informa condições esperadas e auxilia o planejamento, sem eliminar a necessidade de vigilância.'),
q('A presença de nevoeiro afeta diretamente qual condição de navegação?','Visibilidade',['Comprimento do casco','Capacidade do tanque','Categoria da habilitação'],'O nevoeiro reduz a visibilidade e exige consideração especial das condições de segurança.')
];
const extraMoto=[
q('A habilitação de Motonauta autoriza, por si só, a condução de lancha?','Não, é específica para moto aquática',['Sim, qualquer embarcação','Sim, se o motor for pequeno','Sim, se houver passageiro'],'A habilitação de Motonauta destina-se à condução de moto aquática.'),
q('Qual é a finalidade do colete salva-vidas usado durante a condução de moto aquática?','Ajudar a manter a flutuação da pessoa na água',['Elevar a potência do motor','Controlar a temperatura do motor','Indicar o nível de combustível'],'O colete auxilia a flutuação e deve estar adequado às exigências aplicáveis.'),
q('Por que a chave de segurança deve estar presa ao condutor?','Para atuar caso ele se separe da moto aquática',['Para guardar documentos','Para travar o compartimento de bagagem','Para medir a corrente'],'O dispositivo atua na propulsão quando ocorre o afastamento do condutor, conforme seu projeto.'),
q('O que determina o número de ocupantes permitido em uma moto aquática?','A capacidade autorizada para aquele modelo',['O tamanho do passeio','A preferência do condutor','A quantidade de combustível restante'],'A lotação autorizada e as instruções do fabricante devem ser respeitadas.'),
q('Por que é importante manter distância de outras embarcações?','Para reduzir riscos de colisão e permitir reação adequada',['Para garantir passagem livre em alta velocidade','Para dispensar vigilância','Para evitar consultar a previsão'],'A distância segura considera tráfego, velocidade e condições locais.'),
q('Antes de usar uma moto aquática, quais informações sobre o equipamento devem ser conhecidas?','Comandos, limitações e instruções de segurança do modelo',['Somente cor e marca','Apenas o preço de revenda','Somente o tamanho da vaga na marina'],'Conhecer o equipamento faz parte da preparação para uma condução segura.'),
q('Durante a navegação, qual atitude é adequada em relação a curvas e mudanças de rumo?','Verificar o entorno e evitar manobras que coloquem pessoas em risco',['Converter sem observar o entorno','Considerar que todos os outros devem desviar','Usar manobras para provocar ondas em banhistas'],'As manobras devem respeitar o tráfego, as regras de navegação e a segurança das pessoas.'),
q('Qual é a conduta adequada em relação ao consumo de bebidas alcoólicas antes de conduzir?','Não conduzir sob efeito de álcool',['Consumir para melhorar a concentração','Conduzir se o percurso for curto','Compensar com maior velocidade'],'O álcool compromete percepção, coordenação e julgamento.'),
q('Se houver área sinalizada como proibida para motos aquáticas, o que fazer?','Respeitar a restrição e utilizar áreas permitidas',['Entrar quando não houver fiscalização','Usar a área apenas para manobras rápidas','Ignorar a sinalização se houver pouca gente'],'As restrições locais visam ordenar a navegação e proteger usuários da água.'),
q('Por que é importante conferir as condições do tempo antes de conduzir uma moto aquática?','Porque vento, ondas e visibilidade podem afetar a segurança',['Porque o tempo muda a validade da habilitação','Porque ele determina a cor do colete','Porque substitui a manutenção'],'A avaliação meteorológica é importante para decidir se a atividade pode ser realizada com segurança.')
];

const TOTAL=40, MIN_ACERTOS=20, REVIEW_TOTAL=20, DURATION=2*60*60*1000, CATEGORY='Arrais Amador + Motonauta';
const TOPICS={
  term:'Terminologia e marinharia',nav:'Navegação e instrumentos',bal:'Balizamento',ripeam:'RIPEAM, luzes e sinais',
  meteo:'Meteorologia e marés',safety:'Segurança e equipamentos',law:'Legislação e habilitação',aid:'Primeiros socorros',
  motoLaw:'Motonauta · normas',motoOps:'Motonauta · operação',motoSafe:'Motonauta · segurança'
};
// Quotas por assunto: [fundamentais, aplicadas]. 30 questões gerais + 10 Motonauta.
const QUOTAS={term:[3,2],nav:[2,2],bal:[2,2],ripeam:[3,3],meteo:[1,2],safety:[2,2],law:[1,1],aid:[1,1],motoLaw:[1,1],motoOps:[2,2],motoSafe:[2,2]};
const generalPairs=parseFacts(generalFacts), motoPairs=parseFacts(motoFacts);
function generalTopic(i){if(i<=20)return 'term';if(i<=35)return 'nav';if(i<=52)return 'bal';if(i<=88)return 'ripeam';if(i<=96)return 'safety';if(i<=109)return 'meteo';if(i<=114)return 'safety';if(i<=120)return 'law';return 'aid'}
function motoTopic(i){if(i<=5||i===26||i===38)return 'motoLaw';if(i>=8&&i<=16||i>=29&&i<=36)return 'motoOps';return 'motoSafe'}
const origGeneralTopics=['term','term','law','term','ripeam','safety','law','ripeam','ripeam','meteo',
 'term','term','term','term','term','term','nav','nav','nav','meteo','meteo','meteo','meteo','ripeam','ripeam','ripeam','ripeam','ripeam','ripeam','bal','bal','bal','safety','safety','safety','aid','safety','safety','safety','term','meteo','meteo'];
const origMotoTopics=['motoLaw','motoOps','motoSafe','motoSafe','motoLaw','motoSafe','motoOps','motoLaw','motoSafe','motoOps','motoOps','motoSafe','motoLaw','motoSafe'];
function taggedPairs(pairs,prefix,topicFor){return pairs.flatMap((pair,i)=>pair.map((q,j)=>({...q,id:prefix+i+'-'+j,concept:prefix+i,topic:topicFor(i),level:j===0?'fundamental':'aplicada'})))}
function taggedOriginal(items,prefix,topics){return items.map((q,i)=>({...q,id:prefix+i,concept:prefix+i,topic:topics[i],level:'fundamental'}))}
const generalBank=[...taggedOriginal([...arra,...extraGeneral],'g-old-',origGeneralTopics),...taggedPairs(generalPairs,'g-',generalTopic)];
const motoBank=[...taggedOriginal([...moto.slice(0,4),...extraMoto],'m-old-',origMotoTopics),...taggedPairs(motoPairs,'m-',motoTopic)];
const bank=[...generalBank,...motoBank], byId=new Map(bank.map(q=>[q.id,q]));
function shuffle(list){const a=[...list];for(let i=a.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[a[i],a[j]]=[a[j],a[i]]}return a}
function getResult(score){return score>=MIN_ACERTOS?'Aprovado':'Reprovado'}
function performance(records){
  const items={}, topics={};
  for(const h of records){
    for(const a of (Array.isArray(h.details)?h.details:[])){
      const q=byId.get(a.id);if(!q)continue;
      const i=items[q.id]||(items[q.id]={seen:0,correct:0,lastCorrect:null});
      const t=topics[q.topic]||(topics[q.topic]={seen:0,correct:0});
      if(a.selected!==null){i.seen++;t.seen++;}
      if(a.ok){i.correct++;t.correct++;}
      if(a.selected!==null)i.lastCorrect=!!a.ok;
    }
  }return {items,topics};
}
function priority(pool,stats,review=false){
  return shuffle(pool).sort((a,b)=>{
    const x=stats.items[a.id]||{},y=stats.items[b.id]||{};
    if(review){
      const rank=i=>i.lastCorrect===false?0:!i.seen?1:2;
      const r=rank(x)-rank(y);if(r)return r;
      if(x.seen&&y.seen){const d=x.correct/x.seen-y.correct/y.seen;if(d)return d;}
    }
    return (x.seen||0)-(y.seen||0);
  });
}
function makeQuestions(stats){
  const result=[],used=new Set();
  for(const [topic,counts] of Object.entries(QUOTAS)){
    for(const [level,count] of [['aplicada',counts[1]],['fundamental',counts[0]]]){
      const candidates=priority(bank.filter(q=>q.topic===topic&&q.level===level&&!used.has(q.concept)),stats);
      for(const q of candidates.slice(0,count)){result.push(q);used.add(q.concept);}
      if(candidates.length<count)throw Error('Banco insuficiente para '+topic);
    }
  }
  return shuffle(result).map(q=>({...q,options:shuffle(q.options)}));
}
function weakTopics(stats){
  return Object.keys(TOPICS).filter(t=>stats.topics[t]?.seen>0).sort((a,b)=>{
    const x=stats.topics[a],y=stats.topics[b];return x.correct/x.seen-y.correct/y.seen||y.seen-x.seen;
  });
}
function makeReview(stats){
  const focus=weakTopics(stats).filter(t=>stats.topics[t].correct<stats.topics[t].seen).slice(0,3);
  if(!focus.length)focus.push(...weakTopics(stats).slice(0,3));
  if(!focus.length)focus.push('ripeam','safety','motoSafe');
  const used=new Set(),result=[];
  const add=(pool,max)=>{
    for(const q of priority(pool,stats,true)){
      if(result.length>=REVIEW_TOTAL||max<=0)break;
      if(used.has(q.concept))continue;
      result.push(q);used.add(q.concept);max--;
    }
  }
  focus.forEach((topic,i)=>add(bank.filter(q=>q.topic===topic),Math.ceil(REVIEW_TOTAL/focus.length)+(i===0?1:0)));
  add(bank.filter(q=>focus.includes(q.topic)),REVIEW_TOTAL-result.length);
  add(bank,REVIEW_TOTAL-result.length);
  return shuffle(result).map(q=>({...q,options:shuffle(q.options)}));
}
const DRAFT='sealake.quiz.draft.v2';
let attempt=null, timer=null;
function displayName(mode){return mode==='review'?'Revisão inteligente':'Simulado unificado'}
function renderHistory(){
  const box=$('#historyBox');box.replaceChildren();
  if(!history.length){const p=document.createElement('p');p.textContent='Nenhuma tentativa concluída ainda. Inicie um simulado para acompanhar seus resultados.';box.append(p);return}
  const t=document.createElement('table');t.className='history';const head=t.createTHead().insertRow();
  ['Tipo','Data','Acertos','Resultado'].forEach(s=>{const th=document.createElement('th');th.textContent=s;head.append(th)});
  const body=t.createTBody();history.slice().reverse().forEach(h=>{
    const row=body.insertRow();[h.category,h.date,h.score+'/'+h.total,h.result?h.result+' · '+Number(h.percent).toLocaleString('pt-BR')+'%':h.percent+'% (treino anterior)'].forEach(v=>row.insertCell().textContent=v);
  });box.append(t);
}
function renderPerformance(){
  const stats=performance(history),answered=Object.keys(stats.items).filter(id=>stats.items[id].seen>0).length;
  $('#coverage').textContent=answered+' de 400 questões respondidas';
  $('#coverageBar').style.width=(answered/400*100)+'%';
  const review=$('#reviewStart');review.disabled=answered===0;
  const weak=weakTopics(stats).filter(t=>stats.topics[t].correct<stats.topics[t].seen).slice(0,3);
  $('#reviewHint').textContent=answered===0?'Conclua um simulado para desbloquear a revisão personalizada.':weak.length?'Prioridade atual: '+weak.map(t=>TOPICS[t]).join(', ')+'.':'Você está indo bem! Revise os assuntos já praticados para reforçar o aprendizado.';
  const root=$('#subjectStats');root.replaceChildren();
  for(const [key,label] of Object.entries(TOPICS)){
    const t=stats.topics[key];const row=document.createElement('div');row.className='subject-row';
    const title=document.createElement('div');title.className='subject-label';const name=document.createElement('strong');name.textContent=label;
    const value=document.createElement('span');value.textContent=t?.seen?Math.round(t.correct/t.seen*100)+'% · '+t.correct+'/'+t.seen:'Não praticado';title.append(name,value);
    const bar=document.createElement('div');bar.className='progress';const fill=document.createElement('div');fill.style.width=(t?.seen?t.correct/t.seen*100:0)+'%';bar.append(fill);row.append(title,bar);root.append(row);
  }
}
function saveDraft(){
  if(!attempt||attempt.finished)return;
  save(DRAFT,{mode:attempt.mode,deadline:attempt.deadline,index:attempt.index,questionIds:attempt.questions.map(q=>q.id),options:attempt.questions.map(q=>q.options),answers:attempt.answers.map(a=>a?.selected??null)});
}
function clearDraft(){if(account){save(DRAFT,null);return}try{localStorage.removeItem(DRAFT)}catch{}}
function clearTimer(){if(timer!==null){clearInterval(timer);timer=null}}
function openAttempt(){
  $('#quizMenu').classList.add('hide');$('#quizEnd').classList.add('hide');$('#quizRun').classList.remove('hide');renderQuestion();clearTimer();
  if(attempt.mode==='exam'){tick();if(!attempt.finished)timer=setInterval(tick,500)}
}
function start(mode){
  if(!['exam','review'].includes(mode))return;
  clearTimer();
  const stats=performance(history);
  if(mode==='review'&&!Object.values(stats.items).some(x=>x.seen))return;
  const questions=mode==='exam'?makeQuestions(stats):makeReview(stats);
  attempt={mode,questions,index:0,answers:Array(questions.length).fill(null),deadline:mode==='exam'?Date.now()+DURATION:null,finished:false};
  saveDraft();show('quiz');openAttempt();
}
function restoreDraft(){
  const d=read(DRAFT,null);
  if(!d||!['exam','review'].includes(d.mode)||!Array.isArray(d.questionIds)||d.questionIds.length!==(d.mode==='exam'?TOTAL:REVIEW_TOTAL)||new Set(d.questionIds).size!==d.questionIds.length||d.mode==='exam'&&!Number.isFinite(d.deadline)){clearDraft();return;}
  const questions=d.questionIds.map((id,i)=>{
    const q=byId.get(id);if(!q)return null;
    const opts=d.options?.[i];return {...q,options:Array.isArray(opts)&&opts.length===4&&new Set(opts).size===4&&opts.every(o=>q.options.includes(o))?opts:q.options};
  });
  if(questions.some(q=>!q)){clearDraft();return;}
  const answers=questions.map((q,i)=>q.options.includes(d.answers?.[i])?record(q,d.answers[i]):null);
  attempt={mode:d.mode,questions,index:Math.max(0,Math.min(questions.length-1,Number.isInteger(d.index)?d.index:0)),answers,deadline:d.deadline,finished:false};
  openAttempt();
}
function timeLeft(deadline,now=Date.now()){return Math.max(0,Math.ceil((deadline-now)/1000))}
function formatTime(sec){return [Math.floor(sec/3600),Math.floor(sec/60)%60,sec%60].map(n=>String(n).padStart(2,'0')).join(':')}
function tick(){
  if(!attempt||attempt.finished||attempt.mode!=='exam'){clearTimer();return}
  const sec=timeLeft(attempt.deadline),el=$('#quizTimer');
  if(el){el.textContent=formatTime(sec);el.parentElement.classList.toggle('timer-low',sec<=300);}
  if(sec===0){show('quiz');finish(true);}
}
function jump(index){if(!attempt||attempt.finished||index<0||index>=attempt.questions.length)return;attempt.index=index;saveDraft();renderQuestion();}
function renderQuestion(){
  const {questions,index,answers,mode}=attempt,total=questions.length,item=questions[index],panel=$('#quizRun');
  panel.innerHTML='<div class="qtop"><span>'+displayName(mode)+' · Questão '+(index+1)+' de '+total+'</span>'+(mode==='exam'?'<span class="timer-chip">Tempo restante <strong id="quizTimer">'+formatTime(timeLeft(attempt.deadline))+'</strong></span>':'<span>Treino sem limite de tempo</span>')+'</div><div class="progress"><div id="quizProgress" style="width:0%"></div></div><div class="question" tabindex="-1"></div><p class="small" id="questionTopic"></p><div id="answerList"></div><p class="small" id="answeredCount"></p><div class="row quiz-actions" style="margin-top:16px"><button id="prev" class="btn secondary" '+(index===0?'disabled':'')+'>Anterior</button><button id="next" class="btn" '+(index===total-1?'disabled':'')+'>Próxima questão</button></div><div class="question-navigator" id="questionNav" aria-label="Navegação entre questões"></div><div class="row" style="margin-top:18px"><button id="quit" class="btn secondary">Sair sem salvar</button><button id="finishExam" class="btn">'+(mode==='exam'?'Finalizar prova':'Concluir revisão')+'</button></div>';
  panel.querySelector('.question').textContent=item.question;$('#questionTopic').textContent=TOPICS[item.topic];
  item.options.forEach((opt,i)=>{
    const b=document.createElement('button');b.className='answer';b.type='button';b.textContent=String.fromCharCode(65+i)+'. '+opt;b.setAttribute('aria-pressed',String(answers[index]?.selected===opt));
    if(answers[index]?.selected===opt)b.classList.add('selected');b.addEventListener('click',()=>answer(opt,b));$('#answerList').append(b);
  });
  questions.forEach((q,i)=>{
    const b=document.createElement('button');b.type='button';b.textContent=i+1;b.dataset.index=i;b.className='question-number';if(i===index)b.setAttribute('aria-current','step');
    b.addEventListener('click',()=>jump(i));$('#questionNav').append(b);
  });
  updateAnsweredCount();$('#quit').onclick=()=>{if(confirm('Encerrar sem salvar o resultado desta tentativa?'))returnMenu()};
  $('#prev').onclick=()=>jump(index-1);$('#next').onclick=()=>jump(index+1);
  $('#finishExam').onclick=()=>{
    const blank=answers.filter(a=>!a).length;
    if(confirm(blank?'Há '+blank+' questão(ões) sem resposta. Elas contarão como erros. Finalizar mesmo assim?':'Finalizar e conferir o gabarito?'))finish(false);
  };
  panel.querySelector('.question').focus({preventScroll:true});
}
function updateAnsweredCount(){
  const n=attempt.answers.filter(Boolean).length,total=attempt.questions.length;
  $('#answeredCount').textContent=n+' de '+total+' respondidas';
  $('#quizProgress').style.width=(n/total*100)+'%';
  $$('#questionNav button').forEach((b,i)=>{b.classList.toggle('done',!!attempt.answers[i]);b.setAttribute('aria-label','Questão '+(i+1)+(attempt.answers[i]?', respondida':', pendente'));});
}
function record(q,opt){return {id:q.id,topic:q.topic,selected:opt,ok:opt===q.correct}}
function answer(opt,button){
  if(!attempt||attempt.finished)return;
  if(attempt.mode==='exam'&&timeLeft(attempt.deadline)===0){tick();return;}
  const q=attempt.questions[attempt.index];attempt.answers[attempt.index]=record(q,opt);
  $$('#answerList button').forEach(b=>{b.classList.toggle('selected',b===button);b.setAttribute('aria-pressed',String(b===button))});
  updateAnsweredCount();saveDraft();
}
function scoreAttempt(questions,answers){
  const details=questions.map((q,i)=>answers[i]||record(q,null));
  const score=details.filter(a=>a.ok).length,total=questions.length,blank=details.filter(a=>a.selected===null).length;
  return {details,score,total,blank,errors:total-score,percent:score/total*100};
}
function finish(expired=false){
  if(!attempt||attempt.finished)return;attempt.finished=true;clearTimer();clearDraft();
  const mode=attempt.mode,{details,score,total,blank,errors,percent}=scoreAttempt(attempt.questions,attempt.answers),result=mode==='exam'?getResult(score):'Revisão concluída';
  history.push({mode,category:displayName(mode),score,total,blank,errors,percent,result,details,date:new Date().toLocaleDateString('pt-BR')});
  save('sealake.history.v1',history);metrics();renderHistory();renderPerformance();$('#quizRun').classList.add('hide');
  const panel=$('#quizEnd');panel.classList.remove('hide');
  panel.innerHTML='<h2>'+displayName(mode)+' · Resultado</h2>'+(mode==='exam'?'<div class="result-status '+result.toLowerCase()+'">'+result+'</div>':'<p>Revisão concluída</p>')+(expired?'<div class="note">Tempo esgotado. A prova foi encerrada automaticamente.</div>':'')+'<div class="score">'+percent.toLocaleString('pt-BR')+'%</div><div class="result-counts"><div class="metric"><span>Acertos</span><strong>'+score+'/'+total+'</strong></div><div class="metric"><span>Erros</span><strong>'+errors+'</strong></div><div class="metric"><span>Sem resposta</span><strong>'+blank+'</strong></div></div>'+(mode==='exam'?'<p><b>Nota: '+(score/4).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2})+'/10.</b> '+(score>=MIN_ACERTOS?'Parabéns! Você atingiu o mínimo de 20 acertos.':'Você precisa de pelo menos 20 acertos. Revise o gabarito e tente novamente.')+'</p>':'<p>Use os comentários abaixo para revisar os conceitos e reforçar sua preparação.</p>')+'<p class="small">Resultado de treinamento da Sealake; não equivale à aprovação oficial da Marinha.</p><div class="row"><button class="btn" id="retry">Realizar novo Simulado</button><button class="btn secondary" id="reviewAgain">Fazer revisão inteligente</button><button class="btn secondary" id="returnMenu">Ver desempenho</button></div><h3 class="section-title">Desempenho nesta tentativa</h3><div id="attemptStats"></div><h3 class="section-title">Gabarito comentado</h3><div id="review" class="stack"></div>';
  const current={};details.forEach(a=>{const t=current[a.topic]||(current[a.topic]={seen:0,correct:0});t.seen++;if(a.ok)t.correct++});
  Object.entries(current).sort((a,b)=>a[1].correct/a[1].seen-b[1].correct/b[1].seen).forEach(([key,t])=>{const row=document.createElement('p');row.className='attempt-subject';row.textContent=TOPICS[key]+' · '+t.correct+'/'+t.seen+' acertos ('+Math.round(t.correct/t.seen*100)+'%)';$('#attemptStats').append(row)});
  details.forEach((a,i)=>{const q=attempt.questions[i],d=document.createElement('div');d.className='card';const h=document.createElement('h3');h.textContent=(a.ok?'✓ ':'✕ ')+(i+1)+'. '+q.question;const p=document.createElement('p');p.textContent='Sua resposta: '+(a.selected??'Não respondida');const c=document.createElement('p');c.textContent='Resposta correta: '+q.correct;const why=document.createElement('p');why.textContent=q.why;d.append(h,p,c,why);$('#review').append(d)});
  $('#retry').onclick=()=>start('exam');$('#reviewAgain').disabled=!Object.values(performance(history).items).some(x=>x.seen);$('#reviewAgain').onclick=()=>start('review');$('#returnMenu').onclick=returnMenu;window.scrollTo(0,0);
}
function returnMenu(){clearTimer();clearDraft();attempt=null;$('#quizRun').classList.add('hide');$('#quizEnd').classList.add('hide');$('#quizMenu').classList.remove('hide');renderHistory();renderPerformance()}
$$('[data-quiz]').forEach(b=>b.addEventListener('click',()=>start(b.dataset.quiz)));
renderHistory();renderPerformance();show(location.hash.slice(1)||'home');restoreDraft();
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&attempt&&!attempt.finished&&attempt.mode==='exam')tick()});
