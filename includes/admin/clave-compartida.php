<?php
/**
 * Clave de cifrado compartida por los plugins de Art Project Group, guardada fuera de la
 * base de datos.
 *
 * EL PROBLEMA: hasta ahora la clave con la que se cifran los secretos guardados —la
 * contraseña del ERP, el token de actualización— se derivaba de las sales de
 * `wp-config.php`. Rotar esas sales es una operación legítima y frecuente —un barrido de
 * seguridad, un susto, un plugin de seguridad, un cambio por precaución— y dejaba
 * ilegible todo lo cifrado. El 19/12/2026 costó dos días de pedidos sin enviar en cuatro
 * tiendas: el secreto no se corrompe, se tira la cerradura con el secreto dentro.
 *
 * LA SOLUCIÓN: una clave propia, aleatoria, que vive en un fichero de `wp-content` y que
 * NO forma parte de las claves de seguridad de WordPress, así que rotarlas no la toca. Se
 * conserva lo único que este cifrado consigue —que la clave no viaje dentro de un volcado
 * SQL, de modo que un `.sql` olvidado en una carpeta pública sea un bloque inútil— y se
 * deja de perder el secreto en cada rotación. Contra quien ya tiene los ficheros no sirve
 * de nada, igual que antes: tendría el fichero de claves como tendría las sales.
 *
 * EL FICHERO ES COMÚN A TODOS LOS PLUGINS DE APG, a propósito. En un sitio puede haber
 * varios a la vez —artprojectgroup.es tiene tres— y un fichero por plugin multiplicaría
 * los puntos de fallo, las migraciones y las exclusiones de copia. Por eso la ruta, el
 * nombre y el formato son fijos y están documentados: cualquier plugin de la casa lee y
 * escribe el mismo fichero, cada uno con su copia de este código y su prefijo.
 *
 * FORMATO DEL FICHERO (versión 1), en `wp-content/apg-claves/claves.php`:
 *
 *     return array(
 *         'version' => 1,
 *         'actual'  => '<id de 8 hex>',
 *         'claves'  => array( '<id de 8 hex>' => '<base64 de 32 bytes>' ),
 *     );
 *
 * El identificador de cada clave son los 8 primeros caracteres hexadecimales del SHA-256
 * de la propia clave, así que dos claves distintas no pueden compartir id y el sobre
 * siempre sabe con cuál se cifró. `actual` dice con cuál se cifra lo nuevo; las demás se
 * conservan para poder seguir leyendo lo viejo si algún día hay que rotarla.
 *
 * LA REGLA QUE NO SE PUEDE ROMPER: no se cifra JAMÁS con una clave que no se haya
 * conseguido guardar en el fichero. Un secreto cifrado con una clave que sólo existió en
 * memoria es un secreto perdido.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Versión del formato del fichero de claves.
 */
if ( ! defined( 'WPOPTIMIZING_CLAVES_VERSION' ) ) {
	define( 'WPOPTIMIZING_CLAVES_VERSION', 1 );
}

/**
 * Carpeta del fichero de claves, relativa a `wp-content`. Común a todos los plugins de APG.
 */
if ( ! defined( 'WPOPTIMIZING_CLAVES_CARPETA' ) ) {
	define( 'WPOPTIMIZING_CLAVES_CARPETA', 'apg-claves' );
}

/**
 * Ruta del fichero de claves.
 *
 * En multisitio es uno para toda la red, que es lo que corresponde: `wp-content` es común
 * y los plugins de red cifran secretos de la red.
 *
 * @return string
 */
function wpoptimizing_claves_ruta() {
	return WP_CONTENT_DIR . '/' . WPOPTIMIZING_CLAVES_CARPETA . '/claves.php';
}

/**
 * Identificador de una clave: los 8 primeros hexadecimales de su SHA-256.
 *
 * @param string $clave Clave en crudo.
 * @return string
 */
function wpoptimizing_claves_id( $clave ) {
	return substr( hash( 'sha256', (string) $clave ), 0, 8 );
}

