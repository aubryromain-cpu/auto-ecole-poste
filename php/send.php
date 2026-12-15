<?php
/**
 * Réception des formulaires du site (contact, rappel, pré-inscription).
 *
 * - Compatible PHP 7.4 et 8.x, aucune dépendance (mbstring facultatif).
 * - Héberger avec le site sur un serveur PHP disposant de la fonction mail().
 * - Seule la section CONFIGURATION ci-dessous est à adapter.
 *
 * Protections : origine same-origin obligatoire, Content-Type JSON, taille limitée,
 * liste blanche de champs, validation stricte, jeton horodaté SIGNÉ (GET ?t=1),
 * champ piège, limite par IP (5/h) et globale, anti-doublon, verrouillage flock,
 * aucune donnée personnelle dans les journaux, aucun détail technique dans les réponses.
 *
 * ---------------------------------------------------------------------------
 * OPTION SMTP (recommandée si mail() est filtré ou classé en spam)
 * ---------------------------------------------------------------------------
 * mail() dépend de la configuration de l'hébergeur. Pour passer par un compte SMTP :
 *   1. Installer PHPMailer à côté du site (HORS de la racine web) :
 *        composer require phpmailer/phpmailer
 *   2. Remplacer le contenu de la fonction ae_send_mail() par :
 *        require '/chemin/hors/racine/vendor/autoload.php';
 *        $m = new PHPMailer\PHPMailer\PHPMailer(true);
 *        $m->isSMTP(); $m->Host = 'smtp.exemple.fr'; $m->SMTPAuth = true;
 *        $m->Username = 'no-reply@auto-ecole-poste.fr';
 *        $m->Password = getenv('AE_SMTP_PASSWORD');   // variable d'environnement, jamais en clair ici
 *        $m->SMTPSecure = 'tls'; $m->Port = 587; $m->CharSet = 'UTF-8';
 *        $m->setFrom($cfg['from'], 'Site auto-ecole'); $m->addAddress($cfg['to']);
 *        if ($replyTo !== '') { $m->addReplyTo($replyTo); }
 *        $m->Subject = $subjectPlain; $m->Body = $bodyPlain;
 *        try { return $m->send(); } catch (Exception $e) { return false; }
 *   (ne jamais écrire le mot de passe SMTP dans ce fichier : il est publié avec le site).
 * ---------------------------------------------------------------------------
 */

/* ============================== CONFIGURATION ============================== */
$CFG = array(
    'to'              => 'aeposte@gmail.com',                  // destinataire des demandes
    'from'            => 'no-reply@auto-ecole-poste.fr',       // expéditeur (adresse du domaine du site)
    'origins'         => array('https://auto-ecole-poste.fr', 'https://www.auto-ecole-poste.fr'),
    'trust_proxy'     => false,        // true UNIQUEMENT derrière un proxy/CDN de confiance...
    'trusted_proxies' => array(),      // ...dont il faut lister les IP/CIDR ici (ex. array('10.0.0.0/8'))
    'per_ip_hour'     => 5,            // envois max par heure et par IP (IPv6 : par /64)
    'global_hour'     => 40,           // envois max par heure, tous visiteurs confondus
    'global_day'      => 150,          // envois max par jour, tous visiteurs confondus
    'min_delay_ms'    => 3000,         // délai minimal entre l'affichage du formulaire et l'envoi
    'token_ttl_s'     => 21600,        // validité du jeton (6 h)
    'dup_window_s'    => 600,          // un message identique dans cette fenêtre est ignoré
    'max_body'        => 16384,        // octets
    'state_dir'       => '',           // dossier d'état privé ; vide = détection automatique (voir ae_state_dir)
    'envelope_from'   => false,        // true => mail(..., '-f'.from) ; à activer si l'hébergeur l'exige/l'autorise
    'phone'           => '04 67 74 67 34',
);
/* =========================== FIN DE LA CONFIGURATION ======================= */

@ini_set('display_errors', '0');
@ini_set('html_errors', '0');
@date_default_timezone_set('Europe/Paris');

