// Después de `next build` (output: "export").
// Next 16 guarda los datos de precarga de cada página en carpetas:
//   out/contacto/__next.contacto/__PAGE__.txt
// pero el navegador los pide con puntos en lugar de barras:
//   /contacto/__next.contacto.__PAGE__.txt
// Un servidor estático (Cloudflare) no hace esa traducción, así que se copia cada archivo
// también con el nombre que pide el navegador. Sin esto, la precarga da 404 (la web funciona,
// pero cada navegación descarga la página completa).
import { copyFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';

const OUT = 'out';
let copias = 0;

/** Recorre `dir`; `prefijo` es el nombre aplanado acumulado desde la primera carpeta __next.* */
function recorrer(dir, prefijo) {
  for (const nombre of readdirSync(dir)) {
    const ruta = join(dir, nombre);
    const esCarpeta = statSync(ruta).isDirectory();
    if (prefijo) {
      const plano = `${prefijo}.${nombre}`;
      if (esCarpeta) recorrer(ruta, plano);
      else {
        copyFileSync(ruta, plano);
        copias++;
      }
    } else if (esCarpeta) {
      // Primera carpeta __next.*: desde aquí se aplana junto a ella (en `dir`).
      recorrer(ruta, nombre.startsWith('__next.') ? join(dir, nombre) : '');
    }
  }
}

recorrer(OUT, '');
console.log(`aplanar-prefetch: ${copias} archivos de precarga copiados con nombre plano`);