/**
 * Lee el fichero de claves.
 *
 * Un fichero a medio escribir, vacío o con otro formato se trata como inexistente y nunca
 * como una clave válida: es la diferencia entre no poder cifrar todavía y cifrar con algo
 * que no se va a poder leer luego.
 *
 * @param bool $releer Fuerza releer del disco en lugar de usar lo ya leído.
 * @return array Claves válidas, o array() si no hay fichero utilizable.
 */
function wpoptimizing_claves_lee( $releer = false ) {
	static $cache = null;

	if ( null !== $cache && ! $releer ) {
		return $cache;
	}

	$ruta = wpoptimizing_claves_ruta();

	if ( $releer ) {
		clearstatcache( true, $ruta );
	}

	if ( ! is_readable( $ruta ) ) {
		$cache = array();

		return $cache;
	}

	$datos = include $ruta;

	if ( ! is_array( $datos ) || empty( $datos['claves'] ) || ! is_array( $datos['claves'] ) ) {
		$cache = array();

		return $cache;
	}

	// Las claves viajan en base64 dentro del fichero; aquí se devuelven en crudo, que es
	// como las quiere openssl. Una entrada que no decodifique a 32 bytes se descarta en
	// lugar de romper el cifrado entero.
	$claves = array();
	foreach ( $datos['claves'] as $id => $base64 ) {
		// Una entrada que no sea texto es de un formato que este plugin no entiende —otro de la
		// casa, más nuevo—: se salta en silencio en lugar de convertirla a cadena, que llenaba el
		// registro de avisos de PHP sin arreglar nada.
		if ( ! is_string( $base64 ) ) {
			continue;
		}

		$cruda = base64_decode( $base64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Clave binaria, no ofuscación de código.

		if ( false === $cruda || 32 !== strlen( $cruda ) ) {
			continue;
		}

		$claves[ (string) $id ] = $cruda;
	}

	if ( empty( $claves ) ) {
		$cache = array();

		return $cache;
	}

	$actual = isset( $datos['actual'] ) ? (string) $datos['actual'] : '';
	if ( '' === $actual || ! isset( $claves[ $actual ] ) ) {
		// Sin `actual` utilizable se usa la primera: se puede seguir leyendo y escribiendo
		// en lugar de dejar el sitio sin cifrado por un fichero a medio editar.
		$ids    = array_keys( $claves );
		$actual = (string) $ids[0];
	}

	$cache = array(
		'actual' => $actual,
		'claves' => $claves,
	);

	return $cache;
}


/**
 * Clave con la que cifrar lo nuevo, y su identificador.
 *
 * @param bool $crear Si se puede crear el fichero cuando todavía no existe.
 * @return array array( 'id' => string, 'clave' => string ) o array() si no hay clave local.
 */
function wpoptimizing_clave_local( $crear = true ) {
	$claves = wpoptimizing_claves_lee();

	if ( empty( $claves ) && $crear && function_exists( 'wpoptimizing_claves_crea' ) ) {
		$claves = wpoptimizing_claves_crea();
	}

	if ( empty( $claves ) ) {
		return array();
	}

	return array(
		'id'    => $claves['actual'],
		'clave' => $claves['claves'][ $claves['actual'] ],
	);
}

/**
 * Clave local con un identificador concreto, para leer un sobre ya guardado.
 *
 * @param string $id Identificador que viene en el sobre.
 * @return string Clave en crudo, o '' si este sitio no la tiene.
 */
function wpoptimizing_clave_local_por_id( $id ) {
	$claves = wpoptimizing_claves_lee();

	if ( empty( $claves ) || ! isset( $claves['claves'][ (string) $id ] ) ) {
		// Puede que otro plugin haya creado el fichero después de que lo leyéramos en esta
		// misma petición.
		$claves = wpoptimizing_claves_lee( true );
	}

	return isset( $claves['claves'][ (string) $id ] ) ? $claves['claves'][ (string) $id ] : '';
}