/* ------------------------------------------------------------------ réponses */
function ae_headers()
{
    if (function_exists('header_remove')) { @header_remove('X-Powered-By'); }
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, max-age=0');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cross-Origin-Resource-Policy: same-origin');
    // Volontairement AUCUN en-tête Access-Control-* : le point d'entrée n'est pas ouvert aux autres origines.
}

function ae_out($status, $ok, $msg, $err, $extra = array())
{
    http_response_code($status);
    $p = array('ok' => (bool)$ok, 'message' => (string)$msg, 'error' => (string)$err);
    foreach ($extra as $k => $v) { $p[$k] = $v; }
    echo json_encode($p, JSON_UNESCAPED_UNICODE);
    exit;
}

function ae_fail($status, $code, $err, $dir = '')
{
    ae_log($dir, $code . ' ' . $status);
    ae_out($status, false, '', $err);
}

/* Journal technique : date + code d'événement uniquement. Jamais d'IP, de nom, d'email ni de contenu. */
function ae_log($dir, $line)
{
    $line = date('Y-m-d H:i:s') . ' ' . preg_replace('/[^A-Za-z0-9_ .:-]/', '', (string)$line) . "\n";
    if ($dir === '') { @error_log('[ae-send] ' . trim($line)); return; }
    $f = $dir . '/errors.log';
    if (@filesize($f) > 200000) { @rename($f, $f . '.1'); }
    @file_put_contents($f, $line, FILE_APPEND | LOCK_EX);
}

/* ------------------------------------------------------- texte : repli sans mbstring */
function ae_substr($s, $n)
{
    $n = (int)$n;
    if (function_exists('mb_substr')) { return mb_substr($s, 0, $n, 'UTF-8'); }
    if (preg_match('/^.{0,' . $n . '}/su', $s, $m)) { return $m[0]; }
    $s = substr($s, 0, $n);                       // dernier recours : coupe octets puis retire l'éventuel caractère tronqué
    if (function_exists('iconv')) { $t = @iconv('UTF-8', 'UTF-8//IGNORE', $s); return $t === false ? '' : $t; }
    return preg_match('//u', $s) ? $s : '';
}

function ae_str($v)
{
    if (is_bool($v)) { return $v ? 'oui' : 'non'; }
    if (is_int($v) || is_float($v)) { return (string)$v; }
    return is_string($v) ? $v : '';
}

/* Nettoie une valeur : UTF-8 valide, sans caractères de contrôle ni de formatage (CR/LF, NUL,
   inversion bidi U+202E, U+2028...). $multi autorise les sauts de ligne (champ message). */
function ae_clean($v, $max, $multi = false)
{
    $v = ae_str($v);
    if ($v === '' || !preg_match('//u', $v)) { return ''; }
    $v = str_replace(array("\r\n", "\r"), "\n", $v);
    if ($multi) {
        $v = str_replace("\t", ' ', $v);
        $v = preg_replace('/(?!\n)[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', '', $v);
        if ($v === null) { return ''; }
        $v = preg_replace("/\n{3,}/", "\n\n", $v);
    } else {
        $v = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $v);
        if ($v === null) { return ''; }
        $v = preg_replace('/\s+/u', ' ', $v);
    }
    if ($v === null) { return ''; }
    return trim(ae_substr(trim($v), $max));
}

/* En-tête Subject : mots encodés RFC 2047 de 36 octets max (<= 75 caractères chacun), sur une seule ligne. */
function ae_mime_subject($s)
{
    $words = array(); $cur = '';
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars)) { $chars = array(); }
    foreach ($chars as $ch) {
        if (strlen($cur) + strlen($ch) > 36) { $words[] = '=?UTF-8?B?' . base64_encode($cur) . '?='; $cur = ''; }
        $cur .= $ch;
    }
    if ($cur !== '') { $words[] = '=?UTF-8?B?' . base64_encode($cur) . '?='; }
    return implode(' ', $words);
}

/* ------------------------------------------------------------------ IP */
function ae_cidr($ip, $cidr)
{
    $p = explode('/', $cidr, 2);
    $a = @inet_pton($ip); $b = @inet_pton($p[0]);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) { return false; }
    $bits = isset($p[1]) ? (int)$p[1] : strlen($a) * 8;
    $bits = max(0, min($bits, strlen($a) * 8));
    $full = (int)floor($bits / 8); $rem = $bits % 8;
    if ($full > 0 && substr($a, 0, $full) !== substr($b, 0, $full)) { return false; }
    if ($rem > 0) {
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        if ((ord($a[$full]) & $mask) !== (ord($b[$full]) & $mask)) { return false; }
    }
    return true;
}

