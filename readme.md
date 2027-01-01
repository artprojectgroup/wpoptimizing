# WPOptimizing

Contributors: artprojectgroup

Tags: rendimiento, limpieza, base de datos, caché, optimización

Requires at least: 6.6

Tested up to: 7.2

Requires PHP: 7.4

Stable tag: 0.5.3

License: GNU General Public License v3 or later

License URI: https://www.gnu.org/licenses/gpl-3.0.html

Acelera WordPress con una caché de página, una caché de objetos y mejoras en el front-end, y limpia los restos sabiendo de qué plugin o tema es cada uno.

## Description

**WPOptimizing** mide dónde se va el tiempo, acelera el sitio (caché de página, caché de objetos, deduplicación de consultas, autoload, CSS y JavaScript, imágenes, carga y entrega) y limpia lo que sobra, sabiendo *de quién* es cada registro de la base de datos y cada archivo antes de que borres nada. Su caché de página viene apagada y sólo sirve copias a los visitantes anónimos: los usuarios con sesión, los carritos, el pago, los formularios que ponen una cookie, las búsquedas y el escritorio reciben siempre una página recién generada, y cada cambio en el contenido purga las páginas donde aparece.

La mayoría de los limpiadores borran a ciegas. WPOptimizing atribuye cada opción, metadato de entrada, usuario o término, tipo de contenido, taxonomía, shortcode, widget, tarea de cron, acción de Action Scheduler y archivo a su plugin o tema con un sistema de confianza de varios niveles, así que siempre sabes qué borras y por qué.

### Atribución y análisis

- **Detección de huérfanos con atribución** en la base de datos y en el sistema de archivos, con un nivel de confianza para cada elemento en lugar de suposiciones.
- **Analizador de código estático** que lee el código de cada plugin y tema y resuelve constantes, variables y concatenaciones, de modo que atribuye las claves incluso antes de que existan los datos.
- **Mapa en tiempo real**: un plugin obligatorio (mu-plugin) muy ligero apunta qué extensión registra cada elemento mientras se ejecuta, sin coste apreciable cuando no cambia nada.
- **Conjunto de datos compartido opcional** (hay que activarlo, es recíproco y viene apagado): sólo se intercambian nombres, tamaños y frecuencias, nunca valores ni contenido. Ver *Servicios externos* más abajo.
- **Atribución manual**: dile a WPOptimizing quién es el dueño real de un elemento cuando la atribución automática se equivoca o no existe; tu regla manda sobre cualquier fuente automática.
- **Resultados del análisis** en una sola pantalla, con filtro por estado (Por identificar, Huérfanos, Inactivos, Vacíos y En uso), cada lista completa, con buscador y paginada.
- **Interruptor de emergencia**: `define( 'WPOPT_DISABLE', true );` en `wp-config.php` detiene todo lo que se carga antes que el plugin (los drop-ins y el mu-plugin) sin FTP, sin tocar la base de datos y sin desactivarlo.

### Limpieza

- **Borra lo que atribuye el análisis**: opciones, metadatos, tablas, archivos, tareas de cron y registros vacíos huérfanos, y **desinstala restos de extensiones**, de una en una, siempre con copia previa que se puede restaurar desde la pestaña Copias de seguridad.
- **Limpieza general**: revisiones, borradores automáticos, entradas en la papelera, comentarios spam, pendientes o en la papelera, pingbacks y trackbacks, transitorios caducados (o todos), cachés de oEmbed, etiquetas sin usar, metadatos huérfanos y duplicados, registros de Action Scheduler y optimización de tablas.
- **Perfiles rápidos** (Recomendado, Seguro, Blog, WooCommerce, Membresía y Agencia) que aplican ajustes de limpieza, rendimiento y front-end con un clic, desde Ajustes o desde el asistente de bienvenida.
- **Vista previa sin borrar nada**, registros detallados e informe imprimible.
- **Copia antes de tocar nada**: los borrados de huérfanos, autoload, filas vacías, cron y medios, la limpieza general, las desinstalaciones y los cambios en .htaccess y wp-config.php hacen copia antes y se pueden restaurar desde Copias de seguridad; si la copia no se puede escribir, no se cambia nada. Los tipos de contenido y las taxonomías nunca se borran solos.

