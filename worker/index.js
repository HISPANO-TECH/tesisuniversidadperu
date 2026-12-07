/**
 * Worker de tesisuniversidadperu.com
 *
 * La web es estática (next build → out/) y la sirve Cloudflare directo, sin pasar por aquí
 * (run_worker_first: ["/api/*"] en wrangler.jsonc, así los archivos no gastan requests).
 * Este Worker solo reenvía POST /api/contacto al PHP del hosting (cPanel), porque Cloudflare
 * no ejecuta PHP. Ver hosting/LEEME.md.
 */

/** Cabeceras del navegador que el PHP necesita (origin/referer: su control de dominio). */
const CABECERAS = ['content-type', 'accept', 'accept-language', 'cookie', 'user-agent', 'origin', 'referer'];

const worker = {
  async fetch(request, env) {
    const url = new URL(request.url);
    if (url.pathname === '/api/contacto') return reenviar(request, url, env);
    return Response.json({ ok: false, error: 'not_found' }, { status: 404, headers: { 'cache-control': 'no-store' } });
  },
};

export default worker;

async function reenviar(request, url, env) {
  if (request.method !== 'POST') {
    return Response.json({ ok: false, error: 'method' }, { status: 405, headers: { allow: 'POST', 'cache-control': 'no-store' } });
  }

  const destino = new URL(env.FORMULARIO_URL);
  // Si el hosting apunta a este mismo Worker se reenviaría a sí mismo sin fin.
  if (destino.hostname === url.hostname) return sinServidor();

  const headers = new Headers();
  for (const nombre of CABECERAS) {
    const valor = request.headers.get(nombre);
    if (valor) headers.set(nombre, valor);
  }
  // IP real del visitante, para el límite de envíos por IP del PHP.
  const ip = request.headers.get('cf-connecting-ip');
  if (ip) headers.set('x-forwarded-for', ip);

  // El cuerpo se guarda para poder reintentar (máx. 20 KB, igual que lee el PHP).
  const cuerpo = await request.arrayBuffer();
  if (cuerpo.byteLength > 20000) return Response.json({ ok: false, error: 'json' }, { status: 413 });

  const enviar = () => fetch(destino, { method: 'POST', headers, body: cuerpo, redirect: 'manual' });

  let respuesta;
  try {
    respuesta = await enviar();
    // Anti-bots del hosting: responde 409 con un script que pone la cookie humans_XXXX=1 y
    // recarga. El formulario no lo resuelve, así que se reintenta aquí una vez con la cookie.
    if (respuesta.status === 409) {
      const cookie = (await respuesta.text()).match(/humans_\d+=\d+/)?.[0];
      if (cookie) {
        headers.set('cookie', [headers.get('cookie'), cookie].filter(Boolean).join('; '));
        respuesta = await enviar();
      }
    }
  } catch {
    return sinServidor();
  }

  // Hosting caído: Cloudflare devuelve 52x/530 en texto plano. El PHP siempre responde JSON.
  const esJson = (respuesta.headers.get('content-type') ?? '').includes('json');
  if (respuesta.status >= 500 && !esJson) return sinServidor();

  const salida = new Response(respuesta.body, respuesta);
  salida.headers.set('cache-control', 'no-store');
  return salida;
}

function sinServidor() {
  return Response.json({ ok: false, error: 'server' }, { status: 502, headers: { 'cache-control': 'no-store' } });
}