function ae_ip_in($ip, $list)
{
    foreach ($list as $e) { if (ae_cidr($ip, (string)$e)) { return true; } }
    return false;
}

/* IP du visiteur. X-Forwarded-For n'est lu QUE si la requête vient d'un proxy déclaré de confiance,
   et on le remonte de droite à gauche (la partie gauche est falsifiable par le client). */
function ae_client_ip($cfg)
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
    if (!filter_var($ip, FILTER_VALIDATE_IP)) { return ''; }
    if ($cfg['trust_proxy'] && $cfg['trusted_proxies'] && ae_ip_in($ip, $cfg['trusted_proxies'])
        && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = array_reverse(array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])));
        foreach ($parts as $p) {
            if (!filter_var($p, FILTER_VALIDATE_IP)) { break; }
            $ip = $p;
            if (!ae_ip_in($p, $cfg['trusted_proxies'])) { break; }
        }
    }
    return $ip;
}

/* Clé de regroupement : IPv4 telle quelle, IPv6 réduite au /64 (sinon 2^64 adresses = limite contournée). */
function ae_ip_key($ip)
{
    $b = $ip === '' ? false : @inet_pton($ip);
    if ($b === false) { return 'unknown'; }
    if (strlen($b) === 16) {
        if (substr($b, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") { $b = substr($b, 12); }   // IPv4 mappée
        else { $b = substr($b, 0, 8); }
    }
    return bin2hex($b);
}

/* ---------------------------------------------------- dossier d'état privé + secret */
function ae_prepare_dir($p, $checkOwner)
{
    if (is_link($p)) { return false; }
    if (!is_dir($p) && !@mkdir($p, 0700, true) && !is_dir($p)) { return false; }
    if (is_link($p)) { return false; }
    if ($checkOwner) {                           // dossier dans /tmp partagé : doit nous appartenir
        $me = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        $o = @fileowner($p);
        if ($o !== false && $o !== $me) { return false; }
    }
    @chmod($p, 0700);
    return is_writable($p);
}

/* Ordre : 1) state_dir configuré ; 2) dossier "ae_state" à côté de la racine web (hors web) ;
   3) sous-dossier privé (0700) du tmp système, propre à ce script et à cet utilisateur. */
function ae_state_dir($cfg)
{
    static $d = null;
    if ($d !== null) { return $d; }
    if ($cfg['state_dir'] !== '' && ae_prepare_dir($cfg['state_dir'], false)) { return $d = rtrim($cfg['state_dir'], '/'); }
    $root = isset($_SERVER['DOCUMENT_ROOT']) ? @realpath((string)$_SERVER['DOCUMENT_ROOT']) : false;
    if ($root && ae_prepare_dir(dirname($root) . '/ae_state', false)) { return $d = dirname($root) . '/ae_state'; }
    $uid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
    $tmp = rtrim(sys_get_temp_dir(), '/') . '/ae_' . substr(hash('sha256', __DIR__ . '|' . $uid), 0, 16);
    if (ae_prepare_dir($tmp, true)) { return $d = $tmp; }
    return $d = '';
}

/* Secret aléatoire persistant (création exclusive = pas de course entre requêtes simultanées). */
function ae_secret($dir)
{
    static $s = null;
    if ($s !== null) { return $s; }
    if ($dir !== '') {
        $f = $dir . '/secret.key';
        for ($i = 0; $i < 4; $i++) {
            $v = @file_get_contents($f);
            if ($v !== false && strlen(trim($v)) >= 32) { return $s = trim($v); }
            try { $new = bin2hex(random_bytes(32)); }
            catch (Exception $e) { $new = hash('sha256', uniqid('', true) . mt_rand() . microtime()); }
            $h = @fopen($f, 'x');
            if ($h) { fwrite($h, $new); fclose($h); @chmod($f, 0600); return $s = $new; }
            usleep(60000);                         // un autre processus vient de le créer : on relit
        }
    }
    // Mode dégradé (dossier d'état indisponible) : secret dérivé du serveur, inconnu d'un attaquant distant.
    return $s = hash('sha256', __FILE__ . '|' . @filemtime(__FILE__) . '|' . @fileinode(__FILE__) . '|' . php_uname('n'));
}

/* ------------------------------------------------------------- jeton horodaté signé */
function ae_token($secret)
{
    $ms = sprintf('%.0f', microtime(true) * 1000);
    return $ms . '.' . substr(hash_hmac('sha256', 'ts|' . $ms, $secret), 0, 32);
}

/* Retourne '' si valide, sinon un code : tok_format | tok_sig | tok_fast | tok_old */
function ae_token_check($tok, $secret, $cfg)
{
    if (!is_string($tok) || !preg_match('/^(\d{13})\.([a-f0-9]{32})$/', $tok, $m)) { return 'tok_format'; }
    if (!hash_equals(substr(hash_hmac('sha256', 'ts|' . $m[1], $secret), 0, 32), $m[2])) { return 'tok_sig'; }
    $age = microtime(true) * 1000 - (float)$m[1];
    if ($age < $cfg['min_delay_ms']) { return 'tok_fast'; }
    if ($age > $cfg['token_ttl_s'] * 1000) { return 'tok_old'; }
    return '';
}

/* ------------------------------------------------ limite de débit (verrou flock) */
function ae_read_hits($f, $cutoff)
{
    $raw = @file_get_contents($f);
    if ($raw === false || $raw === '') { return array(); }
    $o = array();
    foreach (explode(',', $raw) as $t) { $t = (int)$t; if ($t > $cutoff) { $o[] = $t; } }
    return $o;
}
function ae_write_hits($f, $hits)
{
    if (!$hits) { @unlink($f); return; }
    @file_put_contents($f, implode(',', $hits));
}
function ae_gc($dir, $now)
{
    $list = @scandir($dir);
    if (!is_array($list)) { return; }
    foreach ($list as $n) {
        if (strpos($n, 'rl_') !== 0 && strpos($n, 'dd_') !== 0) { continue; }
        $t = @filemtime($dir . '/' . $n);
        if ($t !== false && $t < $now - 7200) { @unlink($dir . '/' . $n); }
    }
}

/* Purge au plus toutes les 10 minutes (marqueur gc_stamp), déclenchée par l'activité du formulaire. */
function ae_gc_maybe($dir, $now)
{
    $t = @filemtime($dir . '/gc_stamp');
    if ($t !== false && $t > $now - 600) { return; }
    @touch($dir . '/gc_stamp', $now);
    ae_gc($dir, $now);
}

/* Vérifie ET enregistre atomiquement. Retourne 'ok' | 'ip' | 'global' | 'dup' | 'skip' (stockage indisponible). */
function ae_reserve($dir, $secret, $ipkey, $dupHash, $cfg)
{
    if ($dir === '') { return 'skip'; }
    $lk = @fopen($dir . '/lock', 'c');
    if (!$lk) { return 'skip'; }
    if (!flock($lk, LOCK_EX)) { fclose($lk); return 'skip'; }
    $now = time(); $res = 'ok';
    $fIp  = $dir . '/rl_' . substr(hash_hmac('sha256', 'ip|' . $ipkey, $secret), 0, 32);
    $fGl  = $dir . '/rg_all';
    $fDup = $dir . '/dd_' . substr(hash_hmac('sha256', 'dd|' . $dupHash, $secret), 0, 32);
    $ipHits = ae_read_hits($fIp, $now - 3600);
    $glHits = ae_read_hits($fGl, $now - 86400);
    $glHour = 0;
    foreach ($glHits as $t) { if ($t > $now - 3600) { $glHour++; } }
    $dupT = @filemtime($fDup);
    if ($dupT !== false && $dupT > $now - $cfg['dup_window_s']) { $res = 'dup'; }
    elseif (count($ipHits) >= $cfg['per_ip_hour']) { $res = 'ip'; }
    elseif ($glHour >= $cfg['global_hour'] || count($glHits) >= $cfg['global_day']) { $res = 'global'; }
    else {
        $ipHits[] = $now; $glHits[] = $now;
        ae_write_hits($fIp, $ipHits); ae_write_hits($fGl, $glHits);
        @file_put_contents($fDup, '');
        @touch($fDup, $now);
    }
    ae_gc_maybe($dir, $now);                               // nettoyage des vieux fichiers
    flock($lk, LOCK_UN); fclose($lk);
    return $res;
}

/* Annule une réservation (échec d'envoi : le visiteur ne doit pas perdre une tentative). */
function ae_release($dir, $secret, $ipkey, $dupHash)
{
    if ($dir === '') { return; }
    $lk = @fopen($dir . '/lock', 'c');
    if (!$lk || !flock($lk, LOCK_EX)) { if ($lk) { fclose($lk); } return; }
    $now = time();
    $fIp = $dir . '/rl_' . substr(hash_hmac('sha256', 'ip|' . $ipkey, $secret), 0, 32);
    foreach (array(array($fIp, 3600), array($dir . '/rg_all', 86400)) as $x) {
        $h = ae_read_hits($x[0], $now - $x[1]);
        if ($h) { array_pop($h); }
        ae_write_hits($x[0], $h);
    }
    @unlink($dir . '/dd_' . substr(hash_hmac('sha256', 'dd|' . $dupHash, $secret), 0, 32));
    flock($lk, LOCK_UN); fclose($lk);
}

/* ------------------------------------------------------------------ contrôles de requête */
function ae_origin_ok($cfg)
{
    $sfs = isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? strtolower(trim((string)$_SERVER['HTTP_SEC_FETCH_SITE'])) : '';
    if ($sfs !== '' && $sfs !== 'same-origin') { return false; }
    $allowed = array_map('strtolower', $cfg['origins']);
    $o = isset($_SERVER['HTTP_ORIGIN']) ? trim((string)$_SERVER['HTTP_ORIGIN']) : '';
    if ($o !== '') { return in_array(strtolower(rtrim($o, '/')), $allowed, true); }   // "null" => refusé
    $r = isset($_SERVER['HTTP_REFERER']) ? trim((string)$_SERVER['HTTP_REFERER']) : '';
    if ($r !== '') {
        $p = @parse_url($r);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) { return false; }
        $org = strtolower($p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''));
        return in_array($org, $allowed, true);
    }
    return false;       // ni Origin ni Referer : un navigateur en envoie toujours un des deux sur un POST
}

