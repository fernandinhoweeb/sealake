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
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.esc($title).' | Sealake</title><link rel="stylesheet" href="../sealake-palette.css"><link rel="stylesheet" href="auth.css?v=3"></head><body><header class="top"><a href="/"><img src="../logo-sealake-horizontal.webp" alt="Sealake"></a>';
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
// Additive migration: does not replace or delete existing marina records.
function boat_media_schema(PDO $db): void {
    try {
        $db->query('SELECT id FROM portal_boat_photos LIMIT 0');
        $db->query('SELECT event_id FROM portal_boat_conditions LIMIT 0');
        $db->query('SELECT boat_id FROM portal_boat_profiles LIMIT 0');
        return;
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
    }
    $db->exec("CREATE TABLE IF NOT EXISTS portal_boat_photos (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        boat_id BIGINT UNSIGNED NOT NULL,
        event_id BIGINT UNSIGNED NULL,
        stored_name CHAR(48) NOT NULL UNIQUE,
        mime VARCHAR(32) NOT NULL,
        file_size INT UNSIGNED NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(boat_id) REFERENCES portal_boats(id),
        FOREIGN KEY(event_id) REFERENCES portal_boat_events(id),
        INDEX(boat_id,event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_boat_conditions (
        event_id BIGINT UNSIGNED PRIMARY KEY,
        condition_code ENUM('ok','attention','damaged') NOT NULL,
        FOREIGN KEY(event_id) REFERENCES portal_boat_events(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_boat_profiles (
        boat_id BIGINT UNSIGNED PRIMARY KEY,
        photo_id BIGINT UNSIGNED NOT NULL,
        FOREIGN KEY(boat_id) REFERENCES portal_boats(id),
        FOREIGN KEY(photo_id) REFERENCES portal_boat_photos(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function boat_profile_field(string $label='Foto de perfil da embarcação (opcional)'): string {
    return '<label class="wide photo-field">'.esc($label).'<input type="file" name="profile_photo[]" accept="image/jpeg,image/png,image/webp"><span>Uma foto para identificação no pátio; JPG, PNG ou WebP, até 5 MB.</span></label>';
}
function set_boat_profile(PDO $db,int $boat,int $photo): void {
    if (!query($db,'SELECT id FROM portal_boat_photos WHERE id=? AND boat_id=? AND event_id IS NULL',[$photo,$boat])->fetch()) throw new InvalidArgumentException('Selecione uma foto da galeria desta embarcação.');
    query($db,'INSERT INTO portal_boat_profiles(boat_id,photo_id) VALUES(?,?) ON DUPLICATE KEY UPDATE photo_id=VALUES(photo_id)',[$boat,$photo]);
}
function boat_profile_id(PDO $db,int $boat): ?int {
    $id=query($db,'SELECT p.id FROM portal_boat_profiles bp JOIN portal_boat_photos p ON p.id=bp.photo_id AND p.boat_id=bp.boat_id WHERE bp.boat_id=? AND p.event_id IS NULL',[$boat])->fetchColumn();
    if (!$id) $id=query($db,'SELECT id FROM portal_boat_photos WHERE boat_id=? AND event_id IS NULL ORDER BY id ASC LIMIT 1',[$boat])->fetchColumn();
    return $id?(int)$id:null;
}
function boat_avatar(PDO $db,int $boat,string $name): string {
    $id=boat_profile_id($db,$boat);
    if ($id) {
        $url='/aluno/?view=photo&id='.$id;
        return '<a class="boat-avatar" href="'.esc($url).'" target="_blank" rel="noopener" aria-label="Ampliar foto de '.esc($name).'"><img src="'.esc($url).'" alt="Foto de perfil de '.esc($name).'" loading="lazy" decoding="async"></a>';
    }
    return '<div class="boat-avatar boat-avatar-empty" aria-label="Embarcação sem foto de perfil"><svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M12 3l6 9h-6M10 6 5 13h5M3 17h18l-3 4H6z"/></svg></div>';
}
function boat_profile_select(PDO $db,int $boat): string {
    $photos=query($db,'SELECT id FROM portal_boat_photos WHERE boat_id=? AND event_id IS NULL ORDER BY id ASC',[$boat])->fetchAll();
    if (!$photos) return '';
    $current=boat_profile_id($db,$boat);
    $out='<div class="profile-picker">';
    foreach ($photos as $photo) {
        $id=(int)$photo['id'];
        $out.='<form method="post">'.csrf().'<input type="hidden" name="action" value="select_boat_profile"><input type="hidden" name="boat_id" value="'.$boat.'"><input type="hidden" name="photo_id" value="'.$id.'"><button type="submit" class="profile-choice'.($id===$current?' profile-active':'').'" '.($id===$current?'disabled':'').'><img src="/aluno/?view=photo&amp;id='.$id.'" alt="Foto da galeria" loading="lazy"><span>'.($id===$current?'Foto de perfil':'Usar como perfil').'</span></button></form>';
    }
    return $out.'</div>';
}
function condition_label(?string $code): string {
    return ['ok'=>'Embarcação OK','attention'=>'Precisa de atenção','damaged'=>'Avariada'][$code??''] ?? 'Sem avaliação';
}
function condition_badge(?string $code): string {
    $code=in_array($code,['ok','attention','damaged'],true)?$code:'unknown';
    return '<span class="condition condition-'.esc($code).'"><span class="condition-dot" aria-hidden="true"></span>'.esc(condition_label($code)).'</span>';
}
function condition_current(PDO $db,int $boat): string {
    $r=query($db,'SELECT c.condition_code,e.event_date FROM portal_boat_conditions c JOIN portal_boat_events e ON e.id=c.event_id WHERE e.boat_id=? ORDER BY e.event_date DESC,e.id DESC LIMIT 1',[$boat])->fetch();
    return '<div class="condition-summary">'.condition_badge($r?$r['condition_code']:null).($r?'<small>Última avaliação: '.esc(date('d/m/Y',strtotime($r['event_date']))).'</small>':'<small>Aguardando avaliação da equipe</small>').'</div>';
}
function photo_field(string $label='Fotos (opcional)'): string {
    return '<label class="wide photo-field">'.esc($label).'<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple><span>Até 5 fotos por registro, 5 MB por foto. JPG, PNG ou WebP.</span></label>';
}
function photo_list(string $field='photos',int $max=5): array {
    $f=$_FILES[$field]??null;
    if ($f===null) return [];
    if (!is_array($f['error']??null) || count($f['error'])>$max) throw new InvalidArgumentException('Selecione até '.$max.' foto(s) por vez.');
    $result=[];
    foreach ($f['error'] as $i=>$err) {
        if ($err===UPLOAD_ERR_NO_FILE) continue;
        if ($err!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Não foi possível receber uma das fotos. Confira o tamanho e tente novamente com menos imagens.');
        $tmp=$f['tmp_name'][$i]??'';
        if (!is_string($tmp) || !is_uploaded_file($tmp)) throw new InvalidArgumentException('Arquivo de foto inválido.');
        $size=filesize($tmp);
        if (!$size || $size>5*1024*1024) throw new InvalidArgumentException('Cada foto deve ter no máximo 5 MB.');
        $info=@getimagesize($tmp);
        $mime=$info['mime']??'';
        if (!$info || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>40000000) throw new InvalidArgumentException('Use imagens JPG, PNG ou WebP válidas, com até 40 megapixels.');
        if (class_exists('finfo') && (new finfo(FILEINFO_MIME_TYPE))->file($tmp)!==$mime) throw new InvalidArgumentException('O conteúdo da foto não corresponde ao formato de imagem.');
        $result[]=['tmp'=>$tmp,'mime'=>$mime,'size'=>$size];
    }
    return $result;
}
function store_photos(PDO $db,string $private,int $boat,?int $event,array $photos,array &$created): array {
    if (!$photos) return [];
    $ids=[];
    $dir=$private.'/boat-photos';
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Pasta privada de fotos indisponível.');
    foreach ($photos as $photo) {
        $name=bin2hex(random_bytes(24));
        $path=$dir.'/'.$name;
        if (!move_uploaded_file($photo['tmp'],$path)) throw new RuntimeException('Falha no armazenamento da foto.');
        $created[]=$path;
        @chmod($path,0600);
        query($db,'INSERT INTO portal_boat_photos(boat_id,event_id,stored_name,mime,file_size) VALUES(?,?,?,?,?)',[$boat,$event,$name,$photo['mime'],$photo['size']]);
        $ids[]=(int)$db->lastInsertId();
    }
    return $ids;
}
function boat_transaction(PDO $db,callable $work): void {
    $created=[];
    $db->beginTransaction();
    try {
        $work($created);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        foreach ($created as $path) if (is_file($path)) @unlink($path);
        throw $e;
    }
}
function photo_gallery(PDO $db,int $boat,?int $event=null): void {
    $sql='SELECT id FROM portal_boat_photos WHERE boat_id=? AND '.($event===null?'event_id IS NULL':'event_id=?').' ORDER BY id DESC';
    $rows=query($db,$sql,$event===null?[$boat]:[$boat,$event])->fetchAll();
    if (!$rows) {
        if ($event===null) echo '<p class="help">Nenhuma foto cadastrada.</p>';
        return;
    }
    echo '<div class="photo-grid">';
    foreach ($rows as $row) {
        $url='/aluno/?view=photo&id='.(int)$row['id'];
        echo '<a href="'.esc($url).'" target="_blank" rel="noopener" aria-label="Abrir foto em tamanho original"><img src="'.esc($url).'" loading="lazy" decoding="async" alt="Foto da embarcação"></a>';
    }
    echo '</div>';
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
if ($isPost && stripos($_SERVER['CONTENT_TYPE']??'','multipart/form-data')!==false && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH']??0)>0) {
    http_response_code(413); exit('O envio excede o limite da hospedagem. Volte e selecione menos fotos ou imagens menores.');
}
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
    if (isset($_GET['asset']) || in_array($view,['state','photo'],true)) { http_response_code(401); exit; }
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
    if (isset($_GET['asset']) || in_array($view,['state','photo'],true)) { http_response_code(403); exit; }
    page_start('Alterar senha',$user); echo '<section class="card narrow"><h1>Alterar senha</h1><p>'.($user['must_change']?'Por segurança, troque a senha temporária antes de continuar.':'Defina uma nova senha para sua conta.').'</p><form method="post" action="/aluno/?view=password">'.csrf().'<input type="hidden" name="action" value="password"><label>Senha atual<input type="password" name="current" autocomplete="current-password" required maxlength="72"></label><label>Nova senha<input type="password" name="new" autocomplete="new-password" required minlength="12" maxlength="72"></label><label>Confirme a nova senha<input type="password" name="confirm" autocomplete="new-password" required minlength="12" maxlength="72"></label><button>Salvar senha</button></form></section>'; page_end(); exit;
}
if (in_array($user['role'],['admin','owner'],true) && ($view==='boats' || $view==='photo' || $user['role']==='owner' || in_array($action,['create_boat','add_event','add_boat_photos','upload_boat_profile','select_boat_profile'],true))) {
    try { boat_media_schema($db); }
    catch (Throwable $e) { error_log('Sealake: falha na atualização da galeria'); http_response_code(503); exit('O módulo de embarcações está temporariamente indisponível.'); }
}
if ($view==='photo') {
    if (!in_array($user['role'],['admin','owner'],true)) { http_response_code(403); exit; }
    $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) { http_response_code(404); exit; }
    $sql='SELECT p.stored_name,p.mime FROM portal_boat_photos p JOIN portal_boats b ON b.id=p.boat_id WHERE p.id=?';
    $photo=$user['role']==='admin'?query($db,$sql,[$id])->fetch():query($db,$sql.' AND b.owner_id=?',[$id,$user['id']])->fetch();
    if (!$photo || !preg_match('/^[a-f0-9]{48}$/D',$photo['stored_name'])) { http_response_code(404); exit; }
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$photo['mime']]??null;
    $path=$private.'/boat-photos/'.$photo['stored_name'];
    if (!$ext || !is_file($path) || !is_readable($path)) { http_response_code(404); exit; }
    session_write_close();
    header('Content-Type: '.$photo['mime']);
    header('Content-Disposition: inline; filename="embarcacao.'.$ext.'"');
    header('Content-Length: '.filesize($path));
    readfile($path); exit;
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
                $photos=photo_list();
                $profile=photo_list('profile_photo',1);
                boat_transaction($db,function(array &$created) use($db,$private,$owner,$name,$reg,$model,$photos,$profile) {
                    query($db,'INSERT INTO portal_boats(owner_id,name,registration,model) VALUES(?,?,?,?)',[$owner,$name,$reg,$model]);
                    $boat=(int)$db->lastInsertId();
                    $ids=store_photos($db,$private,$boat,null,$profile,$created);
                    if ($ids) set_boat_profile($db,$boat,$ids[0]);
                    store_photos($db,$private,$boat,null,$photos,$created);
                });
                flash('Embarcação cadastrada com sucesso.');
            } else {
                query($db,'UPDATE portal_boats SET owner_id=? WHERE id=?',[$owner,(int)($_POST['boat_id']??0)]); flash('Vínculo da embarcação atualizado.');
            }
        } elseif ($action==='upload_boat_profile' || $action==='select_boat_profile') {
            $boat=(int)($_POST['boat_id']??0);
            if (!query($db,'SELECT id FROM portal_boats WHERE id=?',[$boat])->fetch()) throw new InvalidArgumentException('Embarcação inválida.');
            if ($action==='upload_boat_profile') {
                $profile=photo_list('profile_photo',1);
                if (!$profile) throw new InvalidArgumentException('Selecione uma foto de perfil.');
                boat_transaction($db,function(array &$created) use($db,$private,$boat,$profile) {
                    $ids=store_photos($db,$private,$boat,null,$profile,$created);
                    set_boat_profile($db,$boat,$ids[0]);
                });
            } else {
                set_boat_profile($db,$boat,(int)($_POST['photo_id']??0));
            }
            flash('Foto de perfil atualizada.');
        } elseif ($action==='add_boat_photos') {
            $boat=(int)($_POST['boat_id']??0);
            if (!query($db,'SELECT id FROM portal_boats WHERE id=?',[$boat])->fetch()) throw new InvalidArgumentException('Embarcação inválida.');
            $photos=photo_list();
            if (!$photos) throw new InvalidArgumentException('Selecione pelo menos uma foto.');
            boat_transaction($db,function(array &$created) use($db,$private,$boat,$photos) {
                store_photos($db,$private,$boat,null,$photos,$created);
            });
            flash('Fotos adicionadas à galeria.');
        } elseif ($action==='add_event') {
            $boat=(int)($_POST['boat_id']??0); $kind=field('kind'); $date=field('event_date'); $details=field('details'); $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!query($db,'SELECT id FROM portal_boats WHERE id=?',[$boat])->fetch() || !in_array($kind,['maintenance','weekly','defect'],true) || !$parsed || $parsed->format('Y-m-d')!==$date || !$details || strlen($details)>4000) throw new InvalidArgumentException('Confira as informações do registro.');
            $condition=field('condition');
            if (!in_array($condition,['none','ok','attention','damaged'],true)) throw new InvalidArgumentException('Selecione a condição da embarcação.');
            $photos=photo_list();
            boat_transaction($db,function(array &$created) use($db,$private,$boat,$date,$kind,$details,$condition,$photos) {
                query($db,'INSERT INTO portal_boat_events(boat_id,event_date,kind,details) VALUES(?,?,?,?)',[$boat,$date,$kind,$details]);
                $event=(int)$db->lastInsertId();
                if ($condition!=='none') query($db,'INSERT INTO portal_boat_conditions(event_id,condition_code) VALUES(?,?)',[$event,$condition]);
                store_photos($db,$private,$boat,$event,$photos,$created);
            });
            flash('Histórico salvo, incluindo condição e fotos selecionadas.');
        } else { http_response_code(400); exit('Ação inválida.'); }
    } catch (InvalidArgumentException $e) { failure($e->getMessage()); } catch (Throwable $e) { error_log('Sealake: operação administrativa não concluída'); failure(in_array($action,['create_boat','transfer_boat','add_event','add_boat_photos','upload_boat_profile','select_boat_profile'],true)?'Não foi possível salvar a embarcação ou suas fotos. Tente novamente com arquivos menores.':'Não foi possível salvar. Verifique se o e-mail já está cadastrado.'); }
    redirect('/aluno/'.(in_array($action,['create_boat','transfer_boat','add_event','add_boat_photos','upload_boat_profile','select_boat_profile'],true)?'?view=boats':''));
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
    $events=query($db,'SELECT e.id,e.event_date,e.kind,e.details,c.condition_code FROM portal_boat_events e LEFT JOIN portal_boat_conditions c ON c.event_id=e.id WHERE e.boat_id=? ORDER BY e.event_date DESC,e.id DESC',[$boat])->fetchAll();
    if (!$events) { echo '<p>Não há registros para esta embarcação.</p>'; return; }
    echo '<div class="events">';
    foreach ($events as $e) {
        echo '<article><div class="event-heading"><time>'.esc(date('d/m/Y',strtotime($e['event_date']))).'</time><span class="pill">'.esc(event_label($e['kind'])).'</span>'.($e['condition_code']?condition_badge($e['condition_code']):'').'</div><p>'.nl2br(esc($e['details'])).'</p>';
        photo_gallery($db,$boat,(int)$e['id']);
        echo '</article>';
    }
    echo '</div>';
}
if ($user['role']==='owner') {
    page_start('Minhas embarcações',$user);
    echo '<h1>Minhas embarcações</h1><p>Olá, '.esc($user['name']).'. Acompanhe os cuidados e registros da marina.</p>';
    $boats=query($db,'SELECT id,name,registration,model FROM portal_boats WHERE owner_id=? ORDER BY name',[$user['id']])->fetchAll();
    if (!$boats) echo '<section class="card"><h2>Nenhuma embarcação vinculada</h2><p>A equipe Sealake fará o vínculo da sua embarcação.</p></section>';
    foreach ($boats as $boat) {
        $id=(int)$boat['id'];
        echo '<section class="card boat-card"><div class="boat-header"><div class="boat-identity">'.boat_avatar($db,$id,$boat['name']).'<div><h2>'.esc($boat['name']).'</h2><p>'.esc($boat['model'].' '.$boat['registration']).'</p></div></div>'.condition_current($db,$id).'</div><h3>Galeria da embarcação</h3>';
        photo_gallery($db,$id);
        echo '<h3>Histórico de manutenção e acompanhamento</h3>';
        show_events($db,$id);
        echo '</section>';
    }
    page_end(); exit;
}
need_admin($user);
page_start('Administração',$user);
echo '<h1>Administração Sealake</h1><p>Gerencie os acessos e o acompanhamento das embarcações.</p><div class="tabs"><a class="'.($view==='boats'?'':'selected').'" href="/aluno/">Usuários</a><a class="'.($view==='boats'?'selected':'').'" href="/aluno/?view=boats">Embarcações</a></div>';
if ($view==='boats') {
    $owners=query($db,"SELECT id,name,email FROM portal_users WHERE role='owner' AND active=1 ORDER BY name")->fetchAll();
    function options(array $owners, int $selected=0): string { $out='<option value="">Selecione</option>'; foreach ($owners as $o) $out.='<option value="'.(int)$o['id'].'" '.((int)$o['id']===$selected?'selected':'').'>'.esc($o['name'].' — '.$o['email']).'</option>'; return $out; }
    echo '<section class="card"><h2>Cadastrar embarcação</h2><form method="post" class="grid-form" enctype="multipart/form-data">'.csrf().'<input type="hidden" name="action" value="create_boat"><label>Proprietário<select name="owner_id" required>'.options($owners).'</select></label><label>Nome<input name="boat_name" required maxlength="120"></label><label>Modelo<input name="model" maxlength="120"></label><label>Inscrição<input name="registration" maxlength="100"></label>'.boat_profile_field().photo_field('Outras fotos da galeria (opcional)').'<button>Cadastrar embarcação</button></form></section>';
    $boats=query($db,'SELECT b.*,u.name owner_name FROM portal_boats b JOIN portal_users u ON u.id=b.owner_id ORDER BY b.name')->fetchAll();
    foreach ($boats as $b) {
        $id=(int)$b['id'];
        echo '<section class="card boat-card"><div class="boat-header"><div class="boat-identity">'.boat_avatar($db,$id,$b['name']).'<div><h2>'.esc($b['name']).'</h2><p>Proprietário: '.esc($b['owner_name']).' · '.esc($b['model'].' '.$b['registration']).'</p></div></div>'.condition_current($db,$id).'</div>';
        echo '<details class="profile-details"><summary>Alterar foto de perfil</summary><form method="post" enctype="multipart/form-data" class="photo-form">'.csrf().'<input type="hidden" name="action" value="upload_boat_profile"><input type="hidden" name="boat_id" value="'.$id.'">'.boat_profile_field('Enviar outra foto de perfil').'<button>Salvar foto de perfil</button></form>';
        echo boat_profile_select($db,$id);
        echo '</details><h3>Galeria da embarcação</h3>';
        photo_gallery($db,$id);
        echo '<form method="post" enctype="multipart/form-data" class="photo-form">'.csrf().'<input type="hidden" name="action" value="add_boat_photos"><input type="hidden" name="boat_id" value="'.$id.'">'.photo_field('Adicionar fotos à galeria').'<button>Adicionar fotos</button></form>';
        echo '<details><summary>Alterar proprietário</summary><form method="post">'.csrf().'<input type="hidden" name="action" value="transfer_boat"><input type="hidden" name="boat_id" value="'.$id.'"><label>Novo proprietário<select name="owner_id" required>'.options($owners,(int)$b['owner_id']).'</select></label><button>Salvar vínculo</button></form></details>';
        echo '<h3>Adicionar registro ao histórico</h3><form method="post" class="grid-form" enctype="multipart/form-data">'.csrf().'<input type="hidden" name="action" value="add_event"><input type="hidden" name="boat_id" value="'.$id.'"><label>Data<input type="date" name="event_date" value="'.esc(date('Y-m-d')).'" required></label><label>Tipo<select name="kind"><option value="maintenance">Manutenção</option><option value="weekly">Teste semanal</option><option value="defect">Ocorrência / defeito</option></select></label><label class="wide">Condição da embarcação<select name="condition" required><option value="">Selecione a condição</option><option value="ok">Embarcação OK</option><option value="attention">Precisa de atenção</option><option value="damaged">Avariada</option><option value="none">Não avaliada neste registro</option></select></label><label class="wide">Descrição<textarea name="details" required maxlength="4000"></textarea></label>'.photo_field('Anexar fotos do serviço ou avaria (opcional)').'<button>Salvar registro</button></form>';
        echo '<h3>Histórico</h3>';
        show_events($db,$id);
        echo '</section>';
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