### Rendimiento

- **Caché de página** (hay que activarla; sólo en sitios simples): sirve a los visitantes anónimos una copia estática de cada página a través de `advanced-cache.php`, así que la mayoría de las visitas ni siquiera arrancan WordPress. Lleva exclusiones de seguridad fijas que no se pueden quitar (usuarios con sesión, sesiones, carritos y pago, el escritorio, REST, AJAX, feeds, búsquedas y cualquier página que ponga una cookie o pida que no se guarde) y las tuyas propias por URL, cookie, navegador, parámetro y tipo de página. Las páginas se purgan cuando cambia el contenido que muestran, se rehacen cada 1 a 12 horas (dentro de la vida de los tokens de seguridad de WordPress), se guardan comprimidas con gzip, se sirven un momento caducadas mientras una sola petición las rehace, se separan por moneda e idioma y, si quieres, por dispositivo. Incluye el botón *Purgar esta página* en la barra superior, mantiene WP-Cron en marcha en los sitios en caché y se niega a funcionar junto a otra caché de página o a una caché del alojamiento que no puede vaciar. No está disponible en redes multisitio.
- **Caché de objetos persistente** (Redis, Memcached, APCu o SQLite integrado) con analítica de aciertos; respeta las constantes WP_REDIS_* y nunca sirve datos viejos tras una caída.
- **Deduplicación de consultas**, un drop-in que junta las lecturas idénticas de una misma petición y atribuye las consultas duplicadas al plugin o tema responsable.
- **Diagnóstico de la base de datos y de Redis** que sólo enseña lo que hay que arreglar, cada cosa con el ajuste que lo arregla.
- **Gestión del autoload**: el peso de cada opción autocargada y de quién es, desactivar las pesadas y la desactivación y activación inteligentes, todo reversible.
- **Tablas**: motor, tamaño y espacio recuperable, OPTIMIZE, conversión de MyISAM a InnoDB, comprobación, reparación y optimización automáticas cada noche y aviso cuando una tabla está dañada.
- **Cron**: detecta y quita las tareas programadas huérfanas de plugins desinstalados.
- **Minificación de CSS y JavaScript** (hay que activarla), con modo de prueba y exclusiones.
- **Rendimiento del front-end** (hay que activarlo): Speculative Loading, prioridad para la imagen LCP y carga diferida con exclusiones, partes de la página que se dibujan al acercarse (`content-visibility`), indicaciones de recursos y un diagnóstico Server-Timing.
- **Fachadas de vídeos y mapas** (hay que activarlo): YouTube y Vimeo muestran la miniatura y cargan el reproductor sólo al pulsar; Google Maps, si lo eliges, espera tras un botón «Mostrar mapa».
- **Control de Heartbeat** por zona (escritorio, editor y parte pública) y recuentos de comentarios del escritorio en caché.
- **Convivencia con las cachés del alojamiento y de otros plugins**: detecta WP Rocket, LiteSpeed, SiteGround Speed Optimizer, W3 Total Cache, WP Super Cache, Kinsta, Varnish y muchas más, y las vacía después de una limpieza y cada vez que cambia el contenido (WP Engine, Kinsta, SiteGround, Cloudways, Pressable, Nginx Helper, RunCloud, GridPane y Pantheon), además de un botón *Vaciar todas las cachés*. Lo que dejó un plugin de caché antiguo (reglas en .htaccess, su advanced-cache.php, una segunda línea WP_CACHE) se limpia con copia previa.
- **Convivencia con Kheroa**: la caché de página guarda y sirve las páginas que publica sin tocar su HTML, y sólo vacía la dirección que cambia.
- **Importar desde otro plugin**: trae los ajustes de WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Speed Optimizer, Perfmatters, FlyingPress, Breeze, WP-Optimize, Powered Cache, xSpeed, Hummingbird, Autoptimize, Cache Enabler, Comet Cache, Swift Performance, SpeedyCache, Jetpack Boost, Super Page Cache, Redis Object Cache, WP Redis, SQLite Object Cache, Cachify, Fast Velocity Minify, Heartbeat Control, Disable Emojis y Lazy Load for Videos, con vista previa y deshacer en un clic; nunca copia credenciales ni enciende nada que allí estuviera apagado.
- **Purga de Cloudflare** con tu propio token de API: todo al vaciar las cachés y sólo las páginas afectadas cuando cambia el contenido.
- **Caché del navegador y compresión** mediante un bloque gestionado de .htaccess.
- **Historial**: métricas de la referencia frente a ahora con minigráficos, y puntuaciones de PageSpeed Insights y Chrome UX Report bajo demanda.
- **Medición con PageSpeed**: cada tipo de página en móvil y escritorio, en rendimiento, accesibilidad, buenas prácticas y SEO, bajo demanda o de forma automática; dice qué falla, quién lo arregla y enlaza con el ajuste, con recomendaciones de accesibilidad y los pasos para conseguir una clave gratuita de Google.