/* ------------------------------------------------------------------ envoi */
function ae_send_mail($cfg, $subjectPlain, $bodyPlain, $replyTo)
{
    $headers = array(
        'From: Site auto-ecole <' . $cfg['from'] . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: quoted-printable',
    );
    if ($replyTo !== '') { $headers[] = 'Reply-To: ' . $replyTo; }   // adresse seule, validée : pas de nom affiché
    $subject = ae_mime_subject($subjectPlain);
    $body = quoted_printable_encode($bodyPlain);
    if ($cfg['envelope_from']) { return @mail($cfg['to'], $subject, $body, implode("\r\n", $headers), '-f' . $cfg['from']); }
    return @mail($cfg['to'], $subject, $body, implode("\r\n", $headers));
}

function ae_valid_email($e)
{
    return $e !== '' && strlen($e) <= 200 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false
        && preg_match('/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9](?:[A-Za-z0-9.\-]*[A-Za-z0-9])?\.[A-Za-z]{2,}$/', $e) === 1;
}
function ae_valid_tel($t)
{
    return preg_match('/^[0-9 +().\-]{8,20}$/', $t) === 1 && preg_match_all('/[0-9]/', $t) >= 8;
}
function ae_valid_date($s)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) { return false; }
    if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) { return false; }
    return (int)$m[1] >= 1900 && $s <= date('Y-m-d');
}

