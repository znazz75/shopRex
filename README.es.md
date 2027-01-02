# shopRex

[English](README.md) | [Deutsch](README.de.md) | [Français](README.fr.md) | **Español** | [Nederlands](README.nl.md) | [Polski](README.pl.md)

[![Versión](https://img.shields.io/badge/version-5.00-blue.svg)](https://github.com/znazz75/shopRex/releases)
[![Licencia: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479a1)
![Sin compilación](https://img.shields.io/badge/dependencies-zero%20required-brightgreen)

> [!IMPORTANT]
> **Sin garantía de ningún tipo: el uso es bajo su propia responsabilidad.**
> shopRex lo publica gratuitamente un particular, que no da ninguna garantía ni
> asume ninguna responsabilidad por defectos. Usted lo utiliza bajo su propia
> responsabilidad. Véase [Exención de responsabilidad](#exención-de-responsabilidad).

Un framework de tienda en línea en PHP y MySQL: PHP puro (PDO, sin necesidad de
dependencias de Composer), orientado a objetos, con una estructura de
enrutador, controladores y vistas, pensado como punto de partida que usted
amplía y no como producto terminado. La tienda usa Bootstrap 5 (+ SortableJS
para ordenar, SunEditor para texto enriquecido y Cropper.js para recortar
imágenes, todo incluido; véase [Bibliotecas externas](#bibliotecas-externas)).
Todo el sitio (tienda y administración) viene de serie en seis idiomas
(inglés/alemán/francés/español/neerlandés/polaco); cada idioma se puede activar
o desactivar (incluso hasta dejar solo uno, con lo que desaparece cualquier
selector de idioma) y se pueden añadir otros. El IVA es totalmente configurable,
la caja genera una factura PDF real, y se incluyen un derecho de desistimiento
funcional, reclamaciones de garantía (RMA), un formulario de contacto y la
gestión de documentos legales; véase la lista de funciones más abajo.

## shopRex en comparación

En comparación con las versiones básicas gratuitas de WooCommerce, PrestaShop,
Magento Open Source y Shopware 6, sin extensiones. Situación de enero de 2027,
según nuestro leal saber. Los demás sistemas cambian continuamente y se les puede
añadir mucho.

### 1. Lo que shopRex también tiene

- **Productos** con variantes, imágenes, descuentos, existencias, descargas y claves de licencia
- **Categorías** con cualquier profundidad de anidamiento, búsqueda, filtros y ordenación
- **Cuentas de cliente** y compra como invitado, lista de deseos, opiniones y cupones
- **Pago** con PayPal, con tarjeta, Klarna, Amazon Pay, adeudo directo SEPA y otros
  (Stripe), por transferencia, con factura y en efectivo, con reembolsos
- **Venta al extranjero** con tipos impositivos y gastos de envío por país, y varias
  monedas
- **Clientes de empresa** con grupos, precios escalonados, precios sin IVA, cantidades
  mínimas, presupuestos y **facturas electrónicas** (ZUGFeRD, XRechnung)
- **Boletín** con direcciones confirmadas
- **Métodos de envío**, también por peso, y varios tipos impositivos
- **Gestión de pedidos** con albaranes y correos editables
- **Cuentas del personal** con roles
- **Páginas y menús propios**, direcciones aptas para buscadores y un mapa del sitio
- **Importación CSV** de productos, **exportación CSV** de productos y pedidos
- **Varias tiendas** en una sola instalación, con dominios o subdirectorios propios

### 2. Lo que shopRex tiene y los demás no

Alguno de los sistemas puede tener parte de ello, pero, que sepamos, ninguno lo
ofrece de esta forma de serie:

- **Toda la tienda en la terminal:** más de 100 comandos, desde el pedido hasta la
  factura y el desistimiento, con salida JSON si se desea; véase
  [Línea de comandos](#línea-de-comandos)
- **Cuentas de prueba:** los pedidos pasan por la caja real, pero con un pago
  simulado, sin tocar las existencias ni las cifras de ventas; véase
  [Usuarios de prueba](#usuarios-de-prueba)
- **Reclamaciones con comprobación de plazo:** los clientes comunican defectos con
  fotos y la tienda comprueba el plazo de garantía legal o del fabricante
- **Mantenimiento en dos niveles:** completamente cerrada, o solo en pausa la venta
  mientras los clientes siguen accediendo a sus pedidos, facturas y desistimientos;
  véase [Mantenimiento](#mantenimiento)
- **Mucho de lo que exige vender en la UE, en un solo paquete:** desistimiento en
  línea, factura PDF, precio por unidad de medida, plazo de entrega, exportación de
  datos y eliminación de la cuenta
- **Nada debajo:** ni CMS, ni framework, ni Composer, ni npm. Copiar los archivos,
  abrir el instalador y listo
- **Código para aprender:** cada función está explicada para principiantes, y una
  [guía](docs/CODE_GUIDE.md) (en inglés) recorre el código fuente

### 3. Lo que shopRex no tiene

- **Extensiones:** no hay sistema de plugins ni mercado de plugins y temas. La
  tienda se adapta en su código fuente
- **Interfaces:** ni API REST ni GraphQL, ni conexión preparada con sistemas ERP,
  marketplaces o transportistas
- **Proveedores de pago** distintos de PayPal y Stripe
- **Tipos de cambio y comprobación del NIF-IVA automáticos:** ambos se hacen a mano
- **Varios almacenes**
- **Marketing:** sin recordatorios de carritos abandonados, recomendaciones de
  productos ni tarjetas regalo
- **Suscripciones**
- **Constructor de páginas:** hay un editor de texto, pero no se componen diseños a
  golpe de clic
- **Una auditoría de seguridad externa** ni experiencia con tiendas muy grandes

## Funciones

**Tienda**
- Diseño moderno con **Bootstrap 5**, **intercambiable desde la administración** (Admin → Ajustes → 3 temas incluidos: estándar, medianoche/oscuro, océano); véase [Tema de la tienda](#tema-de-la-tienda)
- **Seis idiomas (inglés/alemán/francés/español/neerlandés/polaco) de serie, ampliable a cualquier otro, y cada idioma se puede activar o desactivar desde la administración**: el selector de idioma aparece en la cabecera en cuanto hay más de un idioma activado; véase [Idiomas](#idiomas)
- Listado de productos con ordenación (más recientes, precio, nombre), **filtros** (precio, disponibilidad, opciones como talla y color) y **paginación configurable** (20/50/200/todos, recordada por visitante); véase [Paginación](#paginación)
- Categorías con **anidamiento ilimitado** (categoría > subcategoría > subcategoría > ...), con ruta de navegación, menú desplegable e imagen y orden propios
- **Búsqueda** en productos y categorías (`/search`): palabras en cualquier orden, plurales, diéresis, errores de escritura, referencias con o sin guiones, valores de opciones; primero los mejores resultados, con la misma ordenación y los mismos filtros que las categorías
- Página de producto con selección de opciones (p. ej. talla, color) que muestra precio, existencias, referencia e imagen de la combinación elegida, «Añadir al carrito» según las existencias, una **galería de varias imágenes** (carrusel de Bootstrap + miniaturas) con texto por imagen, y **distintivos de descuento con plazo** que indican el período; véase [Descuentos y períodos de disponibilidad](#descuentos-y-períodos-de-disponibilidad)
- **IVA configurable**: todos los precios incluyen impuestos, desde el listado hasta la factura; el carrito, la caja y la factura indican el impuesto incluido, por tipo; véase [IVA](#iva)
- Carrito basado en la sesión (añadir/modificar/quitar, con comprobación de existencias) y un **botón «Seguir comprando»** que vuelve al último producto visto
- Caja con **PayPal**, **tarjeta de crédito**, Klarna, Amazon Pay, adeudo directo SEPA, EPS, Bancontact, iDEAL, Przelewy24 y TWINT (Stripe Checkout), **transferencia bancaria**, factura, efectivo al recoger o contra reembolso; véase [Pagos](#pagos)
- **País y moneda** del visitante, con los impuestos y gastos de envío correspondientes; véase [Vender al extranjero](#vender-al-extranjero)
- **Condiciones generales** que los clientes aceptan, y de nuevo cuando cambian si usted lo desea
- **Boletín** con doble confirmación; véase [Boletín](#boletín)
- En la caja se genera una **factura PDF** en el idioma del cliente, con desglose del IVA, se envía como adjunto y se guarda en su cuenta; véase [Facturas](#facturas)
- **Productos digitales**: archivos para descargar tras el pago, sin existencias ni envío, con un enlace por correo y, si se desea, con **claves de licencia**; véase [Productos digitales](#productos-digitales)
- **Cupones**, **lista de deseos**, **opiniones** de clientes que han recibido el producto (visibles tras la aprobación) y **«Volver a pedir»**; véase [Cupones y opiniones](#cupones-y-opiniones)
- **Plazo de entrega** y **precio por unidad de medida** (por kg, litro, metro...) en producto, carrito y caja; el **número de paquete** enlaza con el transportista
- **Preparada para buscadores**: descripciones, direcciones canónicas, enlaces entre idiomas, datos estructurados, `sitemap.xml`; imágenes reducidas con `srcset`
- Página de confirmación del pedido + correos HTML editables para el registro, el restablecimiento de la contraseña y cada paso del pedido; véase [Plantillas de correo](#plantillas-de-correo)
- Cuentas de cliente (registro/inicio de sesión/historial de pedidos, datos propios, contraseña, correo, varias direcciones) con **exportación de datos y eliminación de la cuenta por el propio cliente**; véase [Protección de datos (RGPD)](#protección-de-datos-rgpd)
- **Páginas editables**: aviso legal, privacidad, sobre nosotros y derechos de autor vienen como plantillas editables, y usted puede añadir las suyas (`/page/{slug}`)
- **Accesible**: hecha para lectores de pantalla, teclado y texto ampliado, según WCAG 2.2 AA; véase [Accesibilidad](#accesibilidad)
- **Menú principal y menú del pie editables**, ambos anidables y gestionados desde la administración ([Menús](#menús))
- **Formulario de contacto** (con límite de envíos y campo trampa) con bandeja de entrada en la administración
- **Derecho de desistimiento funcional**: el cliente puede abrir un pedido apto, o introducir el número de pedido y el correo sin cuenta, y enviar él mismo su desistimiento (qué artículos, motivo opcional), que se revisa y aprueba en la administración; los artículos de higiene y las descargas ya facilitadas se excluyen automáticamente
- **RMA / reclamaciones**: comunicar un problema con un artículo concreto dentro de la garantía legal o del fabricante, con fotos; el derecho se calcula a partir de la duración de garantía del producto y se comprueba en el servidor
- **Documentos legales** descargables por tipo/idioma (`/legal/{type}`): instrucciones de desistimiento, condiciones de garantía, etc., cada uno subido como PDF o generado a partir de un texto escrito en la administración

**Línea de comandos** (`bin/shoprex`)
- **Todas las funciones de la tienda en la terminal**, con salida JSON para scripts; véase [Línea de comandos](#línea-de-comandos)

**Administración** (`/admin`)
- **Instalación guiada**: no hace falta importar SQL a mano, véase más abajo
- **Modo de mantenimiento en dos variantes** con textos editables: completamente cerrada, o cerrada para comprar mientras los clientes pueden ocuparse de sus pedidos; véase [Mantenimiento](#mantenimiento)
- **Varias tiendas en una instalación**: cada una con su dominio o subdirectorio, clientes, pedidos, páginas, correos y ajustes; artículos, existencias y administración en común, y cuentas limitadas a algunas tiendas; véase [Varias tiendas](#varias-tiendas-dominios-y-subdirectorios)
- **Varias cuentas de administración con roles**: superadministrador (acceso completo), gestor (productos, pedidos, contenidos) y atención al cliente (solicitudes y opiniones), con **inicio de sesión en dos pasos** opcional; véase [Roles de administración](#roles-de-administración)
- **Cuentas de prueba** para ensayos: los pedidos hechos con ellas usan un pago simulado, nunca tocan las existencias reales y quedan fuera de todos los informes financieros; véase [Usuarios de prueba](#usuarios-de-prueba)
- Gestión de productos (crear, editar, eliminar, duplicar, filtros, opciones con **recargos** y **existencias, referencia e imagen por combinación**, una imagen por opción, **descuento por artículo + programación de la disponibilidad**, **precio neto o bruto con conversión en directo**, duración de la garantía legal/del fabricante por producto + marcas de pila/higiene) y un **gestor de imágenes** propio: subir varias a la vez (se eliminan los datos de ubicación y de la cámara), describir cada una, ordenarlas arrastrando, elegir la principal y **recortar con Cropper.js** (marco de recorte y ancho/alto de salida; el servidor genera la versión recortada con GD)
- **Exportación CSV** de productos, pedidos y asientos, e **importación de productos** con vista previa; véase [Archivos CSV](#archivos-csv)
- Gestión de categorías (anidamiento ilimitado, orden, imagen, ocultación, el mismo nombre en distintos lugares; las direcciones antiguas de categorías y productos renombrados se redirigen)
- Gestión de existencias (de cada producto y combinación, con búsqueda y filtros, ajustes manuales, registro de movimientos que señala los pedidos de prueba, avisos de pocas existencias)
- **Tipos impositivos**: varios tipos de IVA con uno predeterminado; el IVA se puede desactivar por completo; véase [IVA](#iva)
- **Páginas**: editor de texto enriquecido (SunEditor) con tablas y vista HTML para las páginas mencionadas
- **Menús**: gestión del menú principal y del pie arrastrando (SortableJS), con enlaces propios, a categorías o a páginas, y anidamiento para desplegables
- **Clientes de empresa**, activables por separado: cuentas de empresa, grupos de clientes, precios escalonados, precios sin IVA, cantidades mínimas, presupuestos, facturas electrónicas; véase [Clientes de empresa](#clientes-de-empresa)
- **Plantillas de correo**: cabecera y pie comunes y el asunto y texto de cada correo, por idioma, con lista de marcadores; véase [Plantillas de correo](#plantillas-de-correo)
- **Ajustes**: datos de la tienda, datos bancarios, productos por página, idioma predeterminado, IVA, plazo de conservación de datos y tema de la tienda
- Finanzas (panel de ingresos, ingresos por mes/forma de pago, libro de movimientos, un **informe anual imprimible** de todos los pedidos pagados del año elegido, solo pedidos reales): solo superadministrador
- Gestión de clientes (lista, historial de pedidos, bloquear/desbloquear, crear usuarios de prueba, **exportación/eliminación de datos según el RGPD**): solo superadministrador
- **Gestión de pedidos**: cambio de estado y de estado del pago, avisos al cliente, descarga y **reenvío de la factura por correo**, marca y filtro de pedidos de prueba, **crear pedidos a mano** (cliente existente o invitado, con precio/impuestos/envío/existencias recalculados en el servidor) y **modificar los artículos de un pedido** (incluso ya pagado o facturado: el libro y la factura siguen coincidiendo, y queda constancia de cada cambio); todo ello para gestores y superadministradores. Para varios pedidos a la vez: cambiar el estado, imprimir **albaranes** o una **lista de preparación**. **Cancelar un pedido** (nunca se borra de verdad: se reponen las existencias y el pedido se conserva para la contabilidad) y **reembolsar** por PayPal/Stripe está reservado al superadministrador.
- **Mensajes de contacto**: bandeja del formulario de contacto, con estado: superadministrador y atención al cliente
- **Desistimientos**: revisar/aprobar/rechazar las solicitudes de los clientes, con aviso opcional por correo: superadministrador y atención al cliente
- **Reclamaciones**: revisar los defectos comunicados y anotar la solución, con aviso opcional por correo: superadministrador y atención al cliente
- **Documentos legales**: gestionar los documentos por tipo e idioma mencionados arriba, subir un PDF o generarlo a partir de texto: solo superadministrador

## Requisitos

- PHP 8.1+ con las extensiones `pdo_mysql`, `curl`, `gd` (recorte de imágenes), `iconv` y `mbstring` (codificación del texto de las facturas PDF), todas incluidas o activas por defecto en la mayoría de instalaciones de PHP
- MySQL 5.7+ / MariaDB 10.3+
- Para los correos: los datos de acceso de una cuenta de correo (SMTP) o un servidor en el que funcione `mail()` de PHP
- Apache con `mod_authz_core`/`mod_headers` para que surtan efecto los archivos `.htaccess` incluidos (véase [Seguridad](#seguridad)); con nginx, traslade sus reglas al bloque `server`, porque nginx no lee `.htaccess`

## Instalación

1. **Ejecutarla en local** con el servidor integrado de PHP, desde la raíz del proyecto:
   ```bash
   php -S localhost:8000
   ```
   Para un alojamiento real, apunte la raíz de documentos del servidor web a esta
   carpeta **o a un subdirectorio** (p. ej. `https://example.com/shopRex/`); ambas
   cosas funcionan sin cambiar código, véase
   [Varias tiendas, dominios y subdirectorios](#varias-tiendas-dominios-y-subdirectorios).
   Asegúrese de que `config/`, `lang/`, `sql/`, `src/`, `storage/`, `bin/` y `tests/`
   **no** sean accesibles desde la web (o añada una regla en `.htaccess`/nginx que las
   bloquee); todo lo que necesita el navegador está en la raíz del proyecto, `assets/`,
   `themes/` y `uploads/`.

2. **Abrir el sitio en el navegador.** La primera vez, cualquier página (tienda o
   administración) redirige al instalador, [install.php](install.php):
   1. **Comprobación de requisitos**: versión de PHP, extensiones `pdo_mysql`/`curl` y permisos de escritura en `config/` y `uploads/products/`.
   2. **Sitio y base de datos**: el campo **URL del sitio** ya viene relleno, pues se detectan protocolo, servidor y subdirectorio a partir de la petición (corríjalo si no es correcto, p. ej. detrás de un proxy inverso; véase [Varias tiendas, dominios y subdirectorios](#varias-tiendas-dominios-y-subdirectorios)); introduzca servidor, puerto, nombre, usuario y contraseña de la base de datos. Si no existe, se crea, y el esquema se importa automáticamente (con contenido de demostración opcional). Esto escribe `config/installed.php`, que **no se incluye en git** porque contiene la contraseña de la base de datos.
   3. **Cuenta de administración**: nombre de usuario, correo y contraseña de la primera cuenta, que recibe el rol de **superadministrador**.

   En cuanto existe una cuenta de administración, `install.php` se niega
   definitivamente a ejecutarse de nuevo (también si se abre directamente), de modo que
   no se puede usar para borrar una tienda en marcha. Si alguna vez necesita cambiar a
   mano la conexión con la base de datos, edite `config/installed.php` (o cambie la
   dirección en **Admin → Tiendas** sin tocar la conexión).

   Tienda: http://localhost:8000/index.php
   Administración: http://localhost:8000/admin/login

   **Reinstalar conservando los datos:** introduzca la misma base de datos. El
   instalador se detiene, porque ya contiene una tienda, y ofrece «Estoy reinstalando
   esta tienda: conservar sus datos». Si lo marca, solo se escribe
   `config/installed.php`; productos, clientes, pedidos, ajustes y cuentas de
   administración se quedan como están. Copie también las carpetas `uploads/` y
   `storage/` antiguas (imágenes, facturas, documentos). Dos tiendas distintas necesitan
   cada una su propia base de datos. En la línea de comandos: `bin/shoprex install
   --keep-data`.

   Sin navegador: `bin/shoprex install`, véase [Línea de comandos](#línea-de-comandos).

   *(Totalmente a mano: también puede prescindir del instalador ejecutando usted mismo
   `mysql -u root -p su_bd < sql/schema.sql` y definiendo las variables de entorno
   `SHOPREX_DB_*`; véase `config/config.php`. En ese caso todavía
   tendrá que insertar su propia fila en `admin_users`.)*

## Varias tiendas, dominios y subdirectorios

El programa funciona tanto en la raíz de un dominio como en un subdirectorio,
p. ej. `https://example.com/shopRex`. El instalador pregunta la dirección; después
se cambia en **Admin → Tiendas**, donde también se añaden más tiendas. Todas usan
la misma carpeta y la misma base de datos. Para los visitantes son tiendas
separadas.

**1. Hacer que la dirección lleve a esta carpeta** en el servidor web:

| Dirección nueva | Qué hacer |
|---|---|
| Otro dominio o subdominio | Darle la misma raíz de documentos. Para HTTPS necesita un certificado. |
| Una carpeta bajo una dirección que ya lleva aquí, p. ej. `example.com/outlet` si `example.com` es una tienda | Nada |
| Cualquier otra carpeta | En Apache `Alias /outlet /ruta/a/shopRex`, o un enlace simbólico a esta carpeta |

**2. Añadirla en Admin → Tiendas.** Una tienda nueva empieza como copia de otra:
ajustes, páginas, menús, correos y métodos de envío, y los mismos artículos si lo
desea. Después, selecciónela arriba en la administración y revise sus ajustes,
textos legales y cuentas de pago.

| Propio de cada tienda | Común a todas |
|---|---|
| Nombre, diseño, idiomas, datos de la empresa, métodos de pago y envío | Artículos, categorías, precios y **existencias** |
| Clientes, cestas, pedidos, facturas, devoluciones, mensajes, presupuestos, opiniones | Tipos de IVA, moneda, grupos de clientes, países |
| Páginas, menús, correos, cupones, boletín, documentos legales, mantenimiento | Numeración, para que ningún número de factura se repita |

- **Artículos y categorías**: marque en su formulario en qué tiendas se ofrecen.
  Los textos y precios son iguales en todas; para otro precio, duplique el artículo.
- **Administración**: hay una sola, en la dirección de la tienda principal. Arriba
  se elige una tienda o todas.
- **Personal**: en **Admin → Cuentas de administración**, una cuenta de gestor o de
  atención al cliente se puede limitar a una o varias tiendas. Entonces no ve nada
  de las demás.
- **Los visitantes** tienen en cada tienda su propia cuenta, cesta e inicio de
  sesión, también en un mismo dominio.
- **Línea de comandos**: `shop:list`, `shop:create`, `shop:update` y `shop:delete`.
  Con `--shop=<nombre>`, cualquier comando vale para una tienda; sin ello, los
  ajustes y las páginas son los de la principal.

Una dirección que empieza por `https://` redirige a HTTPS toda petición HTTP sin
cifrar.

## Línea de comandos

Todo lo que sabe hacer la tienda también está disponible en la terminal:

```bash
bin/shoprex                       # todos los comandos
bin/shoprex help product:create   # un comando en detalle

bin/shoprex product:create --name="Camiseta" --sku=TS-1 --price=19.90 --price-mode=gross \
    --status=active --option "Talla=S,M" --option "Color=Rojo,Azul" --variant "S,Rojo=5"
bin/shoprex product:update TS-1 --price=17.90
bin/shoprex stock:adjust TS-1 10 --variant="M,Azul" --reason=restock
bin/shoprex order:list --status=pending --json
bin/shoprex order:update 42 --status=shipped --notify
bin/shoprex setting:set default_language es
```

| Grupo | Para |
|---|---|
| `product:` `file:` `license:` `image:` `category:` `stock:` | Catálogo, traducciones, opciones, imágenes, claves de licencia, existencias |
| `order:` `quote:` `invoice:` `withdrawal:` `rma:` `finance:` | Pedidos (a mano o por la caja), presupuestos, facturas, desistimientos, reclamaciones, informe anual |
| `customer:` `group:` `contact:` `admin:` | Clientes, grupos de clientes, exportación/eliminación según el RGPD, mensajes, cuentas de administración |
| `page:` `menu:` `newsletter:` `legal:` `email:` | Páginas, menús, boletín, documentos legales, plantillas de correo, correo de prueba y registro de correos |
| `setting:` `maintenance:` `tax:` `shipping:` `numbering:` | Ajustes, abrir y cerrar la tienda, IVA, métodos de envío, series de numeración |
| `install` `doctor` `dashboard` `audit:` `error:` `cron:` `route:` | Instalación, comprobación del estado, cifras clave, registro de auditoría, informe de errores, tareas diarias, acceso directo a cualquier página o formulario |

- **Sin inicio de sesión.** Quien puede ejecutar archivos en la carpeta del proyecto ya
  puede leer `config/installed.php` y, con ello, la base de datos, así que la línea de
  comandos siempre tiene todos los permisos. Los cambios aparecen en Admin → Registro de
  auditoría como `cli:<usuario del sistema>`. El servidor web nunca entrega `bin/`.
- **Las mismas reglas que el sitio web.** Los comandos pasan por los mismos
  controladores que las páginas, con las mismas comprobaciones, cambios de existencias y
  correos.
- **Las actualizaciones solo cambian lo que usted indica.** Todo lo demás conserva su valor.
- **Para scripts:** `--json` muestra los datos, los errores van a la salida de error y el
  código de salida es 0 (hecho), 1 (fallido) o 2 (uso incorrecto). Eliminar y cancelar
  preguntan antes; `--yes` omite la pregunta y es obligatorio cuando nadie puede
  responder. `--content=@page.html` lee un valor de un archivo y `-` de la entrada
  estándar; use esto último para contraseñas, que de otro modo aparecerían en la lista de
  procesos. Un valor que empiece realmente por `@` se escribe con `@@`.
- **Ejecútelo como el usuario del servidor web** cuando se escriban archivos (imágenes,
  facturas); si no, es posible que el sitio no pueda sustituirlos después:
  `sudo -u www-data bin/shoprex ...`

Instalación sin navegador:

```bash
SHOPREX_INSTALL_DB_PASS=... SHOPREX_INSTALL_ADMIN_PASS=... bin/shoprex install \
    --db-name=shoprex --db-user=shoprex --url=https://shop.example.com \
    --admin-user=admin --admin-email=admin@example.com
```

## Seguridad

- **CSRF**: todo formulario o llamada AJAX que cambia algo está protegido con un token por
  sesión (`Core\Csrf`, más una pequeña copia independiente de
  `csrfField()`/`requireCsrf()`/`verifyCsrf()` en `install.php`, que en ese momento aún no
  puede usar las clases de la aplicación; ambas leen y escriben la misma clave de sesión).
  `verifyCsrf()` exige que *tanto* el token enviado como el de la sesión no estén vacíos
  antes de compararlos: `hash_equals('', '')` devuelve `true` en PHP, de modo que sin esa
  comprobación una petición falsificada sin token podría pasar cuando la sesión de la
  víctima todavía no hubiera generado ninguno. La cookie de sesión es `HttpOnly`,
  `SameSite=Lax` y, con HTTPS, `Secure` (`config/config.php`), y el inicio de sesión y el
  registro renuevan el identificador de sesión (`regenerateSession()`) contra la fijación.
- **Protección con `.htaccess`** (solo Apache, véase [Requisitos](#requisitos)): la raíz
  del proyecto envía `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` y
  `Permissions-Policy` y bloquea los archivos ocultos; `config/`, `lang/`, `sql/`, `src/`,
  `bin/`, `tests/` y `storage/` están totalmente cerradas al acceso web directo; `uploads/`
  impide ejecutar PHP (protección adicional frente a archivos maliciosos); las facturas de
  `storage/` solo se entregan por la ruta con control de acceso
  `/order/{orderNumber}/invoice`.
- **HTTPS obligatorio**: si la dirección de la tienda (**Admin → Tiendas**) usa
  `https://`, cada petición HTTP se redirige con 301 a su equivalente HTTPS
  (`config/config.php`, que tiene en cuenta `X-Forwarded-Proto` detrás de un proxy
  inverso). Depende del protocolo de la propia URL en lugar de estar siempre activo, por
  lo que una URL `http://` (desarrollo local, entorno de pruebas aún sin HTTPS) nunca se
  fuerza ni entra en bucle. En el `.htaccess` de la raíz hay una versión equivalente a
  nivel de servidor (desactivada con comentarios) para quien prefiera que lo haga Apache
  antes de PHP.
- Las contraseñas se guardan con `password_hash()`/`password_verify()` (bcrypt); se usan
  consultas preparadas en todas partes.

No se ha hecho una auditoría de seguridad profesional completa: revise el código antes de
usarlo en producción, sobre todo la subida de archivos y el control de acceso a la
administración.

## Roles de administración

Definidos en `Core\Auth\AdminAuth`:

| Rol | Acceso |
|---|---|
| **Superadministrador** | Todo: productos, categorías, inventario, páginas, menús, pedidos (incluida la cancelación), finanzas, clientes, ajustes, mantenimiento, envío y gestión de otras cuentas de administración |
| **Gestor** | Productos, claves de licencia, grupos de clientes, presupuestos, cupones, opiniones, categorías, inventario, páginas, menús y boletín, además de **pedidos** (ver, cambiar el estado, crear a mano y modificar los artículos, pero no cancelar ni reembolsar); sin acceso a finanzas, clientes, ajustes, envío, países y monedas ni cuentas de administración |
| **Atención al cliente** | Ve los pedidos sin modificarlos y se ocupa de desistimientos, reclamaciones, mensajes de contacto y opiniones |

Las cuentas se gestionan en **Admin → Cuentas de administración** (solo
superadministrador): crear otras cuentas, asignar un rol, desactivar y volver a activar,
restablecer contraseñas o eliminar. El sistema conserva siempre al menos un
superadministrador activo: no se puede eliminar, degradar ni desactivar al último.

Una cuenta de gestor o de atención al cliente se puede limitar a determinadas
tiendas, véase [Varias tiendas](#varias-tiendas-dominios-y-subdirectorios).

Cada persona configura el **inicio de sesión en dos pasos** y cambia su contraseña bajo su
nombre, al final del menú. Entonces, para iniciar sesión hace falta además un código de una
aplicación de autenticación o uno de los diez códigos de recuperación. Si alguien pierde
ambos, un superadministrador lo desactiva en las cuentas de administración, o en el
servidor `bin/shoprex admin:update <nombre> --reset-two-factor`.

Para añadir un rol, añada una etiqueta a `AdminAuth::ROLES` e indique en
`AdminAuth::CAPABILITIES`, en el mismo archivo, a qué secciones da acceso; adapte también el
`ENUM` de la columna `role` en `sql/schema.sql` (o `ALTER TABLE admin_users MODIFY role
ENUM(...)` en una base de datos existente). Tenga en cuenta que «pedidos» y «cancelar un
pedido» son dos permisos distintos (`orders` / `orders_delete`), precisamente para poder
conceder uno sin el otro, como aquí al gestor.

## Tema de la tienda

**Admin → Ajustes** ofrece dos opciones independientes, que se aplican de inmediato a todos
los visitantes:

### Diseño (paquetes de tema)

Un diseño es una estructura de página completa y no solo colores; por ejemplo, el paquete
incluido **Sidebar Filters** coloca el árbol de categorías en una barra lateral izquierda
fija en lugar de la fila superior. Los paquetes están en `themes/<key>/` y se detectan
automáticamente igual que los idiomas de `lang/*.php`. **Para añadir uno**, cree
`themes/<key>/theme.json` (`{"name": "...", "description": "..."}`, para otros idiomas
también `"translations": {"de": {"name": "...", ...}}`); aparece por sí solo en Admin →
Ajustes → Diseño, sin cambiar código. Un paquete puede sustituir cualquiera de estas tres
plantillas con un archivo del mismo nombre:

| Archivo | Sustituye | Si falta |
|---|---|---|
| `header.php` | Todo desde `<html>` hasta la apertura de `<main>` | `src/Views/storefront/theme/default/header.php` |
| `footer.php` | Todo desde el cierre de `<main>` | `src/Views/storefront/theme/default/footer.php` |
| `home.php` | El listado de productos (inicio, categoría y búsqueda en una categoría) | `src/Views/storefront/theme/default/home.php` |

Un paquete solo necesita los archivos que realmente cambia: el paquete **Default** no
incluye ninguno, y **Sidebar Filters** solo sustituye `home.php` y añade su propio
`style.css` (se carga después de `assets/css/style.css`, de modo que puede completar o
cambiar el diseño sin tocar la hoja principal). Las *plantillas* de un paquete están en
`src/Views/storefront/theme/<key>/` (sin acceso web directo), mientras que su *manifiesto y
sus archivos estáticos* (`theme.json`, `style.css`) permanecen en `themes/<key>/`
(accesible); véase [claude_architecture.md](claude_architecture.md). De la resolución se
encarga `Core\ThemeManager::resolve()`, llamado desde
`Core\Renderer::render()`/`renderSlot()`; todos los controladores de la tienda usan uno de
ellos en vez de incluir directamente una cabecera. A propósito **no** se pueden subir temas
en .zip desde el navegador: eso permitiría a cualquiera con acceso de administración
ejecutar PHP arbitrario en el servidor; añadirlo sería un cambio aparte, con su propia
revisión de seguridad.

### Color de acento

Cambia el color de botones, enlaces, distintivos y barra de navegación en el diseño activo.
Se incluyen tres (`src/Support/ColorThemes.php`): **Estándar** (claro), **Medianoche**
(oscuro, con el modo nativo `data-bs-theme="dark"` de Bootstrap 5.3) y **Océano** (claro,
acento verde azulado). Bootstrap se incluye ya compilado y no a partir de Sass, así que los
colores de sus componentes son valores fijos y no variables CSS; por eso cada tema define
una propiedad `--shop-accent` con la que `assets/css/style.css` recolorea justo las clases
de Bootstrap que usa este proyecto (botones, enlaces, distintivos, casillas, etc.). Para
añadir uno basta una línea más en ese archivo, con `bs_theme` (`light`/`dark`), un color
`accent` y un color `navbar_bg`; no hace falta cambiar CSS, salvo que quiera recolorear algo
que `style.css` aún no contemple.

## Idiomas

Disponible en inglés, alemán, francés, español, neerlandés y polaco, **tanto** en la tienda
como en la administración, y preparada para más idiomas sin cambiar el código de cada
página:

- `lang/en.php`, `de.php`, `fr.php`, `es.php`, `nl.php` y `pl.php` devuelven cada uno una
  tabla simple `'namespace.key' => 'string'` (más de 1900 claves, las mismas en todos los
  archivos); `__('key', ['token' => $value])` (`Services\I18n::t()`) busca en el idioma
  actual, recurre al inglés si falta algo y sustituye los `{token}`.
- **Añadir un idioma**: coloque un nuevo archivo `lang/xx.php` con las mismas claves (la
  entrada `_meta_name` define su nombre, p. ej. `'Italiano'`); se detecta en todos los
  lugares donde se elige idioma, sin más cambios. **Admin → Ajustes → Idiomas** lo explica
  también en la propia administración.
- **Activar o desactivar idiomas** en **Admin → Ajustes → Idiomas** sin borrar el archivo:
  el idioma sigue siendo conocido (y se puede usar, por ejemplo, para mostrar un pedido o
  cliente anterior en ese idioma), pero desaparece de todos los selectores, de `?lang=` y
  de las pestañas de idioma de Páginas/Plantillas de correo/Categorías/Productos en cuanto
  se desmarca (`Services\I18n::enabledLanguages()`, frente a `::availableLanguages()` para
  «todos los archivos existentes»). **Si solo se activa un idioma, desaparece cualquier
  selector**, porque solo se muestra con más de uno. Siempre queda al menos un idioma
  activo; si se guarda sin marcar ninguno, se vuelven a activar todos en lugar de dejar el
  sitio sin idioma.
- Visitantes y administradores pueden **cambiar de idioma en cualquier momento** con el
  selector de la barra de navegación (tienda) o del menú lateral (administración);
  `?lang=xx` se guarda en `$_SESSION['language']` durante el resto de la visita
  (`getCurrentLanguage()`/`languageSwitchUrl()`). Mientras no elijan ninguno, se aplica
  **Admin → Ajustes → Idioma** (`default_language`), que debe ser un idioma activado. Al
  cambiarlo, los nombres de productos, categorías, menús, métodos de envío y tipos
  impositivos se intercambian con sus traducciones. El instalador, disponible en todos los
  idiomas de `lang/`, también lo pregunta (`bin/shoprex install --language=es`).
- Las fechas también se escriben según el idioma (`formatLocalDate()`: `Aug 25, 2026` /
  `25.08.2026` / `25 août 2026`; en español `25/08/2026`). `date()` de PHP no conoce los
  idiomas, así que uno que quiera los meses con letras necesita su lista allí, como el
  francés; un formato numérico no necesita ninguna. Conviene saberlo si añade un idioma
  propio y sus fechas salen en inglés.
- **Alcance**: lo anterior abarca la interfaz (navegación, etiquetas, botones, mensajes,
  correos, facturas) en todos los idiomas activados. **El nombre, la descripción breve, la
  descripción y los nombres y valores de las opciones de los productos** (p. ej. «Talla» /
  «S, M, L») también se traducen: **Admin → Productos → editar** tiene una pestaña por
  idioma; un campo vacío muestra el texto del idioma predeterminado. Internamente, las filas
  de `products`/`product_options`/`product_option_values` contienen solo el idioma
  predeterminado; los demás están en `product_translations` /
  `product_option_translations` / `product_option_value_translations`
  (`Services\TranslationOverlay` los superpone al mostrar la página). La búsqueda y la
  ordenación por nombre (`Services\ProductListing`) usan también el texto traducido. **Los
  nombres de las categorías** y su `intro_text` se traducen igual en Admin → Categorías. Las
  páginas (tabla `pages`) funcionan de otro modo: una fila completa por idioma; véase Admin →
  Páginas.

## Accesibilidad

La tienda, la administración y el instalador siguen las Pautas de Accesibilidad para el
Contenido Web (WCAG) 2.2, nivel AA. En la práctica: todas las funciones se pueden usar con
el teclado, también ordenar y recortar; los campos, botones, imágenes y tablas tienen
nombre; los errores llevan a su campo; los colores tienen suficiente contraste en los tres
temas; el texto se puede ampliar al 400 %.

Lo que depende de usted:

- **Describa las imágenes de sus productos** (Producto → Imágenes). Los lectores de
  pantalla leen ese texto.
- Use los títulos y listas del editor en sus páginas, y enlaces que digan adónde llevan.
- Las tiendas nuevas tienen una página «Accesibilidad» en el pie. **Es una plantilla**:
  compruébela, complétela u oculte la entrada del menú. En la UE, la Ley Europea de
  Accesibilidad puede exigir esa información y una tienda accesible.

Límites conocidos: los archivos PDF (facturas, informe anual) no están etiquetados para
lectores de pantalla; la página del pedido contiene la misma información. La tienda se ha
comprobado con pruebas automáticas, en un navegador y con el teclado, pero no por una
persona experta independiente ni con todos los lectores de pantalla.

## Menús

**Admin → Menús** gestiona dos menús independientes y anidables:
- **Menú principal**: la barra de navegación en el `header.php` del tema activo, con desplegables para las entradas que contienen otras.
- **Menú del pie**: una lista de enlaces en el `footer.php` del tema activo.

Cada entrada es una **URL propia**, una **categoría** (enlaza a `/category/{slug}`, con los
productos de sus subcategorías) o una **página** (enlaza a `/page/{slug}`). Se ordenan
arrastrando el tirador &#10021; (se guarda al momento con `POST /admin/menus/reorder`);
arrastrar solo cambia el orden entre entradas del mismo nivel, nunca mueve una entrada por
error bajo otra. La profundidad es ilimitada, como en las categorías.

## Mantenimiento

**Admin → Mantenimiento** (solo superadministrador) cierra la tienda a los visitantes:

| Estado | Visitantes | Clientes con sesión iniciada |
|---|---|---|
| **La tienda está abierta** | todo | todo |
| **Cerrada, los clientes pueden iniciar sesión** | página de mantenimiento, inicio de sesión, restablecer contraseña, formulario de contacto, páginas, documentos legales | además: historial y detalles de pedidos, pagar un pedido pendiente, facturas, desistimiento, comunicar un problema, exportación de datos |
| **Completamente cerrada** | solo la página de mantenimiento | solo la página de mantenimiento |

- El título y el texto se pueden editar para ambas variantes en cada idioma activado. Son
  texto sin formato; un campo vacío recupera el texto estándar.
- La administración funciona siempre, y cada una de sus páginas recuerda que la tienda está
  cerrada. Los administradores ven la tienda cerrada como todos los demás. Si no puede
  iniciar sesión: `bin/shoprex maintenance:set off`.
- Los carritos se conservan. Las cuentas nuevas y la eliminación de cuentas esperan a que la
  tienda vuelva a abrir.
- Quien estuviera pagando en PayPal o Stripe cuando se cerró la tienda verá su pago
  registrado al volver, en ambas variantes.
- Las páginas cerradas responden con el estado 503 y `Retry-After`, para que los buscadores
  vuelvan más tarde. Las imágenes y hojas de estilo siguen accesibles y las tareas diarias
  continúan.
- «Completamente cerrada» cierra también el aviso legal. Si debe estar siempre disponible,
  incluya los datos en el texto.

## Usuarios de prueba

En **Admin → Clientes** hay un formulario «Crear usuario de prueba» (nombre de usuario,
correo y contraseña a su elección) que crea una cuenta de cliente con `is_test_account = 1`.
Quien inicia sesión en la tienda con ella ve siempre el aviso **MODO DE PRUEBA**, y cada
pedido que hace:

- usa `Payment\TestGateway`, que **no hace ninguna llamada de red a PayPal, Stripe ni a
  ningún otro sitio** y marca el pedido enseguida como pagado (simulado); nunca se mueve
  dinero real, sea cual sea la forma de pago elegida;
- se anota en `inventory_log` (para que el ensayo se vea en **Admin → Inventario**), pero
  **nunca reduce las existencias reales**: el `UPDATE products SET stock_quantity = ...`
  correspondiente se omite;
- lleva `orders.is_test_order = 1` y por eso queda **fuera de todas las cifras
  financieras**: ingresos, reembolsos y pedido medio, desgloses por mes y forma de pago, las
  cifras del panel de control y el libro de movimientos (a los pedidos de prueba ni siquiera
  se les crea una fila en `transactions`).

Los pedidos de prueba sí aparecen en **Admin → Pedidos** y en «Pedidos recientes» del panel
de control (ambos con filtro y con la marca `TEST`), para que pueda revisar el ensayo; solo
se excluyen de las cifras del negocio real. Una cuenta de prueba se elimina en **Admin →
Clientes → [cuenta] → Eliminar usuario de prueba**.

## Paginación

El listado de productos (inicio, categorías y resultados de `/search`) ofrece **20 / 50 /
200 / Mostrar todo** por página. La elección del visitante se guarda en
`$_SESSION['per_page']` y se aplica a todos los listados durante su visita, sin repetirla en
la dirección. Mientras no elija, se usa el valor de **Admin → Ajustes → Listados de
productos** (`items_per_page_default`, de serie `20`). Los controles de paginación de
Bootstrap (`renderPagination()` en `src/view-helpers.php`, que delega en
`Support\Pagination`) aparecen cuando hay más de una página.

## Descuentos y períodos de disponibilidad

Cada producto (**Admin → Productos → editar → Descuento / Período de disponibilidad**)
puede tener, por separado:

- **Un descuento**: porcentaje o importe fijo, opcionalmente con fecha y hora de inicio y/o
  fin. Mientras está activo aparece como distintivo (p. ej. «20 %» o el ahorro en euros)
  junto al precio, en el listado y en la página del producto, con una línea sobre la
  validez cuando hay fechas (`formatDiscountDateRange()` en `src/view-helpers.php`). La
  ordenación por precio usa el precio rebajado actual.
- **Un período de disponibilidad**: `available_from`/`available_until`. Fuera de él, el
  producto está completamente oculto: no aparece en listados ni búsquedas, *y* su dirección
  directa da 404, como si no existiera (`isProductCurrentlyAvailable()`). Sirve para que un
  producto empiece o termine en una fecha concreta sin tocar su `status`.

## Cupones y opiniones

**Admin → Cupones**: porcentaje, importe con impuestos o envío gratuito, opcionalmente con
período, valor mínimo, número total de usos y una sola vez por cliente. El descuento se
reparte proporcionalmente entre las líneas y el impuesto de cada una se calcula sobre el
resto, de modo que la factura y los asientos cuadran también con varios tipos impositivos.
Los pedidos cancelados devuelven el uso.

**Admin → Opiniones**: los clientes pueden opinar sobre un producto cuando se ha enviado un
pedido con él, y cambiar su opinión después. Nada aparece antes de que alguien lo apruebe, y
la página del producto explica cómo se comprueban las opiniones. Se pueden desactivar en los
ajustes.

## Productos digitales

Marque «Producto digital» en el formulario del producto y elija justo debajo uno o varios
archivos, también al crearlo. Después se sustituyen y eliminan en «Gestionar archivos».
Entonces no se aplican existencias, peso ni plazo de entrega; en un carrito con artículos
físicos, el envío solo se calcula para estos. Sin archivo, el producto no se puede comprar.

- **Disponibilidad:** en cuanto el pedido está pagado, sea como sea, o cuando usted mismo lo
  pone como enviado o completado (p. ej. para clientes que pagan con factura). El cliente
  recibe un correo con un enlace secreto que funciona sin cuenta; los archivos están también
  en la página del pedido. Un pedido que solo contiene descargas se completa por sí solo.
- **Límites:** 10 descargas por archivo y 365 días de serie (**Admin → Ajustes**, 0 = sin
  límite), indicados en la página del producto. En la página de un pedido ve qué se ha
  descargado y puede reenviar o renovar el enlace; al renovarlo, el anterior deja de valer.
  Cancelar o reembolsar por completo un pedido bloquea sus descargas.
- **Derecho de desistimiento:** en la caja, el cliente debe aceptar que la descarga se
  facilite de inmediato y que con ello termina el derecho de desistimiento. El momento se
  guarda y se confirma en el correo. Los pedidos introducidos a mano no tienen esa
  aceptación, por lo que se puede desistir de ellos.
- **Los archivos** están en `storage/downloads/` y nunca son accesibles directamente. Los
  grandes se pueden copiar por FTP en `storage/incoming/` y elegirse después en la
  administración, o añadirse con `bin/shoprex file:add`. Si sustituye un archivo, los
  compradores anteriores también reciben la nueva versión.

**Las claves de licencia** se activan en **Admin → Ajustes → Más funciones** y se eligen
después en cada producto digital. Cada unidad vendida recibe su propia clave:

| De dónde viene la clave | Qué ocurre |
|---|---|
| Claves propias, de una reserva | Introdúzcalas una por línea, en el producto o en **Admin → Claves de licencia**. Tras el pago, el cliente recibe una. No se pueden vender más de las que haya. |
| Creadas por usted para cada pedido | Para claves de un programa propio. Tras el pago, el cliente puede descargar los archivos enseguida y lee que la clave llegará después. El pedido espera en el panel de control; introduzca la clave en su página y la tienda la envía por correo. |
| Generadas por la tienda | Claves aleatorias como `K7PQM-2XH4D-9RTWA-BC6EF`. La tienda no tiene ningún servicio en el que su programa pueda comprobarlas. |

El cliente encuentra las claves en el correo, en la página del pedido y tras el enlace de
descarga. Una clave entregada no se vuelve a vender, ni siquiera tras una cancelación.

No se incluye: streaming. Los productos digitales para consumidores de otros países de la UE
pueden requerir el tipo impositivo de su país, véase
[Vender al extranjero](#vender-al-extranjero); consulte a su asesor fiscal.

## Archivos CSV

Los productos, los pedidos (listas, una línea por artículo) y los asientos (**Finanzas**) se
pueden guardar como CSV. En inglés, los archivos usan comas y puntos; en todos los demás
idiomas, punto y coma y coma decimal. Las hojas de cálculo abren ambos directamente.

**Admin → Productos → Importar CSV** vuelve a leer el formato exportado. Los productos se
reconocen por su `sku`; las columnas que faltan en el archivo se quedan como están y las
líneas con errores se omiten. La vista previa enumera todos los cambios antes de escribir
nada. Los productos nuevos sin columna `tax_rate` reciben el tipo predeterminado. Las
opciones, y las existencias de los productos con opciones, no forman parte de ello.

## IVA

**Admin → Ajustes → IVA** activa o desactiva el impuesto en toda la tienda (`vat_enabled`).
**Admin → Tipos impositivos** gestiona cualquier número de tipos (p. ej. «General 21 %»,
«Reducido 10 %»), uno de ellos predeterminado para los productos nuevos.

- **Precio del producto** (Admin → Productos → editar → Precio e IVA): elija un tipo e
  introduzca el precio **neto o bruto**; una indicación en JavaScript muestra el otro valor
  mientras escribe, y el servidor calcula por su cuenta y guarda el precio **neto** (nunca se
  fía del cálculo del navegador). `products.price_entry_mode` recuerda cuál introdujo, para
  que el formulario lo muestre igual la próxima vez.
- **En la tienda** se muestra siempre el precio **bruto** (con impuestos)
  (`getGrossPrice()` en `src/view-helpers.php`, que delega en `Services\TaxCalculator`), con
  la indicación de que incluye el IVA.
- **Carrito, caja, pedidos, correos y factura** usan los mismos precios brutos e indican el
  IVA **incluido** en el total, una línea por tipo. El envío tributa como los artículos: con
  dos tipos se reparte en proporción a su valor. El precio neto se guarda con cuatro
  decimales, para que cualquier precio bruto sea exacto.
- Cada fila de `order_items` guarda `tax_rate_percent`/`tax_amount` en el momento de la
  compra, así que los pedidos y facturas antiguos siguen siendo correctos aunque después
  cambie o elimine un tipo.
- Con el IVA desactivado, los precios se muestran y cobran exactamente como se introdujeron,
  sin impuesto añadido ni desglosado en ningún sitio.

## Pagos

La conexión con los proveedores está en `src/Payment/` (`PayPalGateway.php`/`StripeGateway.php`/`BankTransferGateway.php`/`InvoiceGateway.php`/`TestGateway.php`, tras la interfaz común `PaymentGateway`):

- **PayPal**: llamadas REST reales a Orders v2 (de serie en el entorno de pruebas). Configure
  `PAYPAL_CLIENT_ID`/`PAYPAL_CLIENT_SECRET`/`PAYPAL_MODE` en **Admin → Ajustes → Pago** (tiene
  prioridad y se guarda en la tabla `settings`) o como constantes de `config/config.php` /
  variables `SHOPREX_PAYPAL_*` (valor de reserva). Sin datos de acceso válidos, el pedido se
  crea igualmente y queda «pendiente», de modo que el resto del proceso se puede probar en
  local.
- **Tarjeta de crédito**: Stripe Checkout Sessions (de serie en modo de prueba). Con
  `STRIPE_SECRET_KEY`/`STRIPE_PUBLISHABLE_KEY` vale lo mismo: los ajustes tienen prioridad
  sobre las constantes, y sin claves reales el pedido queda pendiente.
- **Otras formas de pago a través de Stripe**: Klarna, Amazon Pay, adeudo directo SEPA, EPS,
  Bancontact, iDEAL, Przelewy24 y TWINT, cada una con su interruptor en los ajustes y
  desactivadas al principio. También deben estar activadas en su cuenta de Stripe. Apple Pay y
  Google Pay van con la tarjeta. Un adeudo directo tarda días; hasta entonces el pedido indica
  que el banco lo está procesando.
- **Efectivo al recoger** y **contra reembolso**: sin proveedor, con suplemento opcional. El
  primero aparece con los métodos de envío marcados como recogida; el segundo, con los demás.
- **Transferencia bancaria**: sin API externa. El pedido se crea como «pendiente», el cliente
  recibe por correo sus datos bancarios (**Admin → Ajustes → Datos de la tienda**) y un
  administrador marca el pedido como «pagado» en **Admin → Pedidos** cuando llega la
  transferencia.

**Notificaciones (webhooks):** introduzca en PayPal y Stripe las direcciones que aparecen en
**Admin → Ajustes → Pago**. Así un pago cuenta enseguida, aunque el cliente cierre el navegador
antes de volver. La tienda no se fía de nada de lo que diga el mensaje: solo lo toma como motivo
para preguntar al proveedor. Sin webhooks, `order:check-payments` (véase más abajo) hace lo mismo
periódicamente.

**Reembolsos:** en la página del pedido (superadministrador), totales o parciales, o al
cancelar. Si se pierde la respuesta de un proveedor, el reembolso queda marcado como pendiente y
bloquea otros hasta que usted lo haya comprobado allí y lo haya resuelto.

## Vender al extranjero

Desactivado al principio, en **Admin → Países y monedas** (superadministrador):

- **País principal** de la tienda y **países de entrega**, cada uno con los impuestos del país
  principal, con tipos propios o exento como exportación.
- **Precios en el extranjero**: o bien se mantienen iguales con impuestos, o bien se suma al
  precio neto el impuesto del país.
- **Monedas** con un tipo de cambio que usted mantiene. El pedido conserva sus impuestos, su
  moneda y su tipo de cambio, y la contabilidad sigue en la moneda de la tienda.
- **Gastos de envío** por método y peso (**Admin → Envío**), con una lista de países y un recargo
  para cada uno. No se puede pedir a un país al que no llega ningún método.

Las empresas de otros países de la UE compran sin impuestos cuando usted ha comprobado su
NIF-IVA. Qué impuestos se aplican, a partir de qué volumen de ventas y dónde se declaran es una
pregunta para su asesor fiscal.

## Clientes de empresa

Cada parte tiene su propio interruptor en **Admin → Ajustes → Clientes de empresa**, todos
desactivados al principio:

- **Cuentas de empresa:** los clientes se registran con empresa, NIF-IVA y una referencia para
  las facturas. Un superadministrador las aprueba o rechaza en la página del cliente, que recibe
  un correo. Solo después se aplican los precios para empresas.
- **Grupos de clientes** con descuento (**Admin → Grupos de clientes**).
- **Precios escalonados**, para todos o para un grupo, en el formulario del producto.
- **Precios sin IVA** para los grupos que lo deseen; el IVA se suma en el carrito.
- **Cantidades mínimas**, unidades de embalaje y pedido mínimo.
- **Presupuestos:** los clientes piden un precio para su carrito. Usted lo indica en **Admin →
  Presupuestos** y el cliente compra a ese precio.
- **Facturas electrónicas**, véase [Facturas](#facturas).

## Boletín

Se activa en **Admin → Ajustes → Más funciones**. Entonces es posible suscribirse al pie de
cada página, al registrarse y en la cuenta. Hay que marcar una casilla de consentimiento, que
nunca está marcada de antemano, y confirmar después con el enlace de un correo; las direcciones
que nadie confirma se eliminan a los 7 días.

Los clientes se dan de baja con el enlace de cada boletín, sin iniciar sesión, o en **Mi cuenta
→ Mis datos**. Funciona también con el boletín desactivado; entonces no se envía nada. Si un
cliente cambia el correo de su cuenta, el boletín va a la nueva dirección.

Los boletines se escriben en **Admin → Boletín**, para todos los suscriptores o para un idioma;
envíeselo primero a sí mismo y después a todos. Salen poco a poco con `cron:mails` o con el botón
del panel de control. El enlace para darse de baja se añade aunque la plantilla no lo contenga, y
funciona también con el botón que muestran algunos programas de correo. Quien se da de baja se
elimina de la lista.

## Plantillas de correo

Introduzca el servidor SMTP de su proveedor en **Admin → Ajustes → Envío de correo** (o
`bin/shoprex setting:set smtp_host ...`) y envíese allí un correo de prueba. Si cambia de
servidor, hay que volver a introducir la contraseña. También puede definir `SHOPREX_SMTP_HOST`,
`_PORT`, `_ENCRYPTION` (`tls`, `ssl` o `none`), `_USER` y `_PASS` en el entorno. Sin servidor se
usa `mail()` de PHP.

`Services\Mailer` envía con el PHPMailer incluido. Cada intento se anota en la tabla `email_log`,
y el panel de control muestra cuántos han fallado en los últimos 7 días. Un correo que no se
puede enviar nunca detiene un pedido ni un registro. Los correos tienen versión HTML y de texto;
el remitente es `SHOPREX_MAIL_FROM` o, si no está definido, el correo de la tienda de **Admin →
Ajustes**.

Cada correo es `{{_header}}` + el texto de la plantilla + `{{_footer}}`, todo editable por idioma
en **Admin → Plantillas de correo**, donde se muestran los `{{token}}` disponibles:

| Plantilla | Se envía cuando |
|---|---|
| `_header` / `_footer` | Envuelven todos los correos siguientes (imagen común) |
| `order_confirmation` | Se hace un pedido: incluye la tabla de artículos (generada automáticamente, no editable), la factura PDF adjunta y las páginas «Condiciones generales» y «Derecho de desistimiento» |
| `order_notify_shop` | Se hace un pedido: a la tienda, con un enlace y el cliente como dirección de respuesta |
| `order_status_update` | Admin → Pedidos → se marca el aviso al cliente al cambiar el estado |
| `registration_welcome` | Un cliente se registra |
| `password_reset` | Contraseña olvidada (`/forgot-password` / `/reset-password`) |
| `invoice_resend` | Admin → Pedidos → reenviar la factura |
| `payment_problem_notify_shop` | Llega dinero para un pedido cancelado, dos veces o con un importe incorrecto: a la tienda |
| `download_ready` | Las descargas de un pedido están disponibles o se reenvía el enlace |
| `license_keys` | Un pedido recibe sus claves de licencia después de las descargas |
| `terms_changed` | Cambian las condiciones generales, si usted quiere ese correo |
| `newsletter_confirm` / `newsletter` | Alguien se suscribe / se envía un boletín |
| `company_request_notify_shop` / `company_approved` / `company_rejected` | Se registra una empresa: a la tienda / su decisión: al cliente |
| `quote_request_notify_shop` / `quote_offered` / `quote_rejected` | Un cliente pide un presupuesto: a la tienda / su respuesta: al cliente |
| `payment_reminder` | Recordatorio de pago, a mano o por la tarea diaria |
| `contact_form_notify_shop` / `contact_form_confirmation` | Se envía el formulario de contacto: a la tienda / al remitente |
| `withdrawal_request_received` / `withdrawal_request_notify_shop` | Se envía un desistimiento: al cliente / a la tienda |
| `withdrawal_request_approved` / `withdrawal_request_rejected` | Admin → Desistimientos → decisión con aviso al cliente |
| `rma_ticket_received` / `rma_ticket_notify_shop` | Se comunica un defecto: al cliente / a la tienda |
| `rma_ticket_status_update` | Admin → Reclamaciones → cambio de estado con aviso al cliente |
| `account_deletion_warning` | Limpieza de cuentas inactivas según el RGPD, 3 meses antes de la eliminación; véase [Protección de datos (RGPD)](#protección-de-datos-rgpd) |

Si falta una plantilla en un idioma, se usa la inglesa (`Mailer::getTemplate()`), así que solo
hay que traducir lo que usted haya cambiado.

## Facturas

En la caja se genera una factura PDF (`InvoiceGenerator::generateForOrder()`, llamada desde
`Services\CheckoutService::placeOrder()` justo después de crear el pedido) en el idioma del
pedido, y:

- se **envía** como adjunto de la confirmación del pedido;
- se **guarda** en `storage/invoices/` (nunca accesible directamente desde la web, véase
  [Seguridad](#seguridad)) y se anota en la tabla `invoices`;
- la pueden **descargar** el cliente desde su historial (`/account`) y cualquier administrador
  desde Admin → Pedidos, en ambos casos por `/order/{orderNumber}/invoice`, que comprueba que el
  pedido pertenece a quien lo solicita o que es un administrador.

La factura (nombre de la tienda, número de factura y de pedido, dirección de facturación, tabla
de artículos y, si procede, desglose del IVA por tipo) la dibuja `Services\SimplePdf`, una fina
capa sobre el tFPDF incluido, con una fuente incrustada.

**Facturas electrónicas** (**Admin → Ajustes → Clientes de empresa**, desactivadas al
principio): la factura de una empresa es entonces un archivo PDF/A-3 con sus datos como XML
dentro (ZUGFeRD / Factur-X, perfil EN 16931). Si la referencia del cliente es una Leitweg-ID,
como la que tienen las administraciones alemanas, hay además un archivo XRechnung, en el correo
y en `/order/{orderNumber}/invoice.xml`. Los ajustes indican lo que aún falta, como la dirección
de la tienda o un IBAN. Los archivos se crean según la norma y los comprueban las pruebas
propias de la tienda, pero no el validador oficial; pruebe antes uno con su destinatario.

## Protección de datos (RGPD)

- **Exportación**: cada cliente puede descargar todo lo que shopRex guarda sobre él (perfil,
  direcciones, historial completo de pedidos, claves de licencia, presupuestos, boletín, lista
  de deseos, opiniones) como JSON en **Mi cuenta → Exportar mis datos** (`/account/export`); un
  administrador puede hacer lo mismo en **Admin → Clientes → [cliente]**. Ambos usan
  `Services\GdprService::exportData()`.
- **Eliminación («derecho de supresión»)**: los clientes pueden eliminar su propia cuenta (hay
  que volver a introducir la contraseña, `/account/delete`); los administradores, la de
  cualquier cliente en **Admin → Clientes → [cliente] → Eliminar cuenta (RGPD)**. Ambos llaman a
  `Services\GdprService::deleteCustomer()`, que borra la fila de `customers` (con direcciones,
  lista de deseos y opiniones), pero **conserva sus pedidos** sin nombre, dirección ni notas:
  una interpretación del art. 17.3.b del RGPD, que exceptúa los datos necesarios para una
  obligación legal de conservación (contabilidad/impuestos). Las facturas PDF ya creadas **no**
  se modifican a posteriori (adapte `Services\GdprService::deleteCustomer()` si en su país se
  aplican otras normas).
- **Eliminación automática por inactividad**: **Admin → Ajustes** (conservación de datos) define
  tras cuántos meses sin actividad se elimina una cuenta (de serie, 24). 3 meses antes, el
  cliente recibe un aviso por correo (plantilla `account_deletion_warning`); iniciar sesión en
  cualquier momento lo anula. `Services\GdprService::runInactivityCleanup()` se encarga de ambos
  pasos; ejecútelo a diario con cron:
  ```bash
  0 3 * * * php /ruta/a/shopRex/bin/shoprex cron:gdpr
  ```
  Los administradores también pueden iniciarlo en **Admin → Ajustes → Ejecutar la limpieza**. Las
  cuentas de prueba (`is_test_account`) nunca se ven afectadas.
- **Recordatorios de pago automáticos**: **Admin → Ajustes → Recordatorios de pago** define tras
  cuántos días un pedido sin pagar puede recibir un recordatorio y si se envía automáticamente o
  solo a mano. Solo afecta a pedidos por transferencia o con factura (los de PayPal/tarjeta se
  liquidan por el proveedor). `Services\PaymentReminderService::runAutomaticReminders()` es la
  parte automática (se puede ejecutar a diario en cualquier caso, pues no hace nada si está
  desactivada):
  ```bash
  0 4 * * * php /ruta/a/shopRex/bin/shoprex cron:reminders
  ```
  Los pagos en línea tienen su propia tarea: pregunta a PayPal/Stripe por los pagos pendientes,
  por si un cliente cerró el navegador justo después de pagar:
  ```bash
  */15 * * * * php /ruta/a/shopRex/bin/shoprex order:check-payments
  ```
  Los correos a muchas personas, como boletines o nuevas condiciones generales, se envían poco a
  poco. Sin esta tarea hay un botón en el panel de control:
  ```bash
  */10 * * * * php /ruta/a/shopRex/bin/shoprex cron:mails
  ```
  Como la limpieza del RGPD, todo ello solo se puede ejecutar en la línea de comandos, no por
  HTTP. Un gestor o administrador también puede enviar un recordatorio a mano en la página del
  pedido con **Enviar recordatorio de pago**, sea cual sea el ajuste automático; por pedido se
  envía uno automáticamente, pero a mano siempre se puede repetir. Los pedidos de prueba
  (`is_test_order`) nunca se ven afectados.

- **Trabajar a la vez:** si otra persona ha cambiado un registro mientras usted tenía abierto su
  formulario, la tienda pregunta antes de sobrescribir el cambio. Los dobles clics cuentan una
  sola vez. Si llega un pago para un pedido cancelado, dos veces o con un importe incorrecto, el
  panel de control lo indica y la tienda recibe un correo.
- **Registro de auditoría del personal** (**Admin → Registro de auditoría**, solo
  superadministrador): qué cuenta hizo qué y cuándo, en qué registro, y si funcionó; también las
  exportaciones y los intentos de abrir algo no permitido. Solo registra al personal, no a
  visitantes, inicios de sesión fallidos ni acciones de clientes, y tampoco contenidos de
  formularios, direcciones IP ni nombres de clientes (un cliente aparece como número). Las
  entradas se eliminan a los 90 días, ajustable de 1 a 365; ocurre por sí solo mientras se usa la
  administración, y con `cron:gdpr`. A cada persona con cuenta se le informa de ello en su propia
  página. Si tiene empleados, mencione el registro en la información de privacidad para ellos;
  donde haya representación de los trabajadores, puede que deba intervenir.

- **Registro de correos**: destinatario, asunto y resultado de cada correo, para averiguar por
  qué no ha llegado alguno (`bin/shoprex email:log`). Las entradas se eliminan a los 90 días,
  ajustable de 7 a 365, y antes si se elimina al cliente.

## Cuando algo va mal

**Admin → Registro de errores** (superadministrador) reúne todo lo que falla en la tienda: los
errores con su lugar en el código fuente, lo que respondieron PayPal o Stripe, los correos que no
se enviaron, y las versiones y ajustes necesarios para entenderlo. Lea el informe, descárguelo,
adjúntelo a un correo y envíelo a quien se ocupe de la tienda; `bin/shoprex error:report
--output=report.txt` hace lo mismo. Añada qué estaba haciendo cuando ocurrió. Los resultados
incorrectos sin error, por ejemplo una factura electrónica que el destinatario rechaza, no están
ahí: descríbalos.

- **Protección de datos:** nombres, direcciones, correos, direcciones IP, datos bancarios,
  números de pedido, contenidos de formularios, contraseñas y claves se eliminan antes de guardar
  nada, aquí y en el registro del servidor web. Funciona con patrones, así que lea el informe
  antes de enviarlo.
- Las entradas se eliminan a los 30 días, y hay un botón para vaciar el registro.
- Si la administración ya no se abre, envíe el archivo `storage/logs/errors.log`. El servidor web
  necesita permiso de escritura en esa carpeta; `bin/shoprex doctor` lo comprueba.

## Bibliotecas externas

Todas incluidas en `assets/vendor/` y `src/vendor/`, cada una con su licencia, sin compilación con
Composer/npm y sin peticiones a otros servidores: Bootstrap, Bootstrap Icons, Cropper.js,
SortableJS, SunEditor, PHPMailer, tFPDF y la fuente DejaVu.
[docs/LIBRARIES.md](docs/LIBRARIES.md) enumera versiones, licencias y fuentes, y explica cómo
actualizar cada una.

## Estructura del proyecto

Basada en un enrutador y no en un archivo físico por página; véase la sección «Architecture» de
[claude_architecture.md](claude_architecture.md) para la descripción completa (espacios de
nombres, responsabilidades de las clases y por qué `install.php` es el único archivo que no puede
pasar por `src/`).

```
install.php           Asistente de instalación (véase Instalación) - funciona por sí solo, fuera
                       de src/, con copias propias de e()/CSRF; comparte src/Services/Installer.php
config/                Configuración de base de datos y sitio; installed.php se genera, no va a git
lang/en.php, de.php, ...      Textos traducidos (añadir un idioma: colocar aquí un nuevo xx.php)
bin/shoprex            La línea de comandos - sin acceso desde la web
src/                   La aplicación orientada a objetos - sin acceso web directo (src/.htaccess);
                       solo se llega a ella por index.php
src/bootstrap.php       Configuración + cargador automático + contenedor
src/container.php       Construye el contenedor DI y registra las clases Core/Service/Payment
src/view-helpers.php    Funciones globales (e()/__()/formatPrice()/...) que usan todas las vistas
src/routes/web.php, admin.php   Tablas de rutas - una página nueva es una línea aquí
src/Core/               Router, Route, Request, Response, Renderer, ThemeManager, Container,
                       Model, Controller/AdminController, Csrf, FlashBag, Session, Auth/*
src/Models/             Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
                       MenuItem, Page, CustomerRequest (abstracta) + WithdrawalRequest/RmaTicket,
                       ContactMessage, LegalDocument, ...
src/Services/           CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
                       TranslationOverlay, CheckoutService, InvoiceGenerator,
                       SimplePdf, Mailer, ImageProcessor, GdprService, RateLimiter,
                       SettingsRepository, I18n, ...
src/Payment/            Interfaces PaymentGateway/CapturableGateway + implementaciones de
                       PayPal/CreditCard/BankTransfer/Invoice/Test
src/Controllers/Storefront/, src/Controllers/Admin/   Una clase por página/sección
src/Views/storefront/, src/Views/admin/               Un archivo de vista por página
src/Views/storefront/theme/<key>/   Plantillas de los paquetes de tema (véase Tema de la tienda)
src/Cli/                La línea de comandos: Application, Input/Output, Kernel (ejecuta peticiones
                       por los controladores normales), Commands/ (una clase por tema)
src/Support/            Clases estáticas solo de presentación (Pagination, árboles de menú, ...)
assets/                CSS/JS/imágenes; en assets/vendor/ están las bibliotecas
themes/                 Paquetes de diseño instalables - themes/default/, themes/sidebar/ y los
                       suyos; cada uno es un theme.json + style.css (las plantillas PHP están en
                       src/Views/storefront/theme/<key>/)
tests/cli.php          Prueba completa en una copia temporal con base de datos propia
tests/accessibility.php  Nombres, títulos, grupos y contraste para lectores de pantalla y teclado
tests/business.php     Pagos, países, monedas, empresas, facturas electrónicas, boletín, claves
tests/catalog.php      Búsqueda, filtros, categorías, opciones, imágenes y listas por HTTP
tests/parallel.php     Varias personas a la vez, dobles clics
tests/phpdoc.php       ¿Está descrita cada función? (no necesita base de datos)
tests/web.php          Lo mismo por HTTP: sesiones, permisos, caja, pago, todos los correos (Mailpit)
uploads/products/      Imágenes de productos (originales, recortes y copias pequeñas en thumbs/)
storage/invoices/      Facturas PDF generadas (nunca accesibles desde la web, véase Seguridad)
storage/legal_documents/   PDF de documentos legales subidos o generados
storage/rma/            Fotos adjuntas a reclamaciones
storage/downloads/      Archivos de productos digitales
storage/logs/           Lo que ha fallado, para Admin → Registro de errores
storage/incoming/       Deje aquí por FTP los archivos grandes de productos digitales
sql/schema.sql         Estructura + ajustes, páginas, menú, tipos impositivos, plantillas de correo
                       y un método de envío predeterminados
sql/seed_demo.sql      Categorías/productos/menús de demostración opcionales (casilla del instalador)
```

## Prueba de carga

Hasta 1000 visitantes simultáneos, una de cada diez visitas con pedido, en un servidor de dos
núcleos: véase [docs/LOAD_TEST.md](docs/LOAD_TEST.md) (en inglés) para las cifras, los ajustes del
servidor y los límites de la prueba.

## Notas / simplificaciones conocidas

- Se usan en todas partes protección CSRF, hash de contraseñas (`password_hash`/`password_verify`)
  y consultas preparadas, pero no se ha hecho una auditoría de seguridad completa: revise el código
  antes de llevarlo a producción, sobre todo la subida de archivos, el control de acceso a la
  administración y el bloqueo de `install.php` (se bloquea solo en cuanto existe un administrador,
  pero piense en eliminarlo tras la instalación).
- El contenido de las páginas (`Controllers\Storefront\PageController`) se muestra como **HTML de
  confianza**, sin escapar, igual que en la mayoría de los CMS (WordPress, etc.). Quien pueda editar
  páginas (superadministrador o gestor) puede introducir cualquier marcado o script en la tienda;
  considere «quién puede editar páginas» equivalente a «quién puede editar el código del sitio».
- El recorte de imágenes (`Services\ImageProcessor`) necesita la extensión `gd` de PHP; sin ella se
  pueden subir imágenes, pero el botón de recorte mostrará un error.
- «Recortar» genera una versión por imagen (que sustituye a la anterior si se recorta de nuevo). Las
  copias pequeñas de `uploads/products/thumbs/` se crean a partir de ella cuando hacen falta; la
  carpeta se puede vaciar en cualquier momento.
- Para que un pedido cuente como de prueba hay que haber **iniciado sesión** con la cuenta de
  prueba; no existe una «compra de prueba como invitado» (`is_test_account` pertenece a la cuenta).
- La fórmula del precio rebajado está repetida a propósito: una vez en SQL
  (`Services\ProductListing`, para ordenar y filtrar) y otra en PHP
  (`Services\DiscountCalculator`, para mostrarlo con `getActiveDiscount()` y para el precio
  definitivo en `Models\Cart`). Si cambia el cálculo, actualice ambas.
- **Cobertura de idiomas**: la interfaz de la tienda y de la administración y todos los correos
  están completamente traducidos (EN/DE/FR/ES/NL/PL), las páginas admiten una fila por idioma, y
  nombre, descripciones y opciones de los productos también se traducen (Admin → Productos →
  editar); véase [Idiomas](#idiomas). Lo mismo vale para los nombres y textos de las categorías.
- **Los archivos PDF** admiten todas las escrituras europeas, incluidas la griega y la cirílica,
  pero no, por ejemplo, árabe, chino ni emojis; para ello haría falta otra fuente en
  `Services\SimplePdf`.
- La eliminación según el RGPD conserva los pedidos y datos financieros (anonimizados) en lugar de
  borrarlos, y no modifica las facturas PDF ya creadas; véanse en
  [Protección de datos (RGPD)](#protección-de-datos-rgpd) los motivos y dónde cambiarlo si sus
  obligaciones son otras.
- `tests/cli.php` (línea de comandos), `tests/web.php`, `tests/catalog.php`,
  `tests/accessibility.php`, `tests/parallel.php` y `tests/business.php` (HTTP, correos con
  Mailpit) prueban la tienda de principio a fin en una copia temporal con base de datos propia;
  véase [CONTRIBUTING.md](CONTRIBUTING.md#tests). No abarcan JavaScript ni las llamadas reales a
  PayPal/Stripe.

## Colaborar

Los avisos de errores, las propuestas y los pull requests son bienvenidos; véase
[CONTRIBUTING.md](CONTRIBUTING.md) (en inglés) sobre el entorno de desarrollo, las normas de
código y cómo comunicar en privado un problema de seguridad.

¿Empieza con PHP, MySQL, JavaScript, HTML o CSS? [docs/CODE_GUIDE.md](docs/CODE_GUIDE.md) (en
inglés) sigue una página a través del código y explica las técnicas por el camino.

¿Quiere seguir desarrollando shopRex con su propio Claude?
[claude_takeover.md](claude_takeover.md) les ayuda a empezar a usted y a Claude.

## Exención de responsabilidad

Publico shopRex como particular y gratuitamente. **No doy ninguna garantía ni asumo ninguna
responsabilidad por defectos**: ni de que esté libre de errores, sea seguro o esté siempre
disponible, ni de que sirva para un fin determinado o cumpla los requisitos legales de una tienda
en línea. **Su uso es bajo su propia responsabilidad.** Pruébelo a fondo y haga copias de seguridad
antes de utilizarlo. Se aplican además las condiciones de la [licencia MIT](LICENSE).

## Licencia

[MIT](LICENSE): haga con él lo que quiera, también con fines comerciales; solo conserve el aviso de
copyright. Las [bibliotecas incluidas](docs/LIBRARIES.md) tienen sus propias licencias (MIT y LGPL),
que también permiten el uso comercial.
