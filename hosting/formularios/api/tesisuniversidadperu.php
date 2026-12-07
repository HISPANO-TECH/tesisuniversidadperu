<?php
/**
 * Formulario de contacto de tesisuniversidadperu.com (src/components/forms/ContactForm.tsx).
 *
 * La web vive en Cloudflare: el navegador envía a tesisuniversidadperu.com/api/contacto y
 * worker/index.js lo reenvía aquí (formularios.excelsius.biz/api/tesisuniversidadperu.php,
 * cPanel). Ver hosting/LEEME.md.
 *
 * Espera un POST con JSON y responde {"ok":true} o {"ok":false,"error":"..."}.
 */

const DESTINO = 'informes@asesorestesisperu.com';
/* El remitente debe ser de un dominio cuyo SPF autorice a este servidor (excelsius.biz lo incluye);
   si no, el correo cae en spam o se rechaza. Al responder, el correo va al cliente (Reply-To). */
const REMITENTE = 'informes@excelsius.biz';
const NOMBRE_REMITENTE = 'Web Tesis Universidad Perú';
const DOMINIOS_PERMITIDOS = [
    'tesisuniversidadperu.com',
    'www.tesisuniversidadperu.com',
    'tesisuniversidadperu.mimatefacil2015.workers.dev', // dirección de prueba de Cloudflare
    'localhost',
];
/* Segundos mínimos entre envíos desde la misma IP */
const ESPERA = 30;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, ['ok' => false, 'error' => 'method']);
}

/* Solo se aceptan envíos desde el propio sitio */
$origen = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
$host = strtolower((string) parse_url($origen, PHP_URL_HOST));
if ($host === '' || !in_array($host, DOMINIOS_PERMITIDOS, true)) {
    responder(403, ['ok' => false, 'error' => 'origin']);
}

$raw = file_get_contents('php://input', false, null, 0, 20000);
$d = json_decode((string) $raw, true);
if (!is_array($d)) {
    responder(400, ['ok' => false, 'error' => 'json']);
}

/* Trampa para bots: campo oculto que una persona nunca llena. Se responde "ok" para no dar pistas. */
if (!empty($d['empresa_web'])) {
    responder(200, ['ok' => true]);
}

/** Texto limpio de una sola línea, sin caracteres de control y con largo máximo. */
function campo(array $d, string $k, int $max = 120): string
{
    $v = isset($d[$k]) && is_scalar($d[$k]) ? (string) $d[$k] : '';
    $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '';
    return trim(mb_substr($v, 0, $max, 'UTF-8'));
}

/** Texto de varias líneas (el mensaje): conserva saltos de línea. */
function texto(array $d, string $k, int $max = 2000): string
{
    $v = isset($d[$k]) && is_scalar($d[$k]) ? (string) $d[$k] : '';
    $v = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', str_replace("\r", '', $v)) ?? '';
    return trim(mb_substr($v, 0, $max, 'UTF-8'));
}

$nombre      = campo($d, 'nombre', 120);
$correo      = campo($d, 'email', 120);
$telefono    = campo($d, 'telefono', 30);
$distrito    = campo($d, 'distrito', 60);
$universidad = campo($d, 'universidad', 80);
$pagina      = campo($d, 'pagina', 200);
$mensaje     = texto($d, 'mensaje');

$errores = [];
if (mb_strlen($nombre, 'UTF-8') < 3) $errores[] = 'nombre';
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) $errores[] = 'email';
if (strlen(preg_replace('/\D/', '', $telefono)) < 7) $errores[] = 'telefono';
if ($errores) {
    responder(422, ['ok' => false, 'error' => 'invalid', 'fields' => $errores]);
}

/* Límite simple por IP. Llega reenviado por Cloudflare: REMOTE_ADDR es la IP de Cloudflare y la
   del visitante viene en X-Forwarded-For (la pone worker/index.js). */
$ip = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0');
$marca = sys_get_temp_dir() . '/tup-lead-' . md5($ip);
if (is_file($marca) && time() - (int) @filemtime($marca) < ESPERA) {
    responder(429, ['ok' => false, 'error' => 'rate']);
}
@touch($marca);

date_default_timezone_set('America/Lima');
$titulo = 'Consulta de asesoría de tesis' . ($universidad !== '' ? " ($universidad)" : '');
$digitos = preg_replace('/\D/', '', $telefono);
if (strlen($digitos) === 9 && $digitos[0] === '9') $digitos = '51' . $digitos; // celular de Perú
$waLink = 'https://wa.me/' . $digitos;

$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$filas = [
    'Nombre'      => $e($nombre),
    'Correo'      => '<a href="mailto:' . $e($correo) . '">' . $e($correo) . '</a>',
    'Teléfono'    => '<a href="' . $e($waLink) . '">' . $e($telefono) . '</a>',
    'Distrito'    => $e($distrito),
    'Universidad' => $e($universidad),
    'Mensaje'     => nl2br($e($mensaje)),
    'Página'      => $e($pagina),
    'Fecha'       => $e(date('d/m/Y H:i')) . ' (hora de Lima)',
];

$html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#222">'
    . '<h2 style="margin:0 0 12px">' . $e($titulo) . '</h2>'
    . '<table cellpadding="6" style="border-collapse:collapse">';
foreach ($filas as $k => $v) {
    if ($v === '') continue;
    $html .= '<tr><td style="border:1px solid #ddd;background:#f6f6f6;vertical-align:top"><b>' . $e($k) . '</b></td>'
        . '<td style="border:1px solid #ddd">' . $v . '</td></tr>';
}
$html .= '</table>'
    . '<p style="margin-top:16px">'
    . '<a href="mailto:' . $e($correo) . '" style="background:#0e7490;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">Responder por correo</a> '
    . '<a href="' . $e($waLink) . '" style="background:#25d366;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">Escribir por WhatsApp</a>'
    . '</p></div>';

$plano = "$titulo\n\n";
foreach (['Nombre' => $nombre, 'Correo' => $correo, 'Teléfono' => $telefono, 'Distrito' => $distrito, 'Universidad' => $universidad, 'Página' => $pagina] as $k => $v) {
    if ($v !== '') $plano .= "$k: $v\n";
}
if ($mensaje !== '') $plano .= "\nMensaje:\n$mensaje\n";

$asunto = '=?UTF-8?B?' . base64_encode("[tesisuniversidadperu.com] $titulo — $nombre") . '?=';
$limite = 'tup' . bin2hex(random_bytes(8));
$cabeceras = implode("\r\n", [
    'From: =?UTF-8?B?' . base64_encode(NOMBRE_REMITENTE) . '?= <' . REMITENTE . '>',
    'Reply-To: ' . $correo,
    'MIME-Version: 1.0',
    'Content-Type: multipart/alternative; boundary="' . $limite . '"',
    'X-Mailer: TesisUniversidadPeru',
]);
$cuerpo = "--$limite\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($plano))
    . "--$limite\r\n"
    . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($html))
    . "--$limite--\r\n";

$enviado = mail(DESTINO, $asunto, $cuerpo, $cabeceras, '-f' . REMITENTE);
if (!$enviado) {
    @unlink($marca);
    responder(500, ['ok' => false, 'error' => 'mail']);
}

responder(200, ['ok' => true]);
