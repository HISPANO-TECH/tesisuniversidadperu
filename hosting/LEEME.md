# Formulario en el hosting — formularios.excelsius.biz

La web vive en **Cloudflare** (`worker/index.js`). Cloudflare no ejecuta PHP, así que el
formulario de contacto se reenvía al mismo backend que usan Excelsius y BeSocial:

```
Visitante → tesisuniversidadperu.com/api/contacto          (Cloudflare, worker/index.js)
          → formularios.excelsius.biz/api/tesisuniversidadperu.php (cPanel)
          → mail() → informes@asesorestesisperu.com
```

El correo sale desde `informes@excelsius.biz` (su SPF autoriza al hosting) con
**Responder a** = el correo del cliente. La URL del PHP está en `wrangler.jsonc`
(`vars.FORMULARIO_URL`) y el destino en `DESTINO` del PHP.

Si el envío falla, el formulario ofrece WhatsApp con los mismos datos.

## Instalación

Subir `api/tesisuniversidadperu.php` a la carpeta `api/` de `formularios.excelsius.biz`
(File Manager del cPanel), junto a los PHP de Excelsius y BeSocial.

## Comprobar

- `https://formularios.excelsius.biz/api/tesisuniversidadperu.php` por GET →
  `{"ok":false,"error":"method"}`.
- Enviar el formulario de `/contacto/` → llega a informes@asesorestesisperu.com.

## Cuando se cambie el PHP

`hosting/` **no** se publica solo: tras cambiarlo hay que volver a subir el PHP por File Manager.