### Medios

- Archivos y miniaturas huérfanos y adjuntos que quizá no se usan, que se pueden borrar siempre con copia previa, y el recuento de imágenes duplicadas con el mismo contenido.
- **Imágenes**: reduce las subidas demasiado grandes (con el mismo sistema de WordPress, que conserva el original) y sirve en la parte pública las copias WebP o AVIF que ya tenga cada imagen, con el original como respaldo.

### Herramientas y escala

- **MainWP**: con el MainWP Child conectado, el sitio muestra su estado de WPOptimizing en el Dashboard de MainWP, que puede analizarlo y vaciar sus cachés.
- **Multisitio**: cada sitio analiza y limpia sus propios datos, y un plugin o tema que usa cualquier sitio de la red no se puede desinstalar. Pestaña **Documentación** dentro del plugin y menú en la barra superior (analizar, limpiar y vaciar).
- **Ayuda contextual** en cada pantalla, en la pestaña Ayuda nativa de WordPress: un panel por pestaña y sección de ajustes, cada uno enlazado a su apartado de la documentación, en español o en inglés.
- **Pensado para bases de datos enormes**: el análisis se ejecuta en segundo plano y por etapas, cambia a consultas aproximadas rápidas en las instalaciones muy grandes y limita el tiempo de cada consulta.

### Sistema de confianza de 7 niveles

- **Manual**: lo has dicho tú. Manda sobre cualquier fuente automática.
- **Seguro**: capturado en directo en tu sitio, por un plugin a cuyo espacio de nombres pertenece el elemento.
- **Probable**: comparación de instantáneas entre los estados activo e inactivo.
- **Posible**: leído en el propio código de la extensión, o confirmado por varios sitios en el conjunto de datos compartido.
- **Dudoso**: una sola reclamación, fuera del espacio de nombres de quien reclama. Revísalo antes de borrar.
- **Estimado**: sólo coincide un patrón de prefijo. Revísalo antes de borrar.
- **Indeterminado**: no hay atribución posible. No lo borres nunca sin revisarlo.