/* ================================== TRAITEMENT ================================== */
ae_headers();
$DIR = '';
try {
    $method = isset($_SERVER['REQUEST_METHOD']) ? (string)$_SERVER['REQUEST_METHOD'] : '';
    $DIR = ae_state_dir($CFG);
    $SECRET = ae_secret($DIR);

    // Jeton horodaté signé : le formulaire le demande à l'affichage (GET ?t=1)
    if ($method === 'GET' && isset($_GET['t'])) {
        if ($DIR !== '') { ae_gc_maybe($DIR, time()); }
        ae_out(200, true, '', '', array('tok' => ae_token($SECRET)));
    }
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        ae_fail(405, 'method', 'Requête non autorisée.', $DIR);
    }

    if (!ae_origin_ok($CFG)) { ae_fail(403, 'origin', 'Requête refusée.', $DIR); }

    $ct = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim((string)$_SERVER['CONTENT_TYPE'])) : '';
    if (strpos($ct, 'application/json') !== 0) { ae_fail(415, 'ctype', 'Requête invalide.', $DIR); }

    $len = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if ($len > $CFG['max_body']) { ae_fail(413, 'size', 'Message trop volumineux.', $DIR); }
    $raw = @file_get_contents('php://input', false, null, 0, $CFG['max_body'] + 1);   // lecture bornée
    if ($raw === false || $raw === '') { ae_fail(400, 'empty', 'Requête invalide.', $DIR); }
    if (strlen($raw) > $CFG['max_body']) { ae_fail(413, 'size', 'Message trop volumineux.', $DIR); }
    $d = json_decode($raw, true, 8);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($d)) { ae_fail(400, 'json', 'Requête invalide.', $DIR); }

    // Champ piège : on fait semblant que tout va bien, le robot n'apprend rien
    if (isset($d['website']) && ae_str($d['website']) !== '') { ae_out(200, true, 'Merci.', ''); }

    // Jeton signé : absent, falsifié, trop rapide ou périmé
    $tc = ae_token_check(isset($d['tok']) ? $d['tok'] : null, $SECRET, $CFG);
    if ($tc === 'tok_fast') { ae_fail(422, $tc, 'Merci de patienter quelques secondes puis de réessayer.', $DIR); }
    if ($tc !== '') { ae_fail(422, $tc, 'Le formulaire a expiré : rechargez la page puis réessayez.', $DIR); }

    $types = array(
        'contact' => 'Message', 'rappel' => 'Demande de rappel',
        'preinscription' => 'Pré-inscription', 'Pré-inscription' => 'Pré-inscription',
    );
    $tk = isset($d['type']) && is_string($d['type']) ? $d['type'] : 'contact';
    if (!isset($types[$tk])) { $tk = 'contact'; }
    $type = ($tk === 'Pré-inscription') ? 'preinscription' : $tk;
    $label = $types[$tk];

    // Champs acceptés selon le type (liste blanche) : [nom => [longueur max, multi-ligne]]
    $spec = array(
        'contact'        => array('nom' => array(120, 0), 'email' => array(200, 0), 'tel' => array(40, 0), 'sujet' => array(100, 0), 'message' => array(3000, 1)),
        'rappel'         => array('nom' => array(120, 0), 'tel' => array(40, 0), 'creneau' => array(100, 0), 'sujet' => array(100, 0)),
        'preinscription' => array('prenom' => array(80, 0), 'nom' => array(120, 0), 'naissance' => array(10, 0), 'tel' => array(40, 0), 'email' => array(200, 0),
                                  'formation' => array(120, 0), 'pieces_pretes' => array(3000, 0), 'pieces_manquantes' => array(3000, 0)),
    );
    $v = array();
    foreach ($spec[$type] as $k => $s) { $v[$k] = isset($d[$k]) ? ae_clean($d[$k], $s[0], (bool)$s[1]) : ''; }

    // Consentement RGPD obligatoire, vérifié côté serveur
    if (!isset($d['consentement']) || $d['consentement'] !== 'oui') {      // chaîne exacte "oui" (pas true, pas 1)
        ae_fail(422, 'consent', 'Merci de cocher la case de consentement.', $DIR);
    }
    $nomAff = trim(($type === 'preinscription' ? $v['prenom'] . ' ' : '') . $v['nom']);
    if ($v['nom'] === '' || ($type === 'preinscription' && $v['prenom'] === '')) { ae_fail(422, 'v_nom', 'Indiquez votre nom.', $DIR); }
    if ($type !== 'rappel' && !ae_valid_email($v['email'])) { ae_fail(422, 'v_email', 'Indiquez une adresse email valide.', $DIR); }
    if (isset($v['tel']) && ($type === 'rappel' || $type === 'preinscription' || $v['tel'] !== '')) {
        if (!ae_valid_tel($v['tel'])) { ae_fail(422, 'v_tel', 'Indiquez un numéro de téléphone valide.', $DIR); }
    }
    if ($type === 'contact' && $v['message'] === '') { ae_fail(422, 'v_msg', 'Écrivez votre message.', $DIR); }
    if ($type === 'preinscription') {
        if (!ae_valid_date($v['naissance'])) { ae_fail(422, 'v_date', 'Indiquez une date de naissance valide.', $DIR); }
        if ($v['formation'] === '') { ae_fail(422, 'v_form', 'Choisissez une formation.', $DIR); }
    }

    // Corps du message : texte brut, chaque valeur sur sa ligne ; les retours à la ligne du message sont
    // indentés pour qu'un visiteur ne puisse pas fabriquer de fausses lignes « Champ : valeur ».
    $labels = array('prenom' => 'Prénom', 'nom' => 'Nom', 'email' => 'Email', 'tel' => 'Téléphone', 'sujet' => 'Sujet',
                    'creneau' => 'Créneau de rappel', 'naissance' => 'Date de naissance', 'formation' => 'Formation',
                    'pieces_pretes' => 'Pièces prêtes', 'pieces_manquantes' => 'Pièces manquantes');
    $lines = array();
    foreach ($v as $k => $val) {
        if ($val === '' || $k === 'message') { continue; }
        if ($k === 'pieces_pretes' || $k === 'pieces_manquantes') {
            $lines[] = $labels[$k] . " :\n    - " . str_replace(' | ', "\n    - ", $val);
        } else {
            $lines[] = $labels[$k] . ' : ' . $val;
        }
    }
    if (isset($v['message']) && $v['message'] !== '') { $lines[] = "Message :\n    " . str_replace("\n", "\n    ", $v['message']); }
    $body = $label . " reçu depuis le site\n\n" . implode("\n", $lines) . "\n\n— Envoyé le " . date('d/m/Y à H:i') . "\n";
    $subjectPlain = '[Site] ' . $label . ' — ' . ae_substr($nomAff, 60);
    $replyTo = (isset($v['email']) && ae_valid_email($v['email'])) ? $v['email'] : '';

    // Limites de débit + anti-doublon (atomiques)
    $ipkey = ae_ip_key(ae_client_ip($CFG));
    $dupHash = hash('sha256', $type . '|' . implode('|', $v));
    $st = ae_reserve($DIR, $SECRET, $ipkey, $dupHash, $CFG);
    if ($st === 'ip') { ae_fail(429, 'rl_ip', 'Trop de demandes. Appelez-nous au ' . $CFG['phone'] . '.', $DIR); }
    if ($st === 'global') { ae_fail(429, 'rl_global', 'Service momentanément saturé. Appelez-nous au ' . $CFG['phone'] . '.', $DIR); }
    if ($st === 'skip') { ae_log($DIR, 'state_unavailable'); }
    $msgs = array(
        'contact' => 'Merci, votre message est bien envoyé. Nous vous répondons rapidement.',
        'rappel' => 'Merci, nous vous rappelons dès que possible.',
        'preinscription' => 'Merci, votre pré-inscription est enregistrée. Le bureau vous contacte pour finaliser le dossier.',
    );
    if ($st === 'dup') { ae_out(200, true, $msgs[$type], ''); }       // déjà reçu : on confirme sans renvoyer

    if (!ae_send_mail($CFG, $subjectPlain, $body, $replyTo)) {
        ae_release($DIR, $SECRET, $ipkey, $dupHash);
        ae_fail(500, 'mail_failed', "L'envoi a échoué. Appelez-nous au " . $CFG['phone'] . '.', $DIR);
    }
    ae_out(200, true, $msgs[$type], '');
} catch (Exception $e) {
    ae_fail(500, 'exception', "L'envoi a échoué. Appelez-nous au " . $CFG['phone'] . '.', $DIR);
} catch (Throwable $e) {
    ae_fail(500, 'error', "L'envoi a échoué. Appelez-nous au " . $CFG['phone'] . '.', $DIR);
}
