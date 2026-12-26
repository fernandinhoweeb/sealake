<?php
declare(strict_types=1);

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    http_response_code(403);
    exit('Acesse o portal pelo endereço HTTPS.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('SEALAKE_PORTAL');
session_set_cookie_params(['lifetime'=>0, 'path'=>'/aluno/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Lax']);
session_start();
if (!empty($_SESSION['last']) && time() - (int)$_SESSION['last'] > 7200) {
    $_SESSION = []; session_regenerate_id(true);
}
$_SESSION['last'] = time();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function esc($x): string { return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf(): string { return '<input type="hidden" name="csrf" value="'.esc($_SESSION['csrf']).'">'; }
function h(string $name): string { return esc($_POST[$name] ?? ''); }
function field(string $name): string { return trim((string)($_POST[$name] ?? '')); }
function redirect(string $url = '/aluno/'): void { header('Location: '.$url, true, 303); exit; }
function flash(string $text): void { $_SESSION['flash'] = $text; }
function password_ok(string $pass): bool { return strlen($pass) >= 12 && strlen($pass) <= 72; }
function temp_password(): string { return bin2hex(random_bytes(9)); }
function roles(string $role): string { return ['admin'=>'Administrador','student'=>'Aluno','owner'=>'Proprietário'][$role] ?? 'Desconhecido'; }
function query(PDO $db,string $sql,array $args=[]): PDOStatement { $q=$db->prepare($sql); $q->execute($args); return $q; }
function page_start(string $title, ?array $user=null): void {
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.esc($title).' | Sealake</title><link rel="stylesheet" href="../sealake-palette.css"><link rel="stylesheet" href="auth.css?v=1"></head><body><header class="top"><a href="/"><img src="../logo-sealake-horizontal.webp" alt="Sealake"></a>';
    if ($user) {
        echo '<nav><a href="/aluno/">Meu painel</a>';
        if ($user['role']==='admin') echo '<a href="/aluno/?view=student">Simulados</a>';
        echo '<a href="/aluno/?view=password">Minha senha</a><form method="post" action="/aluno/">'.csrf().'<input type="hidden" name="action" value="logout"><button class="ghost" type="submit">Sair</button></form></nav>';
    }
    echo '</header><main class="'.($user?'main':'login-wrap').'">';
    if (isset($_SESSION['flash'])) { echo '<div class="notice" role="status">'.esc($_SESSION['flash']).'</div>'; unset($_SESSION['flash']); }
}
function page_end(): void { echo '</main></body></html>'; }
function failure(string $msg): void { flash($msg); }
function need_admin(?array $user): void { if (!$user || $user['role'] !== 'admin' || $user['must_change']) { http_response_code(403); exit('Acesso não autorizado.'); } }
function login_form(): void {
    page_start('Acesso ao portal');
    echo '<section class="login card"><h1>Portal Sealake</h1><p>Acesse sua área de estudos ou acompanhe sua embarcação.</p><form method="post" action="/aluno/">'.csrf().'<input type="hidden" name="action" value="login"><label>E-mail<input name="email" type="email" autocomplete="username" required maxlength="190"></label><label>Senha<input name="password" type="password" autocomplete="current-password" required maxlength="72"></label><button type="submit">Entrar</button></form><p class="help">Esqueceu a senha? Solicite a redefinição à equipe Sealake.</p><a href="/">Voltar ao site</a></section>';
    page_end();
}
function schema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS portal_users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role ENUM('admin','student','owner') NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, must_change TINYINT(1) NOT NULL DEFAULT 1, auth_version INT UNSIGNED NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_attempt_limits (bucket CHAR(64) PRIMARY KEY, attempts INT UNSIGNED NOT NULL, expires_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_boats (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, registration VARCHAR(100) NOT NULL DEFAULT '', model VARCHAR(120) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(owner_id) REFERENCES portal_users(id), INDEX(owner_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_boat_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, boat_id BIGINT UNSIGNED NOT NULL, event_date DATE NOT NULL, kind ENUM('maintenance','weekly','defect') NOT NULL, details TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(boat_id) REFERENCES portal_boats(id), INDEX(boat_id,event_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_student_state (user_id BIGINT UNSIGNED NOT NULL, state_key VARCHAR(60) NOT NULL, state_json MEDIUMTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(user_id,state_key), FOREIGN KEY(user_id) REFERENCES portal_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
$private = dirname(__DIR__,2).'/sealake-private';
$configPath = $private.'/config.php';
if (!is_readable($configPath)) {
    http_response_code(503);
    page_start('Configuração pendente'); echo '<section class="card login"><h1>Portal em configuração</h1><p>O acesso individual estará disponível após a configuração do banco de dados.</p><a href="/">Voltar ao site</a></section>'; page_end(); exit;
}
try {
    $config = require $configPath;
    $db = new PDO('mysql:host='.($config['host']??'localhost').';dbname='.$config['database'].';charset=utf8mb4',$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
} catch (Throwable $e) { error_log('Sealake: falha de conexão ao banco'); http_response_code(503); exit('Portal temporariamente indisponível. Contate a administração.'); }
$view=(string)($_GET['view']??'');
$action=(string)($_POST['action']??'');
$isPost=$_SERVER['REQUEST_METHOD']==='POST';
if ($isPost && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf']??$_SERVER['HTTP_X_CSRF_TOKEN']??''))) {
    http_response_code(403); exit('Sessão ou solicitação inválida. Atualize a página.');
}
$initialized=false;
try { $initialized=(int)$db->query("SELECT COUNT(*) FROM portal_users WHERE role='admin'")->fetchColumn()>0; }
catch (PDOException $e) { if ($e->getCode() !== '42S02') { error_log('Sealake: erro de verificação do banco'); http_response_code(503); exit('Portal indisponível.'); } }
if (!$initialized) {
    if ($isPost && $action==='setup') {
        $key=(string)($config['setup_key']??'');
        $name=field('name'); $email=strtolower(field('email')); $password=(string)($_POST['password']??'');
        if (strlen($key)<24 || !hash_equals($key,(string)($_POST['setup_key']??''))) { usleep(400000); failure('Chave de instalação inválida.'); redirect('/aluno/?view=setup'); }
        if (!$name || strlen($name)>120 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190 || !password_ok($password)) { failure('Preencha o nome, e-mail e senha de 12 a 72 caracteres ASCII (ou até 72 bytes).'); redirect('/aluno/?view=setup'); }
        $lock='sealake:'.substr(hash('sha256',$config['database']),0,40);
        if ((int)query($db,'SELECT GET_LOCK(?, 5)',[$lock])->fetchColumn()!==1) { http_response_code(503); exit('Tente novamente.'); }
        try {
            schema($db);
            if ((int)$db->query("SELECT COUNT(*) FROM portal_users WHERE role='admin'")->fetchColumn()===0) {
                query($db,"INSERT INTO portal_users(name,email,password_hash,role,must_change) VALUES(?,?,?,'admin',0)",[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
                flash('Administrador criado. Entre com seu e-mail e senha.');
            }
        } finally { query($db,'SELECT RELEASE_LOCK(?)',[$lock]); }
        redirect();
    }
    page_start('Instalação'); echo '<section class="card login"><h1>Configurar administrador</h1><p>Instalação única do portal. Use a chave privada definida na hospedagem.</p><form method="post" action="/aluno/?view=setup">'.csrf().'<input type="hidden" name="action" value="setup"><label>Chave de instalação<input name="setup_key" type="password" required autocomplete="off"></label><label>Seu nome<input name="name" required maxlength="120"></label><label>Seu e-mail<input name="email" type="email" required maxlength="190"></label><label>Senha do administrador<input name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></label><button>Criar administrador</button></form></section>'; page_end(); exit;
}
$user=null;
if (isset($_SESSION['uid'],$_SESSION['version'])) {
    $user=query($db,'SELECT id,name,email,role,active,must_change,auth_version FROM portal_users WHERE id=?',[(int)$_SESSION['uid']])->fetch() ?: null;
    if (!$user || !$user['active'] || (int)$user['auth_version']!==(int)$_SESSION['version']) {
        $user=null; $_SESSION=[]; session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32));
    }
}
if ($isPost && $action==='logout') {
    $_SESSION=[]; session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32)); redirect();
}
if (!$user && $isPost && $action==='login') {
    $email=strtolower(field('email')); $password=(string)($_POST['password']??'');
    $ip=$_SERVER['REMOTE_ADDR']??'unknown';
    $buckets=[hash('sha256','ip:'.$ip),hash('sha256','email:'.$email)];
    $now=time();
    foreach ($buckets as $i=>$bucket) {
        query($db,"INSERT INTO portal_attempt_limits(bucket,attempts,expires_at) VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<=?,1,attempts+1),expires_at=IF(expires_at<=?,VALUES(expires_at),expires_at)",[$bucket,$now+900,$now,$now]);
        $n=(int)query($db,'SELECT attempts FROM portal_attempt_limits WHERE bucket=?',[$bucket])->fetchColumn();
        if ($n>($i===0?30:8)) { failure('Muitas tentativas. Aguarde 15 minutos e tente novamente.'); redirect(); }
    }
    $row=query($db,'SELECT * FROM portal_users WHERE email=?',[$email])->fetch();
    $hash=$row['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    if (strlen($password)>72 || !password_verify($password,$hash) || !$row || !$row['active']) { failure('E-mail ou senha inválidos.'); redirect(); }
    if (password_needs_rehash($hash,PASSWORD_DEFAULT)) query($db,'UPDATE portal_users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$row['id']]);
    query($db,'DELETE FROM portal_attempt_limits WHERE bucket=?',[$buckets[1]]);
    session_regenerate_id(true); $_SESSION=['uid'=>(int)$row['id'],'version'=>(int)$row['auth_version'],'csrf'=>bin2hex(random_bytes(32)),'last'=>time()];
    redirect();
}
if (!$user) {
    if (isset($_GET['asset']) || $view==='state') { http_response_code(401); exit; }
    login_form(); exit;
}
if ($isPost && $action==='password') {
    $current=(string)($_POST['current']??''); $new=(string)($_POST['new']??''); $confirm=(string)($_POST['confirm']??'');
    $hash=query($db,'SELECT password_hash FROM portal_users WHERE id=?',[$user['id']])->fetchColumn();
    if (strlen($current)>72 || !password_verify($current,$hash) || !password_ok($new) || $new!==$confirm || $current===$new) { failure('Confira a senha atual e escolha uma nova senha diferente, com no mínimo 12 caracteres.'); redirect('/aluno/?view=password'); }
    query($db,'UPDATE portal_users SET password_hash=?,must_change=0,auth_version=auth_version+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$user['id']]);
    $_SESSION['version']=(int)$user['auth_version']+1; session_regenerate_id(true); flash('Senha alterada com sucesso.'); redirect();
}
if ($user['must_change'] || $view==='password') {
    if (isset($_GET['asset']) || $view==='state') { http_response_code(403); exit; }
    page_start('Alterar senha',$user); echo '<section class="card narrow"><h1>Alterar senha</h1><p>'.($user['must_change']?'Por segurança, troque a senha temporária antes de continuar.':'Defina uma nova senha para sua conta.').'</p><form method="post" action="/aluno/?view=password">'.csrf().'<input type="hidden" name="action" value="password"><label>Senha atual<input type="password" name="current" autocomplete="current-password" required maxlength="72"></label><label>Nova senha<input type="password" name="new" autocomplete="new-password" required minlength="12" maxlength="72"></label><label>Confirme a nova senha<input type="password" name="confirm" autocomplete="new-password" required minlength="12" maxlength="72"></label><button>Salvar senha</button></form></section>'; page_end(); exit;
}
if (isset($_GET['asset'])) {
    if (!in_array($user['role'],['admin','student'],true) || !in_array($_GET['asset'],['portal.js','banco-questoes.js'],true)) { http_response_code(403); exit; }
    header('Content-Type: application/javascript; charset=UTF-8');
    readfile($private.'/'.$_GET['asset']); exit;
}
if ($view==='state') {
    if (!$isPost || !in_array($user['role'],['student','admin'],true)) { http_response_code(403); exit; }
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>1000000) { http_response_code(413); exit; }
    $body=json_decode(file_get_contents('php://input'),true);
    $keys=['sealake.checks.v1','sealake.history.v1','sealake.quiz.draft.v2'];
    if (!is_array($body) || !in_array($body['key']??null,$keys,true) || !array_key_exists('value',$body)) { http_response_code(400); exit; }
    $json=json_encode($body['value'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    query($db,'INSERT INTO portal_student_state(user_id,state_key,state_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE state_json=VALUES(state_json)',[$user['id'],$body['key'],$json]);
    http_response_code(204); exit;
}
if ($isPost) {
    need_admin($user);
    try {
        if ($action==='create_user') {
            $name=field('name'); $email=strtolower(field('email')); $role=field('role');
            if (!$name || strlen($name)>120 || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($role,['student','owner'],true)) throw new InvalidArgumentException('Confira o nome, e-mail e perfil.');
            $password=temp_password();
            query($db,'INSERT INTO portal_users(name,email,password_hash,role) VALUES(?,?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);
            flash('Usuário criado. Senha temporária de '. $email .': '.$password.' (será exigida a troca no primeiro acesso).');
        } elseif ($action==='reset_user' || $action==='toggle_user' || $action==='edit_user') {
            $id=(int)($_POST['id']??0);
            $target=query($db,"SELECT * FROM portal_users WHERE id=? AND role<>'admin'",[$id])->fetch();
            if (!$target) throw new InvalidArgumentException('Usuário inválido.');
            if ($action==='reset_user') {
                $password=temp_password();
                query($db,'UPDATE portal_users SET password_hash=?,must_change=1,auth_version=auth_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$id]);
                flash('Nova senha temporária de '.$target['email'].': '.$password.' (o aluno ou proprietário deverá trocá-la).');
            } elseif ($action==='toggle_user') {
                query($db,'UPDATE portal_users SET active=1-active,auth_version=auth_version+1 WHERE id=?',[$id]);
                flash('Situação da conta atualizada.');
            } else {
                $name=field('name'); $email=strtolower(field('email')); $role=field('role');
                if (!$name || strlen($name)>120 || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($role,['student','owner'],true)) throw new InvalidArgumentException('Confira os dados.');
                if ($role!=='owner' && (int)query($db,'SELECT COUNT(*) FROM portal_boats WHERE owner_id=?',[$id])->fetchColumn()>0) throw new InvalidArgumentException('Transfira as embarcações antes de mudar o perfil.');
                query($db,'UPDATE portal_users SET name=?,email=?,role=?,auth_version=auth_version+1 WHERE id=?',[$name,$email,$role,$id]);
                flash('Usuário atualizado.');
            }
        } elseif ($action==='create_boat' || $action==='transfer_boat') {
            $owner=(int)($_POST['owner_id']??0);
            if (!query($db,"SELECT id FROM portal_users WHERE id=? AND role='owner'",[$owner])->fetch()) throw new InvalidArgumentException('Selecione um proprietário.');
            if ($action==='create_boat') {
                $name=field('boat_name'); $reg=field('registration'); $model=field('model');
                if (!$name || strlen($name)>120 || strlen($reg)>100 || strlen($model)>120) throw new InvalidArgumentException('Confira os dados da embarcação.');
                query($db,'INSERT INTO portal_boats(owner_id,name,registration,model) VALUES(?,?,?,?)',[$owner,$name,$reg,$model]); flash('Embarcação cadastrada.');
            } else {
                query($db,'UPDATE portal_boats SET owner_id=? WHERE id=?',[$owner,(int)($_POST['boat_id']??0)]); flash('Vínculo da embarcação atualizado.');
            }
        } elseif ($action==='add_event') {
            $boat=(int)($_POST['boat_id']??0); $kind=field('kind'); $date=field('event_date'); $details=field('details'); $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!query($db,'SELECT id FROM portal_boats WHERE id=?',[$boat])->fetch() || !in_array($kind,['maintenance','weekly','defect'],true) || !$parsed || $parsed->format('Y-m-d')!==$date || !$details || strlen($details)>4000) throw new InvalidArgumentException('Confira as informações do registro.');
            query($db,'INSERT INTO portal_boat_events(boat_id,event_date,kind,details) VALUES(?,?,?,?)',[$boat,$date,$kind,$details]); flash('Registro salvo no histórico.');
        } else { http_response_code(400); exit('Ação inválida.'); }
    } catch (InvalidArgumentException $e) { failure($e->getMessage()); } catch (PDOException $e) { error_log('Sealake: operação administrativa não concluída'); failure('Não foi possível salvar. Verifique se o e-mail já está cadastrado.'); }
    redirect('/aluno/'.(in_array($action,['create_boat','transfer_boat','add_event'],true)?'?view=boats':''));
}
if ($user['role']==='student' || ($user['role']==='admin' && $view==='student')) {
    $state=[];
    foreach (query($db,'SELECT state_key,state_json FROM portal_student_state WHERE user_id=?',[$user['id']])->fetchAll() as $row) $state[$row['state_key']]=json_decode($row['state_json'],true);
    $js=json_encode(['state'=>(object)$state,'csrf'=>$_SESSION['csrf']],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $html=file_get_contents($private.'/portal.html');
    if ($html===false) { http_response_code(503); exit('Portal em atualização.'); }
    $html=preg_replace('~<div class="preview" role="status">.*?</div>~s','',$html,1);
    $nav='<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><span>'.esc($user['name']).'</span><a href="/aluno/?view=password" style="font-size:13px">Minha senha</a>'.($user['role']==='admin'?'<a href="/aluno/" style="font-size:13px">Administração</a>':'').'<form method="post" action="/aluno/" style="margin:0">'.csrf().'<input type="hidden" name="action" value="logout"><button type="submit" class="btn secondary" style="margin:0;padding:6px 10px;min-height:0">Sair</button></form></div>';
    $html=str_replace('<span>Portal de formação náutica</span>',$nav,$html);
    $html=str_replace('<script src="./banco-questoes.js?v=400"></script>','<script>window.sealakeAccount='.$js.';</script><script src="/aluno/?asset=banco-questoes.js"></script>',$html);
    $html=str_replace('<script src="./portal.js?v=smart-v2"></script>','<script src="/aluno/?asset=portal.js"></script>',$html);
    echo $html; exit;
}
function event_label(string $kind): string { return ['maintenance'=>'Manutenção','weekly'=>'Teste semanal','defect'=>'Ocorrência / defeito'][$kind]??$kind; }
function show_events(PDO $db, int $boat): void {
    $events=query($db,'SELECT event_date,kind,details FROM portal_boat_events WHERE boat_id=? ORDER BY event_date DESC,id DESC',[$boat])->fetchAll();
    if (!$events) { echo '<p>Não há registros para esta embarcação.</p>'; return; }
    echo '<div class="events">'; foreach ($events as $e) { echo '<article><span class="pill">'.esc(event_label($e['kind'])).'</span> <time>'.esc(date('d/m/Y',strtotime($e['event_date']))).'</time><p>'.nl2br(esc($e['details'])).'</p></article>'; } echo '</div>';
}
if ($user['role']==='owner') {
    page_start('Minhas embarcações',$user);
    echo '<h1>Minhas embarcações</h1><p>Olá, '.esc($user['name']).'. Acompanhe os cuidados e registros da marina.</p>';
    $boats=query($db,'SELECT id,name,registration,model FROM portal_boats WHERE owner_id=? ORDER BY name',[$user['id']])->fetchAll();
    if (!$boats) echo '<section class="card"><h2>Nenhuma embarcação vinculada</h2><p>A equipe Sealake fará o vínculo da sua embarcação.</p></section>';
    foreach ($boats as $boat) { echo '<section class="card"><h2>'.esc($boat['name']).'</h2><p>'.esc($boat['model'].' '.$boat['registration']).'</p><h3>Histórico de manutenções e testes</h3>'; show_events($db,(int)$boat['id']); echo '</section>'; }
    page_end(); exit;
}
need_admin($user);
page_start('Administração',$user);
echo '<h1>Administração Sealake</h1><p>Gerencie os acessos e o acompanhamento das embarcações.</p><div class="tabs"><a class="'.($view==='boats'?'':'selected').'" href="/aluno/">Usuários</a><a class="'.($view==='boats'?'selected':'').'" href="/aluno/?view=boats">Embarcações</a></div>';
if ($view==='boats') {
    $owners=query($db,"SELECT id,name,email FROM portal_users WHERE role='owner' AND active=1 ORDER BY name")->fetchAll();
    function options(array $owners, int $selected=0): string { $out='<option value="">Selecione</option>'; foreach ($owners as $o) $out.='<option value="'.(int)$o['id'].'" '.((int)$o['id']===$selected?'selected':'').'>'.esc($o['name'].' — '.$o['email']).'</option>'; return $out; }
    echo '<section class="card"><h2>Cadastrar embarcação</h2><form method="post" class="grid-form">'.csrf().'<input type="hidden" name="action" value="create_boat"><label>Proprietário<select name="owner_id" required>'.options($owners).'</select></label><label>Nome<input name="boat_name" required maxlength="120"></label><label>Modelo<input name="model" maxlength="120"></label><label>Inscrição<input name="registration" maxlength="100"></label><button>Cadastrar embarcação</button></form></section>';
    $boats=query($db,'SELECT b.*,u.name owner_name FROM portal_boats b JOIN portal_users u ON u.id=b.owner_id ORDER BY b.name')->fetchAll();
    foreach ($boats as $b) {
        echo '<section class="card"><h2>'.esc($b['name']).'</h2><p>Proprietário: '.esc($b['owner_name']).' · '.esc($b['model'].' '.$b['registration']).'</p><details><summary>Alterar proprietário</summary><form method="post">'.csrf().'<input type="hidden" name="action" value="transfer_boat"><input type="hidden" name="boat_id" value="'.(int)$b['id'].'"><label>Novo proprietário<select name="owner_id" required>'.options($owners,(int)$b['owner_id']).'</select></label><button>Salvar vínculo</button></form></details><h3>Adicionar registro</h3><form method="post" class="grid-form">'.csrf().'<input type="hidden" name="action" value="add_event"><input type="hidden" name="boat_id" value="'.(int)$b['id'].'"><label>Data<input type="date" name="event_date" value="'.esc(date('Y-m-d')).'" required></label><label>Tipo<select name="kind"><option value="maintenance">Manutenção</option><option value="weekly">Teste semanal</option><option value="defect">Ocorrência / defeito</option></select></label><label class="wide">Descrição<textarea name="details" required maxlength="4000"></textarea></label><button>Registrar</button></form><h3>Histórico</h3>'; show_events($db,(int)$b['id']); echo '</section>';
    }
} else {
    $users=query($db,"SELECT id,name,email,role,active,must_change FROM portal_users WHERE role<>'admin' ORDER BY name")->fetchAll();
    $students=count(array_filter($users,fn($u)=>$u['role']==='student')); $owners=count($users)-$students;
    echo '<div class="metrics"><div class="card"><span>Usuários</span><strong>'.count($users).'</strong></div><div class="card"><span>Alunos</span><strong>'.$students.'</strong></div><div class="card"><span>Proprietários</span><strong>'.$owners.'</strong></div></div><section class="card"><h2>Novo usuário</h2><form method="post" class="grid-form">'.csrf().'<input type="hidden" name="action" value="create_user"><label>Nome completo<input name="name" required maxlength="120"></label><label>E-mail<input name="email" type="email" required maxlength="190"></label><label>Perfil<select name="role"><option value="student">Aluno</option><option value="owner">Proprietário</option></select></label><button>Cadastrar e gerar senha</button></form><p class="help">Uma senha temporária será gerada e exibida apenas após o cadastro.</p></section><section class="card"><h2>Usuários cadastrados</h2>';
    if (!$users) echo '<p>Nenhum usuário cadastrado ainda.</p>';
    foreach ($users as $u) {
        $id=(int)$u['id']; echo '<article class="user"><div><strong>'.esc($u['name']).'</strong><p>'.esc($u['email']).'</p><span class="pill">'.esc(roles($u['role'])).'</span> <span class="pill '.($u['active']?'':'inactive').'">'.($u['active']?'Ativo':'Desativado').'</span>'.($u['must_change']?' <span class="pill">Senha temporária</span>':'').'</div><div class="actions"><form method="post">'.csrf().'<input type="hidden" name="action" value="reset_user"><input type="hidden" name="id" value="'.$id.'"><button class="secondary">Redefinir senha</button></form><form method="post">'.csrf().'<input type="hidden" name="action" value="toggle_user"><input type="hidden" name="id" value="'.$id.'"><button class="secondary">'.($u['active']?'Desativar':'Ativar').'</button></form></div><details class="wide"><summary>Editar usuário</summary><form method="post" class="grid-form">'.csrf().'<input type="hidden" name="action" value="edit_user"><input type="hidden" name="id" value="'.$id.'"><label>Nome<input name="name" value="'.esc($u['name']).'" required maxlength="120"></label><label>E-mail<input type="email" name="email" value="'.esc($u['email']).'" required maxlength="190"></label><label>Perfil<select name="role"><option value="student" '.($u['role']==='student'?'selected':'').'>Aluno</option><option value="owner" '.($u['role']==='owner'?'selected':'').'>Proprietário</option></select></label><button>Salvar usuário</button></form></details></article>';
    }
    echo '</section>';
}
page_end();