WPOptimizing Pro, que se vende aparte en [wpoptimizing.com](https://wpoptimizing.com), añade a la caché de página el servido sin PHP, la precarga, Brotli, la minificación del HTML, el diagnóstico de aciertos, las páginas en el borde de Cloudflare y los usuarios identificados, y además Smart Assets, el retraso de JavaScript, el CSS crítico, la optimización de imágenes, la auditoría de la biblioteca de medios, la limpieza programada, el borrado en bloque y herramientas para agencias. Este plugin funciona completo por sí solo.

### Requisitos

- WordPress 6.6 o superior
- PHP 7.4 o superior
- MySQL 5.7 o MariaDB 10.3 o superior
- Permiso de escritura en wp-content/wpoptimizing/ y wp-content/mu-plugins/

### Idiomas

Inglés y traducciones completas al español (es_ES), alemán (de_DE), francés (fr_FR), italiano (it_IT), portugués de Portugal (pt_PT), ruso (ru_RU), árabe (ar) y chino simplificado (zh_CN).

### Créditos

- [Plus Jakarta Sans](https://github.com/tokotype/PlusJakartaSans), de Tokotype: SIL Open Font License 1.1 (assets/fonts/PlusJakartaSans-OFL.txt).
- [Genericons](https://github.com/Automattic/Genericons), de Automattic: GPL-2.0 o posterior.
- [matthiasmullie/minify](https://github.com/matthiasmullie/minify) y [matthiasmullie/path-converter](https://github.com/matthiasmullie/path-converter), de Matthias Mullie: MIT.
- [SelectWoo](https://github.com/woocommerce/selectWoo), de WooCommerce, basado en Select2: MIT.

### Documentación

- En español: [artprojectgroup.es/documentacion/wpoptimizing](https://artprojectgroup.es/documentacion/wpoptimizing)
- En inglés: [artprojectgroup.com/documentation/wpoptimizing](https://artprojectgroup.com/documentation/wpoptimizing)

## Servicios externos

WPOptimizing funciona sin ninguno de ellos. Cada uno sólo se contacta cuando se usa la función que lo necesita, y siempre por HTTPS.

1. **Pasarela de atribución de WPOptimizing** (https://wpoptimizing.com), sólo si activas el intercambio de datos (*Ayudar a mejorar la precisión de la atribución*, en el asistente de bienvenida o en *Ajustes › Conjunto de datos compartido*). Viene apagado y, mientras lo esté, nunca se contacta con la pasarela.
   - Qué se envía: el dominio de tu sitio (para registrar la instalación y obtener un token propio) y los nombres de las opciones, metadatos, tablas y archivos, sus tamaños y cada cuánto aparecen, el slug del plugin o tema dueño de cada uno, y los identificadores y rutas relativas de los CSS y JS que cargan tus páginas. Nunca valores de opciones, contenido de entradas o usuarios, ni el contenido de ningún registro o archivo.
   - Cuándo: a diario y después de cada análisis (envío de esos metadatos y descarga del conjunto compartido), cuando añades una regla de atribución manual (se envía la regla), cuando usas el asistente de atribución (se envían los nombres de lo que consultas) y una vez más al desactivar el plugin.
   - Condiciones: https://wpoptimizing.com/legal-notice. Privacidad: https://wpoptimizing.com/privacy-policy
2. **API de Google PageSpeed Insights** (https://www.googleapis.com/pagespeedonline/), cuando lanzas una prueba, pruebas tu clave o activas la medición automática (entonces cada día o cada semana, como elijas).
   - Qué se envía: la URL pública de cada página medida, el dispositivo, las categorías, el idioma y, si la has puesto, tu clave de API de Google.
   - Condiciones: https://policies.google.com/terms. Privacidad: https://policies.google.com/privacy
3. **API de Chrome UX Report** (https://chromeuxreport.googleapis.com), sólo cuando pides el historial de datos reales y has puesto una clave de API de Google.
   - Qué se envía: el origen público de tu sitio y tu clave de API de Google.
   - Condiciones: https://policies.google.com/terms. Privacidad: https://policies.google.com/privacy
4. **API de Cloudflare** (https://api.cloudflare.com), sólo cuando pones un ID de zona y tu propio token en *Caché › Cloudflare*.
   - Qué se envía: el ID de zona, el token (como cabecera de autorización) y las URL que hay que purgar, o una petición para purgarlo todo al vaciar las cachés.
   - Condiciones: https://www.cloudflare.com/website-terms/. Privacidad: https://www.cloudflare.com/privacypolicy/
5. **API del directorio de plugins y temas de WordPress.org** (https://api.wordpress.org), la misma API pública que usa WordPress para mostrar y actualizar plugins y temas.
   - Qué se envía: slugs de plugins y temas. Durante un análisis, los de extensiones que ya no están instaladas pero dejaron datos, para enseñar su nombre en lugar del slug; y cuando asignas un dueño a mano, el texto que escribes, para encontrar plugins que coincidan. Nada del contenido de tu sitio.
   - Condiciones: https://wordpress.org/about/. Privacidad: https://wordpress.org/about/privacy/

## Installation

1. Descarga `wpoptimizing.zip` del [último lanzamiento](https://github.com/artprojectgroup/wpoptimizing/releases/latest) y súbelo desde *Plugins › Añadir nuevo › Subir plugin*.
2. Activa el plugin en la pantalla *Plugins*.
3. Abre WPOptimizing en el menú del escritorio; el asistente de bienvenida te ayuda a elegir un perfil y las opciones que quieras.
4. Pulsa *Analizar ahora* para el primer análisis.
5. Revisa los resultados, empezando por la lista de Huérfanos.

## Frequently Asked Questions

### ¿Es seguro borrar los elementos de confianza baja (Estimado o Indeterminado)?

No automáticamente. Estimado significa que la atribución se basa en un prefijo, e Indeterminado, que no se encontró ninguna. Sólo los elementos Manual, Seguro, Probable y Posible se ofrecen para la limpieza automática; el resto hay que revisarlo antes de borrar. Los borrados atribuidos y la limpieza general hacen antes una copia que se restaura desde la pestaña Copias de seguridad.

### ¿Guarda en caché mis páginas? ¿Choca con mi alojamiento o con mi plugin de caché?

Sólo si activas su caché de página, en *Caché › Caché de página*; viene apagada. Entonces guarda una copia de cada página sólo para los visitantes anónimos: los usuarios con sesión, las sesiones de WooCommerce y EDD, los carritos, el pago y las páginas de cuenta, el escritorio, las búsquedas y cualquier página que ponga una cookie o pida que no se guarde nunca se cachean, así que nunca se sirve un formulario o un carrito de la copia de otra persona. Las páginas se rehacen dentro de la vida de los tokens de seguridad de WordPress y se purgan cuando cambia su contenido.

No funciona junto a otra caché de página: si WP Rocket, LiteSpeed Cache, W3 Total Cache o tu alojamiento ya guardan las páginas, WPOptimizing no enciende la suya y vacía la de ellos después de cada limpieza. La caché de objetos y lo demás conviven con cualquiera de ellos.

### ¿Hará más lento un sitio muy grande?

El análisis se ejecuta en segundo plano y por etapas, así que nunca bloquea la visita de nadie ni se corta por tiempo. En bases de datos muy grandes usa consultas aproximadas rápidas, limita el tiempo de cada consulta y muestrea su instrumentación, así que el sitio en marcha está protegido.

### ¿Es compatible con WooCommerce y HPOS?

Sí. WPOptimizing declara compatibilidad con el almacenamiento de pedidos de alto rendimiento (HPOS) y con los bloques del carrito y del pago, nunca lee ni escribe directamente los pedidos y sólo borra tipos de contenido y taxonomías que ya no están registrados.

### ¿Funciona en WordPress Multisitio?

Sí. Cada sitio analiza, revisa y limpia sus propios datos por separado. La caché de página no está disponible en redes multisitio.

### ¿Dónde se guardan las copias de seguridad?

En el propio servidor, en wp-content/wpoptimizing/backups/.

### ¿Envía mis datos a algún sitio?

No, salvo que actives el conjunto de datos compartido, y aun así sólo nombres, tamaños y frecuencias, nunca valores ni contenido. En *Servicios externos* tienes cada servicio que el plugin puede contactar y cuándo.

## Changelog

### 0.5.3

- Caché de página: al encenderla o apagarla desde WP-CLI, ahora tiene efecto en la web al momento.
- Caché de página: «rest_route», la API REST de WordPress, no tiene efecto en las listas de parámetros, así que a sus peticiones nunca se responde con una página.

### 0.5.2

- Imágenes: las dimensiones máximas predeterminadas son ahora 1920 × 0 (1920 px de ancho, sin límite de alto); los ajustes ya guardados no cambian.
- Tareas programadas: una petición larga ya no borra las que otros programan mientras tanto, y el análisis depende menos de que el sitio tenga visitas.

### 0.5.1

- Caché de objetos: tras una petición cortada a medias, los datos de una entrada ya no se pueden devolver como si fueran de otra.
- Medición del autoload: una petición cortada a medias ya no deja «Commands out of sync» en el registro de errores ni guarda datos de otra opción.

### 0.5.0

- Kheroa: la caché de página guarda y sirve las páginas que publica Kheroa sin tocar su HTML; las que pinta WordPress se optimizan como siempre.
- Kheroa: al encender la caché de página se sustituye su advanced-cache.php sin preguntar, y cuando Kheroa publica una página sólo se vacía esa dirección.
- PageSpeed: en las páginas que publica Kheroa ya no se recomiendan arreglos del tema, del editor visual ni del HTML.
- Para desarrolladores: filtro `wpoptimizing_skip_optimization` y acción `wpoptimizing_page_cache_switched`.

### 0.4.0

- Base de datos: cada noche se reparan solas las tablas MyISAM y Aria dañadas y se optimizan las que tienen espacio que recuperar.
- Base de datos: aviso en el escritorio y por correo cuando hay una tabla dañada, también si ya se ha reparado.
- Base de datos: una tabla InnoDB dañada se detecta por los errores que da y deja de leerse y optimizarse, porque eso puede parar el servidor de base de datos.
- Base de datos: con APG Backup Suite 0.2.0 o posterior, las tablas InnoDB dañadas se reparan desde el propio aviso.
- Base de datos: «Comprobar y reparar» ya no comprueba las tablas InnoDB, por el mismo motivo.
- Base de datos: las tablas que han perdido su AUTO_INCREMENT se arreglan solas cuando es seguro.

### 0.3.6

- Sin cambios en esta versión del plugin: sólo el número, para ir a la par de la versión completa.

### 0.3.5

- Caché de objetos y deduplicación de consultas: ya no se apagan solas si entra una visita a mitad de una actualización del plugin.

### 0.3.4

- Caché del navegador: en Nginx ya no sale el botón para activarla, porque allí no hace nada; las reglas que ya estén en .htaccess se pueden seguir quitando.

### 0.3.3

- Detección del servidor: reconoce OpenLiteSpeed y LiteSpeed aunque el servidor se presente con otro nombre, así que ya no salen allí las líneas de Nginx.
- Caché del navegador: en OpenLiteSpeed comprueba si el servidor aplica las reglas; si no, lo dice y no las deja en .htaccess.
- Ayuda y documentación: textos corregidos en los perfiles rápidos, la limpieza general, los ajustes del núcleo y OpenLiteSpeed.

### 0.3.2

- Seguridad: en OpenLiteSpeed, las carpetas privadas del plugin se podían leer desde fuera sabiendo el nombre del archivo; ahora también están cerradas allí.
- Diagnóstico de la base de datos: la memoria que propone para InnoDB nunca supera la que tiene el servidor, y sólo se marca como importante cuando MySQL lee mucho del disco.
- Diagnóstico de la base de datos: si la mayor parte de los datos son registros, dice qué tablas son y cuánto ocupan.
- Caché del navegador en .htaccess: los archivos .txt y .md se envían como UTF-8 y los acentos de llms.txt se ven bien.

### 0.3.1

- Borrar otra copia del plugin, por ejemplo una carpeta renombrada, ya no acaba en un error crítico ni se lleva las cachés de la activa.

### 0.3.0

- Caché del navegador en .htaccess: llms.txt y llms-full.txt llevan su caducidad cuando son archivos en disco, y los sitios que ya tenían las reglas reciben las nuevas solos.
- Cloudflare: actualizar un plugin o cambiar un menú ya no vacía las imágenes, las fuentes, el CSS y el JS de Cloudflare cuando éste no guarda las páginas.
- Los filtros ya no se ven por encima de la ventana de progreso en sitios con temas como JNews.
- La ayuda de cada pantalla, la pestaña Ayuda y la pestaña Documentación explican la sección que estás viendo, y ya no la de otra.

### 0.2.4

- Redes: al desinstalar un plugin o tema con sus datos se borra también lo que dejó en todos los demás sitios, cada uno con su copia de seguridad.
- Redes: ya no se puede desinstalar un plugin o tema que usa otro sitio, y la lista dice dónde está en uso.
- Redes: los archivos, los datos de usuario y las opciones de red de una extensión que usa cualquier sitio salen como en uso.
- Redes: las opciones de red (sitemeta) se analizan, se borran, se copian y se restauran como el resto de los datos.
- Redes: «Borrar con sus datos» está también en la pantalla Plugins de la red.
- Al desinstalar con los datos se borran también los metadatos de entrada y de usuario que escribe el propio código del plugin.
- Las tareas nocturnas empiezan en un minuto distinto en cada sitio, para que las webs de un mismo servidor no arranquen todas a la vez.

### 0.2.3

- wp-config.php: desactivar otro plugin ya no deja una segunda línea WP_CACHE que hacía avisar a PHP en cada visita.

### 0.2.2

- Desinstalar plugins y temas: la página ya no se recarga si una tarea en segundo plano termina justo al confirmar, lo que los dejaba instalados sin avisar.
- Desinstalar plugins y temas: el aviso dice ahora cuáles se han desinstalado, cuáles siguen instalados y por qué.
- Importar desde otro plugin: siete más, Heartbeat Control, Fast Velocity Minify, Cachify, WP Redis, SQLite Object Cache, Disable Emojis y Lazy Load for Videos; cada uno se desactiva después de traer sus ajustes.
- Importar desde otro plugin: si están activos un plugin y su extensión de pago, se desactivan los dos.

### 0.2.1

- .htaccess: la caché de navegador ya se puede activar cuando la dirección de WordPress y la del sitio tienen dominios distintos.
- Caché de página: ya se guardan las páginas en las que Facebook for WooCommerce pone su cookie de visitante.
- Velocidad › Caché: WP_CACHE ya no aparece como no definida justo después de activar la caché de página.
- MainWP: el archivo que dejó otro plugin de caché ya no figura como caché de página activa.

### 0.2.0

- Asistente de bienvenida: una instalación nueva queda más configurada, ahora también con la caché de navegador en .htaccess y, al terminar el primer análisis, sólo las opciones esenciales en autoload.
- Limpieza: perfil nuevo «Recomendado», el que propone el asistente en los sitios que no son tienda ni membresía; el de WooCommerce quita además los metadatos duplicados, las etiquetas de entradas sin usar y los registros antiguos de plugins.
- .htaccess y wp-config.php: si un plugin de seguridad los dejó en sólo lectura, se desbloquean sólo para el cambio y quedan como estaban.
- Velocidad › Caché: el botón que sustituye el archivo de otro plugin ya no desaparece en los sitios que ocultan los avisos del escritorio.
- Caché de página: se reconoce y se puede sustituir el archivo que dejó un LiteSpeed Cache antiguo.
- Query Monitor: el asistente ocupa el lugar de su db.php, que vuelve a su sitio al desactivarlo, y se devuelve como el enlace que era.
- Cloudflare: su apartado sólo aparece en los sitios servidos a través de Cloudflare o ya conectados.
- MainWP: su apartado sólo aparece con MainWP Child activo.
- Corregido un error fatal en las páginas públicas de los sitios con Jetpack.

### 0.1.15

- Una lista de scripts y estilos dañada por un disco lleno ya no impide que el sitio contribuya a la base de conocimiento, y la lista deja de crecer con cada análisis.
- Base de conocimiento: una sincronización cortada por el servidor ya no se queda a medias si su segundo intento llega demasiado pronto.

### 0.1.14

- Listas: un borrado pedido mientras otro sigue en marcha espera su turno y empieza solo, en vez de rechazarse.
- Listas: borrar unos pocos registros ya no espera a que el servidor esté menos ocupado.
- Listas: si la respuesta del servidor se pierde, la pantalla comprueba si la tarea empezó antes de decir que no pudo iniciarse.
- Base de conocimiento: si el servidor corta la sincronización, se reanuda sola a los pocos minutos con lo que faltaba.

### 0.1.13

- Tareas en segundo plano: con una caché de objetos persistente, una tarea podía acabar como terminada sin haber procesado nada.
- Base de conocimiento: tras un disco lleno, las capas que no se pudieron guardar se vuelven a pedir en minutos, no al cabo de una hora.

### 0.1.12

- Asistente de bienvenida: ahora también deja configuradas la caché de página, la minificación de CSS y JavaScript y la carga de imágenes y vídeos al acercarse a ellos.
- Caché de página: la cookie de moneda de WooCommerce Multilingual para reservas y citas ya no deja todas las páginas fuera de la caché.
- Análisis: con el disco o la cuota del alojamiento llenos se detiene, lo dice y conserva los resultados anteriores, en vez de sustituirlos por una lista vacía.
- Base de conocimiento: el aviso cuenta las capas que ya estaban al día y dice cuándo una no se ha podido guardar por falta de espacio.
- Autoload: «Desactivar todo lo no esencial» incluye también las copias antiguas de los ajustes de temas y plugins y las opciones que nadie lee, y dice cuánto peso ha quitado y cuánto queda.
- Atribución: un plugin que no está instalado sólo se nombra como dueño si la clave lleva su nombre o el sitio guarda más registros suyos; las claves de WooCommerce, Yoast SEO, WPML o MainWP Child ya no se dan a otros.
- Listados: las extensiones que no están instaladas enseñan su nombre y no su slug nada más terminar el análisis.
- Desinstalar con sus datos: borra también los registros de lo que seguía activo en el último análisis, y la pantalla de Plugins tiene un enlace directo, «Borrar con sus datos».
- Caché de objetos: al activarla empieza siempre vacía; lo que guardaba una visita mientras tanto, o un almacén de otra vez, devolvía opciones antiguas.

### 0.1.11

- MainWP: un análisis que se quedó a medias ya no impide lanzar otro desde el panel.

### 0.1.10

- Asistente de bienvenida: se puede importar de varios plugins a la vez, por ejemplo WP Rocket, Perfmatters y Redis Object Cache; sus ajustes se combinan y un solo «Deshacer» deja los tuyos como estaban.
- Asistente de bienvenida: los plugins de los que importa ya no siguen cargándose cuando además enciende la caché de objetos, y su aviso se muestra siempre.
- Medios: un ajuste guardado con objetos que se apuntan entre sí (los avisos de WPML, por ejemplo) ya no agota la memoria ni interrumpe el análisis.
- Análisis: volver a lanzarlo tras una interrupción ya no recarga la página una y otra vez, y si se interrumpe el aviso se queda en pantalla.

### 0.1.9

- Sin cambios en esta versión del plugin: sólo el número, para ir a la par de la versión completa.

### 0.1.8

- Tareas en segundo plano: con WooCommerce, los procesos largos continúan enseguida en lugar de avanzar un paso cada 5 o 10 minutos.

### 0.1.7

- Cloudflare: cambiar las claves de seguridad de `wp-config.php` ya no deja ilegible el token guardado, y un aviso lo pide de nuevo si no se puede leer; hasta ahora el vaciado fallaba sin avisar.
- Limpieza de archivos: la carpeta `apg-claves`, con la clave de cifrado que comparten los plugins de APG, no se ofrece nunca para borrar.

### 0.1.6

- Sin cambios en esta versión del plugin: sólo el número, para ir a la par de la versión completa.

### 0.1.5

- Imágenes: el botón «Volver a analizar» está arriba, con la fecha del último análisis, también en «Imágenes más pesadas».
- Imágenes grandes: el resumen y la lista de las más pesadas dicen cuántas ya están en WebP o AVIF y no necesitan trabajo.

### 0.1.4

- Resultados del análisis: las tablas muestran su tamaño real en servidores con MySQL 8; salían con 0 B.

### 0.1.3

- Sin cambios en esta versión del plugin: sólo el número, para ir a la par de la versión completa.

### 0.1.2

- Sin cambios en esta versión del plugin: sólo el número, para ir a la par de la versión completa.

### 0.1.1

- Sin cambios en esta versión del plugin: sólo el número, para ir a la par de la versión completa.

### 0.1.0

- Primera versión.
