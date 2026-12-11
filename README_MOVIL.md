# Adaptación móvil — VAMER / SOLDYMEG

Fecha: 2026-12-09. Base: el ZIP de producción `admin-fb2f72e6.zip` (278 archivos).
Versión del sistema: 1.1 → **1.2**.

## Qué se revisó

El sistema ya tenía algo de responsive (viewport, menú hamburguesa,
sidebar que se esconde a ≤768px, KPI a 2 columnas, tablas con scroll
horizontal, login adaptable). Lo que se rompía en un teléfono de
360px era el resto, y eso es lo que se corrigió.

## Qué cambió (solo 7 archivos)

1. `assets/css/dashboard.css` — sección nueva "MÓVIL 100%" al final:
   - Buscadores y filtros con ancho fijo (200–220px) en ~15 módulos
     ahora ocupan todo el ancho y se apilan; ya no desbordan la tarjeta.
   - Cabeceras de módulo apiladas, botones a lo ancho, tarjetas de
     resumen de Movimientos en 2 columnas.
   - Botones y menú con altura táctil (~40–44px).
   - Formularios a 16px en móvil: iOS ya no hace zoom al tocar un campo.
   - Todas las rejillas dentro de un modal se apilan a 1 columna
     (filas de ítems de facturación, cotización, solicitudes y órdenes;
     formularios de 2–3 columnas; totales). Los resúmenes de ancho
     fijo (320/300px) ya no desbordan el modal.
   - Topbar: título con puntos suspensivos, botón de Solicitudes
     compacto; a ≤400px queda solo la campana 🔔 con el contador.
   - Selector de empresa también en la barra superior (solo móvil):
     cambiar entre VAMER y SOLDYMEG sin abrir el menú.
   - Sidebar al abrir: máximo 280px o 85% del ancho; altura con `dvh`
     para que la barra del navegador no lo corte.
   - Marcaciones y Carnets ajustados; toasts y pie del menú respetan
     el área segura (notch) del teléfono.
   - En el teléfono el contenido ya no queda corrido 58px a la
     derecha (la franja vacía del menú mini): `#main` ahora ocupa
     todo el ancho.
   - Nada de esto toca el escritorio: todo vive dentro de
     `@media(max-width:768px)` (y un ajuste a ≤400px).
2. `assets/js/modules/core.js` — al girar el teléfono o cambiar el
   tamaño de la ventana y cruzar los 768px, el menú sigue al tamaño
   nuevo. Antes, achicar la ventana dejaba el sidebar de 240px
   tapando el contenido.
3. `assets/css/login.css` — inputs a 16px y botón a 48px en móvil.
4. `dashboard.php` — viewport con `viewport-fit=cover` (notch).
5. `sw.js` — caché PWA `vamer-admin-v1` → `vamer-admin-v2`, para que
   la app instalada en el teléfono descargue el CSS nuevo en vez de
   seguir usando el viejo guardado.
6. `config/version.php` — versión 1.2.
7. `views/modulos/inicio.php` — se quitaron dos estilos en línea
   (`grid-template-columns` de los KPI y de la fila gráfico +
   cotizaciones) que pisaban las reglas de apilado: en el teléfono
   la fila de "Últimas cotizaciones" ya no queda cortada fuera de
   la pantalla; en escritorio se ve igual que antes.

## Qué NO cambió

- Nada de PHP de negocio, controladores, modelos, base de datos ni
  migraciones. No se tocó ningún permiso, empresa ni dato.
- Las tablas anchas (planillas, gastos, libro de ventas) siguen con
  scroll horizontal dentro de su tarjeta: es intencional, para no
  esconder columnas. En el teléfono se deslizan de lado con el dedo.
- Impresión y PDF (facturas, cotizaciones, recibos) sin cambios.

## Cómo instalarlo

1. Haz un respaldo del sistema actual (Administración → Respaldos).
2. Reemplaza los 7 archivos de arriba en tu servidor, o sube este
   ZIP completo en lugar del anterior. Ojo: este ZIP trae **solo el
   código** (sin tus respaldos, fotos ni el volcado de la base), así
   que tus archivos de `uploads/` y `backups/` quedan intactos en el
   servidor. No incluye los archivos viejos `dashboard1.js` ni
   `dashboard.js.backup_original` (código anterior sin filtro por
   empresa, ya no se cargan).
3. En el teléfono, cierra la app instalada y vuelve a abrirla: el
   service worker nuevo (v2) descarga el CSS actualizado. Si algo
   se ve viejo, borra la caché del navegador una vez.
4. Prueba: login, abrir el menú, buscar un cliente, abrir una
   factura y agregar un ítem, y revisar Planillas en horizontal.

## Si algo se ve mal

Dime en qué módulo y qué teléfono (modelo y ancho de pantalla) y lo
ajusto. Los archivos que más conviene revisar a mano en tu teléfono
son Facturación (agregar ítem), Cotizaciones, Órdenes de Trabajo y
Marcaciones, porque ahí las filas tenían 5 columnas fijas.
