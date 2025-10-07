<?php
/*
Plugin Name: Eurorutas API Integration (Optimized)
Description: Integración optimizada de Eurorutas con WordPress y WooCommerce, con reportes mejorados.
Version: 3.5
Author: Luis Silva (Optimized by AI)
*/

// Asegurarse de que no se acceda directamente
defined( 'ABSPATH' ) or die( '¡Acceso no autorizado!' );

global $wpdb;
define('EURORUTAS_TABLE_LOGS', $wpdb->prefix . 'eurorutas_logs');
define('EURORUTAS_TABLE_CIRCUITS', $wpdb->prefix . 'circuits');

// 1. Creación de tablas al activar el plugin
register_activation_hook(__FILE__, 'eurorutas_create_tables');
function eurorutas_create_tables() {
    global $wpdb;
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

    // Tabla de logs
    $sql_logs = "CREATE TABLE " . EURORUTAS_TABLE_LOGS . " (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        circuit_id mediumint(9) NOT NULL,
        circuit_name varchar(255) NOT NULL,
        action varchar(255) NOT NULL, -- Aumentado tamaño para mensajes de error
        product_id mediumint(9) NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY created_at_idx (created_at) -- Añadir índice para ordenación rápida
    ) " . $wpdb->get_charset_collate() . ";";

	 $sql_circuits = "CREATE TABLE " . EURORUTAS_TABLE_CIRCUITS . " (
        circuit_id mediumint(9) NOT NULL,
        price_from decimal(10,2) NOT NULL,
        duration mediumint(9) NOT NULL,
        name varchar(255) NOT NULL,
        start_city varchar(255) NOT NULL,
        image_url varchar(512) NOT NULL,
        itinerary longtext NOT NULL, -- Cambiado a longtext por si es muy largo
        hotels longtext NOT NULL,    -- Cambiado a longtext
        currency varchar(10) NOT NULL,
		tipo varchar(10) NOT NULL DEFAULT 'Regular',
        last_api_update datetime NULL, -- Añadido para saber cuándo se actualizó desde la API
        PRIMARY KEY  (circuit_id)
    ) " . $wpdb->get_charset_collate() . ";";

    dbDelta($sql_logs);
	dbDelta($sql_circuits);
}

// 2. Clase para mostrar logs (sin cambios significativos, ya estaba bien)
if (!class_exists('WP_List_Table')) {
    require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class Eurorutas_Log_Table extends WP_List_Table {
    function __construct() {
        parent::__construct([
            'singular' => 'Log',
            'plural'   => 'Logs',
            'ajax'     => false
        ]);
    }

    function get_columns() {
        return [
            'created_at' => 'Fecha',
            'circuit_id' => 'ID Circuito',
            'circuit_name' => 'Nombre',
            'action' => 'Acción / Mensaje', // Texto cambiado
            'product_id' => 'Producto WC'
        ];
    }

    function column_product_id($item) {
        return $item['product_id'] ?
            '<a href="'.get_edit_post_link($item['product_id']).'" target="_blank">#'.$item['product_id'].'</a>' :
            'N/A';
    }

    function prepare_items() {
        global $wpdb;
        $per_page = 25; // Aumentado un poco
        $current_page = $this->get_pagenum();
        $total_items = $wpdb->get_var("SELECT COUNT(id) FROM ".EURORUTAS_TABLE_LOGS);

        $this->items = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM ".EURORUTAS_TABLE_LOGS." ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            ($current_page - 1) * $per_page),
            ARRAY_A
        );

        $this->set_pagination_args([
            'total_items' => $total_items,
            'per_page' => $per_page,
            'total_pages' => ceil($total_items / $per_page)
        ]);
    }

    function column_default($item, $column_name) {
         switch ($column_name) {
            case 'created_at':
                return esc_html(date_i18n('Y-m-d H:i:s', strtotime($item[$column_name])));
            case 'circuit_id':
            case 'circuit_name':
            case 'action':
                return esc_html($item[$column_name]);
            default:
                return print_r($item, true); // Muestra todo si hay una columna desconocida
        }
    }
}

// 3. Funciones de WooCommerce (Mejoradas)
function eurorutas_wc_get_category($category_name) {
    $term = term_exists($category_name, 'product_cat');

    if (!$term) {
        $term_data = wp_insert_term(
            $category_name,
            'product_cat',
            ['description' => 'Circuitos Eurorutas', 'slug' => sanitize_title($category_name)]
        );
         // Verificar si hubo error
        if (is_wp_error($term_data)) {
            error_log("EURORUTAS Error: No se pudo crear la categoría '$category_name': " . $term_data->get_error_message());
            return false;
        }
        $term = $term_data; // Asignar el array devuelto
    }

    return is_wp_error($term) ? false : $term['term_id'];
}

function eurorutas_wc_upload_image($image_url, $product_name) {
    // Asegurarse de que las funciones necesarias están cargadas
    if (!function_exists('media_sideload_image')) {
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
    }

    // Verificar si la URL es válida antes de intentar descargar
    if (filter_var($image_url, FILTER_VALIDATE_URL) === FALSE) {
         error_log('EURORUTAS Error: URL de imagen no válida para "' . $product_name . '": ' . $image_url);
         return new WP_Error('invalid_image_url', 'URL de imagen no válida.');
    }

     // Descargar la imagen y adjuntarla a la biblioteca multimedia
     // El cuarto parámetro 'id' devuelve el ID del adjunto o un WP_Error
     $image_id = media_sideload_image($image_url, null, 'Imagen: '. sanitize_text_field($product_name), 'id');

    // Registrar errores si ocurren
    if (is_wp_error($image_id)) {
        error_log('EURORUTAS Error al descargar imagen para "' . $product_name . '": '.$image_id->get_error_message() . ' URL: ' . $image_url);
        return $image_id; // Devolver el WP_Error
    }
    return $image_id; // Devolver el ID si tuvo éxito
}

function eurorutas_build_itinerary_html($itinerary) {
    if (!is_array($itinerary) || empty($itinerary)) return ''; // Asegurarse de que es un array

    // Ordenar por la clave 'orden' si existe
    if (isset($itinerary[0]['orden'])) {
        usort($itinerary, function($a, $b) {
            return ($a['orden'] ?? 999) <=> ($b['orden'] ?? 999); // Manejar claves faltantes
        });
    }

    $html = '<div class="eurorutas-itinerary"><h3>Itinerario Detallado</h3><ol>';

    foreach ($itinerary as $day) {
        // Asegurar que title y description existen y son strings
        $title = isset($day['title']) ? esc_html($day['title']) : 'Día sin título';
        $description = isset($day['description']) ? wp_kses_post($day['description']) : 'Sin descripción.';

        $html .= sprintf(
            '<li class="itinerary-day"><h4>%s</h4><div class="description">%s</div></li>',
            $title,
            $description
        );
    }

    $html .= '</ol></div>';
    return $html;
}

function eurorutas_build_hotels_html($hotels) {
    if (!is_array($hotels) || empty($hotels)) return ''; // Asegurarse de que es un array

    $html = '<div class="eurorutas-hotels"><h3>Hoteles Incluidos o Similares</h3><ul>'; // Título más claro

    foreach ($hotels as $hotel) {
         // Asegurar que city y hotelName existen y son strings
        $city = isset($hotel['city']) ? esc_html($hotel['city']) : 'Ciudad desconocida';
        $hotelName = isset($hotel['hotelName']) ? esc_html($hotel['hotelName']) : 'Hotel no especificado';

        $html .= sprintf(
            '<li><strong>%s:</strong> %s</li>',
            $city,
            $hotelName
        );
    }

    $html .= '</ul></div>';
    return $html;
}

// *** FUNCIÓN CLAVE MEJORADA: eurorutas_wc_create_product ***
// Modificada para devolver WP_Error en caso de fallo, o el ID del producto en caso de éxito
function eurorutas_wc_create_product($circuit) {
    // Verificar si WooCommerce está activo
    if (!class_exists('WooCommerce')) {
        error_log('EURORUTAS Error: WooCommerce no parece estar activo.');
        return new WP_Error('woocommerce_inactive', 'WooCommerce no está activo.');
    }

    // Validar datos esenciales del circuito
    if (empty($circuit['circuit_id']) || empty($circuit['name'])) {
         error_log('EURORUTAS Error: Faltan datos esenciales del circuito (ID o Nombre). ID: ' . ($circuit['circuit_id'] ?? 'N/A'));
         return new WP_Error('missing_data', 'Faltan datos esenciales del circuito.');
    }

    // Decodificar datos del itinerario y hoteles
    // Usar @ para suprimir warnings de json_decode si la entrada no es válida, pero verificar con json_last_error
    $itinerary_data = @json_decode($circuit['itinerary'], true);
    $hotels_data = @json_decode($circuit['hotels'], true);

    // Verificar errores en el JSON justo después de decodificar
    if (json_last_error() !== JSON_ERROR_NONE) {
        $error_msg = 'Error decodificando JSON para circuito ' . $circuit['circuit_id'] . ': ' . json_last_error_msg();
        error_log('EURORUTAS Advertencia: ' . $error_msg . ' - Se continuará sin itinerario/hoteles.');
        // Limpiar datos si falló la decodificación para evitar problemas posteriores
        $itinerary_data = [];
        $hotels_data = [];
    }

    $sku = 'EURORUTAS-'.$circuit['circuit_id']; // Definir SKU aquí

    // Usar la función más moderna si está disponible (WC 3.0+)
    $product_id = 0;
    if (function_exists('wc_get_product_id_by_sku')) {
        $product_id = wc_get_product_id_by_sku($sku);
    } else {
         error_log('EURORUTAS Error: La función wc_get_product_id_by_sku() no existe.');
         return new WP_Error('wc_function_missing', 'Función wc_get_product_id_by_sku() no encontrada.');
    }

    $product = $product_id ? wc_get_product($product_id) : new WC_Product_Simple();

    // Si no se pudo obtener un objeto de producto válido
    if (!$product) {
         error_log('EURORUTAS Error: No se pudo obtener/crear objeto WC_Product para SKU: ' . $sku);
         return new WP_Error('product_object_failed', 'No se pudo obtener/crear el objeto del producto.');
    }

    $currency = $circuit['currency'] ?? '€'; // Asegurar valor por defecto

    try {
        // Construir descripción completa
        $descripcion_base = 'Circuito desde '.esc_html($circuit['start_city'])."\n\n";
        $itinerario_html = eurorutas_build_itinerary_html($itinerary_data); // Ya maneja datos vacíos
        $hoteles_html = eurorutas_build_hotels_html($hotels_data);     // Ya maneja datos vacíos

        // Establecer propiedades del producto
        $product->set_name(sanitize_text_field($circuit['name']));
        $product->set_status('publish'); // Asegurar que esté publicado
        $product->set_catalog_visibility('visible'); // Asegurar visibilidad
        $product->set_description(wp_kses_post($descripcion_base . $itinerario_html . $hoteles_html));
        $product->set_short_description(sanitize_text_field('Duración: '.$circuit['duration'].' días'));

        $product->set_regular_price(floatval($circuit['price_from'])); // Asegurar float
        $product->set_price(floatval($circuit['price_from'])); // Precio activo debe ser el mismo si no hay oferta
        $product->set_sku($sku);
        $product->set_manage_stock(false); // No gestionar stock
        $product->set_stock_status('instock'); // Asegurar que esté en stock
        $product->set_virtual(true); // Marcar como virtual si no requiere envío
        $product->set_weight(''); // Vaciar peso
        $product->set_length(''); // Vaciar dimensiones
        $product->set_width('');
        $product->set_height('');

        // Categoría
        $category_name = 'Circuitos'; // Definir como variable
        $category_id = eurorutas_wc_get_category($category_name); // La función ya maneja la creación
        if ($category_id) {
            $product->set_category_ids([$category_id]);
        } else {
             error_log('EURORUTAS Advertencia: No se pudo obtener/crear la categoría: ' . $category_name . ' para ' . $sku);
             // Considerar si esto debe ser un error fatal o solo una advertencia
        }

        // Imagen destacada - SOLO si hay URL y si no tiene ya una imagen o la URL cambió
        // (Lógica de comparación de URL omitida por simplicidad, se puede añadir si es necesario)
        if (!empty($circuit['image_url'])) {
            $current_image_id = $product->get_image_id();
            if (!$current_image_id) { // Solo añadir si no tiene imagen
                $image_result = eurorutas_wc_upload_image($circuit['image_url'], $circuit['name']);
                if ($image_result && !is_wp_error($image_result)) {
                    $product->set_image_id($image_result);
                } elseif (is_wp_error($image_result)) {
                    // Loguear el error de la carga de imagen pero no detener el proceso
                     error_log('EURORUTAS Advertencia: Error al cargar imagen para ' . $sku . ': ' . $image_result->get_error_message());
                }
            }
        }

        // Guardar producto
        $product_id_saved = $product->save();

        if (!$product_id_saved || $product_id_saved <= 0) {
            // Intentar obtener el ID si save() devuelve 0 pero el producto existe
            $final_product_id = $product->get_id();
            if (!$final_product_id) {
                error_log('EURORUTAS Error: Fallo al guardar el producto WC para SKU: ' . $sku . ' ID devuelto por save(): ' . $product_id_saved);
                return new WP_Error('product_save_failed', 'Fallo al guardar el producto.');
            }
        } else {
            $final_product_id = $product_id_saved; // Usar el ID devuelto por save()
        }


        // Metadatos personalizados (usar el ID correcto)
        // Usar update_post_meta es seguro tanto para crear como actualizar
        update_post_meta($final_product_id, '_circuit_id', sanitize_text_field($circuit['circuit_id']));
        update_post_meta($final_product_id, '_start_city', sanitize_text_field($circuit['start_city']));
        update_post_meta($final_product_id, '_duration', intval($circuit['duration']));
        update_post_meta($final_product_id, '_currency', sanitize_text_field($currency)); // Ya validada o con default
        update_post_meta($final_product_id, '_price', floatval($circuit['price_from'])); // Almacenar el precio base también como meta
        update_post_meta($final_product_id, '_last_wc_update', current_time('mysql')); // Usar un meta distinto para la actualización WC
        update_post_meta($final_product_id, '_tipo', sanitize_text_field($circuit['tipo'] ?? 'Regular')); // Añadir meta para el tipo

        // Calcular días basado en el itinerario (asegurarse que $itinerary_data es array)
        $dias = 0;
        if (is_array($itinerary_data) && !empty($itinerary_data)) {
            $orden_values = array_column($itinerary_data, 'orden');
            $orden_values = array_filter($orden_values, 'is_numeric'); // Filtrar no numéricos
            if (!empty($orden_values)) {
                $dias = max($orden_values); // Asumiendo que 'orden' es el número del día (empezando en 1?) o índice (empezando en 0?)
                // Ajustar si orden empieza en 0: $dias = max($orden_values) + 1;
                // Si orden es el número del día (1, 2, 3...), max() ya da la duración
            } else {
                // Si no hay 'orden', quizás contar los elementos como fallback?
                $dias = count($itinerary_data);
            }
        }
        // Si no hay días calculados, usar la duración de la API como fallback
        if ($dias <= 0) {
             $dias = intval($circuit['duration']);
        }
        update_post_meta($final_product_id, '_dias', $dias);

        // Limpiar caché de producto
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($final_product_id);
        }

        // Devolver el ID del producto creado/actualizado
        return $final_product_id;

    } catch (WC_Data_Exception $e) {
        $error_message = 'WC_Data_Exception: ' . $e->getMessage() . ' para SKU: ' . $sku . ' | Data: ' . print_r($e->getErrorData(), true);
        error_log('EURORUTAS Error: ' . $error_message);
        return new WP_Error('wc_data_exception', $e->getMessage()); // Devolver WP_Error
    } catch (Exception $e) {
        $error_message = 'Excepción General en WC: ' . $e->getMessage() . ' para SKU: ' . $sku;
        error_log('EURORUTAS Error: ' . $error_message);
        return new WP_Error('general_wc_exception', $e->getMessage()); // Devolver WP_Error
    }
}
// *** FIN FUNCIÓN CLAVE MEJORADA ***


// 4. Filtros de Precio y Moneda (Compatibilidad)
add_filter('woocommerce_currency_symbol', 'eurorutas_custom_currency_symbol', 30, 2);
function eurorutas_custom_currency_symbol($symbol, $currency) {
    // Solo aplicar en la página del producto individual
    if (is_product()) {
        global $post;
        if (!$post || !isset($post->ID)) return $symbol;

        // Intentar obtener el producto directamente
        $product = wc_get_product($post->ID);
        if ($product && method_exists($product, 'get_id')) {
             $product_currency = get_post_meta($product->get_id(), '_currency', true);
             // Permitir solo símbolos conocidos o devolver el original de WC
             if ($product_currency === '$') return '$';
             if ($product_currency === '€') return '€';
             // Añadir más si es necesario: if ($product_currency === '£') return '£';
        }
    }
    // En el resto de lugares (carrito, checkout, etc.), usar la moneda base de la tienda
    return $symbol;
}

add_filter('woocommerce_get_price_html', 'eurorutas_custom_price_format', 20, 2); // Prioridad ajustada
function eurorutas_custom_price_format($price_html, $product) {
    // Asegurarse de que tenemos un objeto de producto válido
    if (!$product || !method_exists($product, 'get_id')) {
        return $price_html;
    }

    // Obtener la moneda específica del producto y el precio base almacenado
    $product_currency_symbol = get_post_meta($product->get_id(), '_currency', true);
    $product_base_price = get_post_meta($product->get_id(), '_price', true); // Precio guardado desde la API

    // Si tenemos un precio base y un símbolo de moneda válido para este producto
    if (!empty($product_base_price) && in_array($product_currency_symbol, ['$', '€'])) {
         // Formatear el precio usando las funciones de WC para consistencia con separadores, etc.
         // pero forzando el símbolo de la moneda del producto
         $formatted_price = wc_price($product_base_price, array('currency' => $product_currency_symbol));

         // Añadir "Desde" si aplica (opcional)
         // return 'Desde ' . $formatted_price;
         return $formatted_price;
    }

    // Si no hay moneda específica o precio base, devolver el HTML de precio estándar de WC
    return $price_html;
}


// 5. Funciones principales del plugin (Logging y Guardado Mejorados)

// Función de Log Mejorada
function eurorutas_log_action($circuit_id, $circuit_name, $action, $product_id = null) {
    global $wpdb;

    // Acortar nombres muy largos si es necesario
    $circuit_name_log = mb_substr(sanitize_text_field($circuit_name), 0, 250);
    $action_log = mb_substr(sanitize_text_field($action), 0, 250); // Acortar acción/mensaje

    $wpdb->insert(EURORUTAS_TABLE_LOGS, [
        'circuit_id' => intval($circuit_id),
        'circuit_name' => $circuit_name_log,
        'action' => $action_log,
        'product_id' => $product_id ? intval($product_id) : null, // Asegurar null si no hay ID
        'created_at' => current_time('mysql', 1) // Usar GMT
    ]);
}

// *** FUNCIÓN DE GUARDADO MEJORADA ***
function eurorutas_save_to_database($data, $tipo = 'Regular') {
    global $wpdb;

    // Validaciones iniciales de los datos de la API
    if (!isset($data['id']) || !isset($data['name'])) {
        error_log("EURORUTAS Error: Datos de circuito inválidos recibidos de la API: " . print_r($data, true));
        eurorutas_log_action(0, 'Datos Inválidos', 'Error API: Faltan ID o Nombre', null);
        return; // No continuar si faltan datos esenciales
    }

    $circuit_id = intval($data['id']);

    // Determinar moneda (buscar en salidas, default a Euro)
    $currency = '€'; // Valor por defecto
    if (!empty($data['salidas']) && is_array($data['salidas'])) {
        foreach ($data['salidas'] as $salida) {
            if (isset($salida['currency']) && in_array($salida['currency'], ['$', '€'])) { // Añadir más monedas si es necesario
                $currency = $salida['currency'];
                break; // Tomar la primera moneda válida encontrada
            }
        }
    }

    // Preparar datos para la tabla de circuitos
    $circuit_data = [
        'circuit_id'    => $circuit_id,
        'price_from'    => (float) ($data['priceFrom'] ?? 0),
        'duration'      => (int) ($data['duration'] ?? 0),
        'name'          => sanitize_text_field($data['name'] ?? ''),
        'start_city'    => sanitize_text_field($data['startCity'] ?? ''),
        'image_url'     => esc_url_raw($data['imageURL'] ?? ''),
        'itinerary'     => wp_json_encode($data['itinerary'] ?? []), // Usar wp_json_encode
        'hotels'        => wp_json_encode($data['hotels'] ?? []),    // Usar wp_json_encode
        'currency'      => sanitize_text_field($currency),
        'tipo'          => ($tipo === 'OnRequest') ? 'OnRequest' : 'Regular',
        'last_api_update' => current_time('mysql', 1) // Registrar hora GMT de actualización API
    ];

    // Verificar si el circuito ya existe en nuestra tabla
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT circuit_id FROM " . EURORUTAS_TABLE_CIRCUITS . " WHERE circuit_id = %d",
        $circuit_id
    ));

    // Insertar o Actualizar en la tabla de circuitos
    if ($exists) {
        $result_db = $wpdb->update(EURORUTAS_TABLE_CIRCUITS, $circuit_data, ['circuit_id' => $circuit_id]);
        $log_action_db = ($result_db !== false) ? 'Datos API Actualizados en DB' : 'Error al Actualizar Datos API en DB';
    } else {
        $result_db = $wpdb->insert(EURORUTAS_TABLE_CIRCUITS, $circuit_data);
        $log_action_db = ($result_db !== false) ? 'Datos API Insertados en DB' : 'Error al Insertar Datos API en DB';
    }

    // Registrar la acción sobre la tabla de circuitos (éxito o fallo)
    eurorutas_log_action($circuit_id, $circuit_data['name'], $log_action_db);

    // Si la operación en la DB fue exitosa, intentar crear/actualizar el producto WC
    if ($result_db !== false) {
        $wc_product_result = eurorutas_wc_create_product($circuit_data); // Pasar los datos ya preparados

        // Registrar resultado de la operación WC
        if (is_wp_error($wc_product_result)) {
            // Error específico devuelto por la función
            eurorutas_log_action($circuit_id, $circuit_data['name'], 'Error Producto WC: ' . $wc_product_result->get_error_message());
        } elseif ($wc_product_result === false) {
            // Error genérico durante la creación/actualización (poco probable con la nueva función)
            eurorutas_log_action($circuit_id, $circuit_data['name'], 'Fallo Producto WC (Error Interno)');
        } elseif ($wc_product_result > 0) {
            // Éxito, $wc_product_result es el ID del producto
            $wc_action = $exists ? 'Producto WC Actualizado' : 'Producto WC Creado';
            eurorutas_log_action($circuit_id, $circuit_data['name'], $wc_action, $wc_product_result);
        } else {
             // Caso inesperado (la función debería devolver ID > 0, WP_Error o false)
             eurorutas_log_action($circuit_id, $circuit_data['name'], 'Resultado Inesperado WC');
        }
    } else {
        // Si falló la operación en la DB, no intentar actualizar WC y registrarlo si no se hizo ya
         if (strpos($log_action_db, 'Error') !== false) {
             eurorutas_log_action($circuit_id, $circuit_data['name'], 'Operación WC omitida debido a error en DB');
         }
    }
}
// *** FIN FUNCIÓN DE GUARDADO MEJORADA ***


// Funciones de obtención de datos API (con timeout ajustado)
function eurorutas_get_static_info() {
    $api_url = 'https://xml.eurorutas.com/v2/tour/staticInfo?output=JSON';
    $api_key = 'Basic ZXVyb3ZpcHM6a3p3UXU9XnM4UTY3c05ZUQ=='; // Considera guardar esto en opciones de WP
    $start_time = microtime(true); // Medir tiempo

    $response = wp_remote_get($api_url, [
        'headers' => ['Authorization' => $api_key],
        'timeout' => 120 // Timeout ajustado a 120 segundos (2 minutos)
    ]);

    if (is_wp_error($response)) {
        $error_message = 'Error API (Regular): '.$response->get_error_message();
        eurorutas_log_action(0, 'API Fetch', $error_message);
        return apply_filters('eurorutas_cron_result', $error_message);
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    if ($response_code != 200) {
         $error_message = 'Error en API (Regular): Código '. $response_code . ' | Respuesta: ' . substr($response_body, 0, 500);
         eurorutas_log_action(0, 'API Fetch', $error_message);
        return apply_filters('eurorutas_cron_result', $error_message);
    }

    $data = json_decode($response_body, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        $error_message = 'Error decodificando JSON (Regular): ' . json_last_error_msg() . ' | Respuesta: ' . substr($response_body, 0, 500);
        eurorutas_log_action(0, 'API Fetch', $error_message);
        return apply_filters('eurorutas_cron_result', $error_message);
    }

    if (empty($data) || !is_array($data)) {
         $log_message = 'No se encontraron circuitos (Regular) o formato inesperado.';
         eurorutas_log_action(0, 'API Fetch', $log_message);
        return apply_filters('eurorutas_cron_result', $log_message);
    }

    $count = 0;
    foreach ($data as $circuit) {
        eurorutas_save_to_database($circuit, 'Regular');
        $count++;
        // Opcional: Pausa breve para no sobrecargar el servidor si hay miles de circuitos
        // if ($count % 50 == 0) sleep(1);
    }

    $end_time = microtime(true);
    $duration = round($end_time - $start_time, 2);
    $success_message = 'Actualizados '. $count .' circuitos (Regular) en ' . $duration . ' segundos.';
    eurorutas_log_action(0, 'API Fetch', $success_message);
    update_option('eurorutas_last_update', current_time('mysql')); // Actualizar opción local
    return apply_filters('eurorutas_cron_result', $success_message);
}

function eurorutas_get_static_info_on_request() {
    $api_url = 'https://xml.eurorutas.com/v2/tour/onRequest/staticInfo?output=JSON';
    $api_key = 'Basic ZXVyb3ZpcHM6a3p3UXU9XnM4UTY3c05ZUQ=='; // Considera guardar esto en opciones de WP
    $start_time = microtime(true); // Medir tiempo

    $response = wp_remote_get($api_url, [
        'headers' => ['Authorization' => $api_key],
        'timeout' => 120 // Timeout ajustado a 120 segundos (2 minutos)
    ]);

    if (is_wp_error($response)) {
        $error_message = 'Error API (OnRequest): '.$response->get_error_message();
         eurorutas_log_action(0, 'API Fetch OnRequest', $error_message);
        return apply_filters('eurorutas_cron_result', $error_message);
    }

     $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    if ($response_code != 200) {
         $error_message = 'Error en API (OnRequest): Código '. $response_code . ' | Respuesta: ' . substr($response_body, 0, 500);
         eurorutas_log_action(0, 'API Fetch OnRequest', $error_message);
        return apply_filters('eurorutas_cron_result', $error_message);
    }

    $data = json_decode($response_body, true);

     if (json_last_error() !== JSON_ERROR_NONE) {
        $error_message = 'Error decodificando JSON (OnRequest): ' . json_last_error_msg() . ' | Respuesta: ' . substr($response_body, 0, 500);
        eurorutas_log_action(0, 'API Fetch OnRequest', $error_message);
        return apply_filters('eurorutas_cron_result', $error_message);
    }

    if (empty($data) || !is_array($data)) {
         $log_message = 'No se encontraron circuitos (OnRequest) o formato inesperado.';
         eurorutas_log_action(0, 'API Fetch OnRequest', $log_message);
        return apply_filters('eurorutas_cron_result', $log_message);
    }

    $count = 0;
    foreach ($data as $circuit) {
        eurorutas_save_to_database($circuit, 'OnRequest');
        $count++;
         // Opcional: Pausa breve
        // if ($count % 50 == 0) sleep(1);
    }

    $end_time = microtime(true);
    $duration = round($end_time - $start_time, 2);
    $success_message = 'Actualizados '. $count .' circuitos (OnRequest) en ' . $duration . ' segundos.';
    eurorutas_log_action(0, 'API Fetch OnRequest', $success_message);
    update_option('eurorutas_last_update_on_request', current_time('mysql')); // Actualizar opción local
    return apply_filters('eurorutas_cron_result', $success_message);
}

// 5. Configuración de Cronjobs (sin cambios, pero revisar la frecuencia 'daily')
register_activation_hook(__FILE__, 'eurorutas_schedule_cron_jobs');
register_deactivation_hook(__FILE__, 'eurorutas_unschedule_cron_jobs');

function eurorutas_schedule_cron_jobs() {
    // Programar si no está ya programado
    if (!wp_next_scheduled('eurorutas_daily_sync')) {
        // Programar para ejecutarse aproximadamente a las 3 AM hora del servidor
        wp_schedule_event(strtotime('03:00:00'), 'daily', 'eurorutas_daily_sync');
    }

    if (!wp_next_scheduled('eurorutas_daily_sync_on_request')) {
        // Programar el segundo cron una hora después para evitar solapamientos
         wp_schedule_event(strtotime('04:00:00'), 'daily', 'eurorutas_daily_sync_on_request');
    }
}

function eurorutas_unschedule_cron_jobs() {
    // Limpiar ambos hooks al desactivar
    wp_clear_scheduled_hook('eurorutas_daily_sync');
    wp_clear_scheduled_hook('eurorutas_daily_sync_on_request');
}

// Añadir acciones para los hooks de cron
add_action('eurorutas_daily_sync', 'eurorutas_get_static_info');
add_action('eurorutas_daily_sync_on_request', 'eurorutas_get_static_info_on_request');

// 6. Gestión de resultados de cron (Actualizar opción con hora de ejecución)
function eurorutas_update_last_run($result) {
    // Verificar si el resultado indica éxito (contiene 'Actualizados')
    if (strpos($result, 'Actualizados') !== false) {
        // Determinar si es OnRequest o Regular basado en el mensaje
        if (strpos($result, '(OnRequest)') !== false) {
            update_option('eurorutas_last_auto_update_on_request', current_time('mysql'));
        } else if (strpos($result, '(Regular)') !== false) {
            update_option('eurorutas_last_auto_update', current_time('mysql'));
        }
    }
    // Siempre devolver el resultado para que se pueda mostrar
    return $result;
}
add_filter('eurorutas_cron_result', 'eurorutas_update_last_run');


// Función de Purga y Resincronización (con logging mejorado)
function eurorutas_purge_and_resync() {
    global $wpdb;
    $results_log = []; // Para almacenar mensajes de resultado

    eurorutas_log_action(0, 'Purga y Resync', 'Inicio del proceso');
    $results_log[] = "Inicio Purga y Resync: " . current_time('mysql');

    // 1. Obtener IDs de productos WC relacionados antes de borrar
    $args = [
        'limit' => -1,
        'status' => 'any', // Incluir borradores, etc.
        'meta_query' => [ // Buscar por meta key es más fiable que SKU si este cambia
            [
                'key' => '_circuit_id',
                'compare' => 'EXISTS',
            ],
        ],
        'return' => 'ids'
    ];
    $product_ids = wc_get_products($args);
    $results_log[] = "Encontrados " . count($product_ids) . " productos WC para eliminar.";

    // 2. Eliminar productos WC
    $deleted_count = 0;
    if (!empty($product_ids)) {
        foreach ($product_ids as $product_id) {
            $deleted = wp_delete_post($product_id, true); // true = forzar borrado permanente
            if ($deleted) {
                $deleted_count++;
            } else {
                 eurorutas_log_action(0, 'Purga', 'Error al eliminar producto WC ID: ' . $product_id);
            }
        }
        $results_log[] = "Eliminados " . $deleted_count . " productos WC.";
         eurorutas_log_action(0, 'Purga', "Eliminados $deleted_count productos WC");
    }


    // 3. Vaciar tablas custom (TRUNCATE es rápido)
    $truncated_circuits = $wpdb->query("TRUNCATE TABLE " . EURORUTAS_TABLE_CIRCUITS);
    $truncated_logs = $wpdb->query("TRUNCATE TABLE " . EURORUTAS_TABLE_LOGS); // Borrar logs también
    $results_log[] = "Tabla Circuits vaciada: " . ($truncated_circuits !== false ? 'OK' : 'Error');
    $results_log[] = "Tabla Logs vaciada: " . ($truncated_logs !== false ? 'OK' : 'Error');
    eurorutas_log_action(0, 'Purga', "Tablas Circuits y Logs vaciadas"); // Log después de borrar logs anteriores


    // 4. Resincronizar desde la API (capturar resultados)
    $results_log[] = "Iniciando resincronización API...";
    $result_regular = eurorutas_get_static_info();
    $results_log[] = "Resultado Sincro Regular: " . esc_html($result_regular);

    $result_onrequest = eurorutas_get_static_info_on_request();
    $results_log[] = "Resultado Sincro OnRequest: " . esc_html($result_onrequest);


    // 5. Actualizar opciones (redundante si las funciones de sync ya lo hacen, pero seguro)
    update_option('eurorutas_last_update', current_time('mysql'));
    update_option('eurorutas_last_update_on_request', current_time('mysql'));
    $results_log[] = "Opciones de última actualización manual reseteadas.";
    $results_log[] = "Fin Purga y Resync: " . current_time('mysql');
    eurorutas_log_action(0, 'Purga y Resync', 'Proceso completado');

    // Devolver el log de resultados como un array de strings
    return $results_log;
}


// 7. Interfaz de administración (con Logs Recientes añadidos)
function eurorutas_admin_main_page() {
    ?>
    <div class="wrap">
        <h1><span class="dashicons dashicons-admin-site-alt3" style="font-size: 1.5em; margin-right: 5px;"></span> Eurorutas Integration</h1>

         <?php
        // Manejar acciones POST primero para mostrar resultados actualizados
        $notice_message = '';
        $notice_type = 'info'; // Puede ser 'success', 'warning', 'error'

        if (isset($_POST['eurorutas_purge_resync']) && check_admin_referer('eurorutas_purge_action', 'eurorutas_nonce')) {
            $results = eurorutas_purge_and_resync();
            $notice_message = '<strong>Resincronización Completa:</strong><br>' . implode('<br>', array_map('esc_html', $results));
            $notice_type = 'success';
        } elseif (isset($_POST['eurorutas_update'])) {
             if (check_admin_referer('eurorutas_update_action', 'eurorutas_update_nonce')) { // Añadir nonce
                $result = eurorutas_get_static_info();
                $notice_message = 'Resultado Sincronización Manual Regular: ' . esc_html($result);
                $notice_type = strpos($result, 'Error') === false ? 'success' : 'error';
             } else {
                 $notice_message = 'Error de seguridad (Nonce inválido).';
                 $notice_type = 'error';
             }
        } elseif (isset($_POST['eurorutas_update_on_request'])) {
             if (check_admin_referer('eurorutas_update_onreq_action', 'eurorutas_update_onreq_nonce')) { // Añadir nonce
                $result = eurorutas_get_static_info_on_request();
                $notice_message = 'Resultado Sincronización Manual OnRequest: ' . esc_html($result);
                $notice_type = strpos($result, 'Error') === false ? 'success' : 'error';
             } else {
                 $notice_message = 'Error de seguridad (Nonce inválido).';
                 $notice_type = 'error';
             }
        }

        // Mostrar aviso si hay mensaje
        if (!empty($notice_message)) {
            echo '<div class="notice notice-' . esc_attr($notice_type) . ' is-dismissible"><p>' . wp_kses_post($notice_message) . '</p></div>';
        }
        ?>

        <div id="dashboard-widgets-wrap">
        <div id="dashboard-widgets" class="metabox-holder">
        	<div id="postbox-container-1" class="postbox-container">
         	<div class="meta-box-sortables ui-sortable">

                 <div class="postbox">
                    <h2 class="hndle"><span><span class="dashicons dashicons-update"></span> Sincronización Manual</span></h2>
                    <div class="inside">
                        <p><strong>Última manual Regular:</strong> <?php echo esc_html(get_option('eurorutas_last_update', 'Nunca')); ?></p>
                        <form method="post">
                            <?php wp_nonce_field('eurorutas_update_action', 'eurorutas_update_nonce'); // Nonce añadido ?>
                            <input type="hidden" name="eurorutas_update" value="1">
                            <?php submit_button('Sincronizar Regular Ahora', 'primary', 'submit_regular', false); ?>
                        </form>
                        <hr style="margin: 15px 0;">
                        <p><strong>Última manual OnRequest:</strong> <?php echo esc_html(get_option('eurorutas_last_update_on_request', 'Nunca')); ?></p>
                        <form method="post">
                             <?php wp_nonce_field('eurorutas_update_onreq_action', 'eurorutas_update_onreq_nonce'); // Nonce añadido ?>
                            <input type="hidden" name="eurorutas_update_on_request" value="1">
                            <?php submit_button('Sincronizar OnRequest Ahora', 'secondary', 'submit_onreq', false); ?>
                        </form>
                    </div>
                 </div>

                 <div class="postbox">
                     <h2 class="hndle"><span><span class="dashicons dashicons-calendar-alt"></span> Programación Automática (Cron)</span></h2>
                     <div class="inside">
                         <p><strong>Última Sincro. Auto Regular:</strong> <?php echo esc_html(get_option('eurorutas_last_auto_update', 'Nunca')); ?></p>
                         <?php $next_regular = wp_next_scheduled('eurorutas_daily_sync'); ?>
                         <p><strong>Próxima Sincro. Regular:</strong> <?php echo $next_regular ? esc_html(date_i18n('Y-m-d H:i:s', $next_regular)) : 'No programada'; ?></p>
                         <hr style="margin: 15px 0;">
                         <p><strong>Última Sincro. Auto OnRequest:</strong> <?php echo esc_html(get_option('eurorutas_last_auto_update_on_request', 'Nunca')); ?></p>
                         <?php $next_onreq = wp_next_scheduled('eurorutas_daily_sync_on_request'); ?>
                         <p><strong>Próxima Sincro. OnRequest:</strong> <?php echo $next_onreq ? esc_html(date_i18n('Y-m-d H:i:s', $next_onreq)) : 'No programada'; ?></p>
                         <p><small>Nota: Las horas son GMT. La ejecución real depende del tráfico del sitio (WP-Cron).</small></p>
                     </div>
                 </div>

                <div class="postbox" style="border-left: 4px solid #dc3545;">
                    <h2 class="hndle" style="color: #dc3545;"><span><span class="dashicons dashicons-warning"></span> Herramienta Avanzada</span></h2>
                     <div class="inside">
                        <p><strong>¡CUIDADO!</strong> Esta acción borrará todos los circuitos de la base de datos local, todos los productos de WooCommerce creados por este plugin y todos los logs. Luego intentará resincronizar todo desde la API.</p>
                        <form method="post" onsubmit="return confirm('¿Estás REALMENTE seguro?\nEsto es irreversible y borrará TODOS los circuitos y productos Eurorutas existentes.');">
                            <?php wp_nonce_field('eurorutas_purge_action', 'eurorutas_nonce'); ?>
                            <input type="hidden" name="eurorutas_purge_resync" value="1">
                            <?php submit_button('Borrar Todo y Resincronizar', 'delete', 'submit_purge', false); ?>
                        </form>
                    </div>
                 </div>

            </div>
            </div>

            <div id="postbox-container-2" class="postbox-container">
        	<div class="meta-box-sortables ui-sortable">

                <div class="postbox">
                    <h2 class="hndle"><span><span class="dashicons dashicons-list-view"></span> Últimos Registros de Sincronización</span></h2>
                    <div class="inside">
                        <?php
                        global $wpdb;
                        $logs = $wpdb->get_results(
                            $wpdb->prepare(
                                "SELECT * FROM " . EURORUTAS_TABLE_LOGS . " ORDER BY created_at DESC LIMIT %d",
                                15 // Mostrar los últimos 15 registros
                            ),
                            ARRAY_A
                        );

                        if ($logs) {
                            echo '<table class="wp-list-table widefat striped fixed" style="font-size: 12px;">';
                            echo '<thead><tr><th style="width:130px;">Fecha (GMT)</th><th>Nombre</th><th>Acción/Mensaje</th><th style="width:80px;">Prod. WC</th></tr></thead>';
                            echo '<tbody>';
                            foreach ($logs as $log) {
                                $row_class = '';
                                if (stripos($log['action'], 'error') !== false || stripos($log['action'], 'fallo') !== false) {
                                    $row_class = ' style="background-color: #fef7f7;"'; // Resaltar errores
                                }
                                echo '<tr' . $row_class . '>';
                                echo '<td>' . esc_html(date_i18n('y-m-d H:i:s', strtotime($log['created_at']))) . '</td>';
                                // echo '<td>' . esc_html($log['circuit_id']) . '</td>'; // Omitido ID para ahorrar espacio
                                echo '<td>' . esc_html($log['circuit_name']) . '</td>';
                                echo '<td>' . esc_html($log['action']) . '</td>';
                                echo '<td>';
                                if (!empty($log['product_id'])) {
                                    echo '<a href="' . esc_url(get_edit_post_link($log['product_id'])) . '" target="_blank">#' . esc_html($log['product_id']) . '</a>';
                                } else {
                                    echo '-';
                                }
                                echo '</td>';
                                echo '</tr>';
                            }
                            echo '</tbody>';
                            echo '</table>';
                            echo '<p><a href="' . esc_url(admin_url('admin.php?page=eurorutas-logs')) . '">Ver todos los logs</a></p>'; // Enlace a la página completa de logs
                        } else {
                            echo '<p>No hay registros de logs todavía.</p>';
                        }
                        ?>
                    </div>
                </div>

            </div>
            </div>

        </div>
        </div>
    </div>
    <style>
        #dashboard-widgets .postbox-container { width: 49%; margin-right: 2%; }
        #dashboard-widgets #postbox-container-2 { margin-right: 0; }
        @media screen and (max-width: 782px) {
            #dashboard-widgets .postbox-container { width: 100%; margin-right: 0; }
        }
    </style>
    <?php
}

// 8. Generador de reportes (Función Mejorada)
function eurorutas_admin_reports_page() {
     ?>
    <div class="wrap">
        <h1><span class="dashicons dashicons-chart-bar" style="font-size: 1.5em; margin-right: 5px;"></span> Reporte de Productos Eurorutas</h1>
         <?php
         // Mostrar aviso si no se generó reporte por falta de productos
         if (isset($_GET['eurorutas_report_notice']) && $_GET['eurorutas_report_notice'] === 'no_products') {
             echo '<div class="notice notice-warning is-dismissible"><p>No se encontraron productos de Eurorutas publicados para generar el reporte.</p></div>';
         }
         ?>
        <div class="card">
            <p>Genera un archivo CSV (compatible con Excel) con la información de los productos de Eurorutas actualmente publicados en WooCommerce.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="eurorutas_export_products">
                <?php wp_nonce_field('eurorutas_export_action', 'eurorutas_export_nonce'); // Añadir Nonce ?>
                <?php submit_button('Generar Reporte CSV', 'primary'); ?>
            </form>
        </div>
    </div>
    <?php
}

// Hook para la acción del formulario de exportación
add_action('admin_post_eurorutas_export_products', 'eurorutas_handle_export_request');

function eurorutas_handle_export_request() {
    // Verificar Nonce y permisos
    if (!isset($_POST['eurorutas_export_nonce']) || !wp_verify_nonce($_POST['eurorutas_export_nonce'], 'eurorutas_export_action')) {
        wp_die('Error de seguridad.');
    }
    if (!current_user_can('manage_options')) {
        wp_die('No tienes permisos para exportar.');
    }

    // Llamar a la función de exportación
    eurorutas_export_products_csv();
}


// *** FUNCIÓN DE EXPORTACIÓN CSV MEJORADA ***
function eurorutas_export_products_csv() {

    // Obtener productos de la categoría 'Circuitos' publicados
    $products = wc_get_products([
        'limit'    => -1,
        'status'   => 'publish',
        'category' => ['Circuitos'], // Asegúrate que este es el nombre exacto o slug de tu categoría
        'return'   => 'objects',
    ]);

    // Si no hay productos, redirigir con aviso (opcional, mejor que morir)
    if (empty($products)) {
        $redirect_url = add_query_arg('eurorutas_report_notice', 'no_products', admin_url('admin.php?page=eurorutas-reports'));
        wp_redirect($redirect_url);
        exit;
    }

    $filename = "reporte_eurorutas_" . date('Y-m-d_H-i') . ".csv";

    // Headers para forzar descarga y definir tipo CSV con UTF-8
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // Abrir flujo de salida PHP
    $output = fopen('php://output', 'w');

    // Escribir BOM UTF-8 (Byte Order Mark) para compatibilidad con Excel
    fwrite($output, "\xEF\xBB\xBF");

    // Definir encabezados del CSV (ajustados y añadidos)
    $headers = [
        'ID Producto WC',
        'Nombre Circuito',
        'SKU',
        'Precio Regular (' . get_woocommerce_currency_symbol() . ')', // Indicar moneda base WC
        'Moneda API', // Moneda original de la API
        'Precio API', // Precio original de la API
        'Fecha Última Actualización WC',
        'Tipo Circuito',
        'Duración (días API)',
        'Días Calculados (Itin.)',
        'Ciudad Inicio',
        'ID Circuito API'
    ];

    // Escribir encabezados al CSV (usar coma como delimitador estándar)
    fputcsv($output, $headers);

    // Iterar sobre los productos y escribir filas
    foreach ($products as $product) {
        if (!is_a($product, 'WC_Product')) continue;

        $product_id = $product->get_id();

        // Obtener metadatos con valores por defecto
        $circuit_id_api = get_post_meta($product_id, '_circuit_id', true) ?: 'N/A';
        $currency_api = get_post_meta($product_id, '_currency', true) ?: 'N/A';
        $price_api = get_post_meta($product_id, '_price', true) ?: 'N/A';
        $last_update_meta = get_post_meta($product_id, '_last_wc_update', true); // Fecha de nuestra actualización
        $tipo = get_post_meta($product_id, '_tipo', true) ?: 'Regular';
        $duration_api = get_post_meta($product_id, '_duration', true) ?: 'N/A';
        $dias_calculados = get_post_meta($product_id, '_dias', true) ?: 'N/A';
        $start_city = get_post_meta($product_id, '_start_city', true) ?: 'N/A';

        // Formatear fecha de actualización (GMT)
        $last_update_formatted = 'N/A';
        if (!empty($last_update_meta)) {
            try {
                // Asumir que se guarda en formato 'Y-m-d H:i:s' (mysql GMT)
                $date_obj = new DateTime($last_update_meta, new DateTimeZone('GMT'));
                 // Mostrar en formato local del sitio para el reporte
                $date_obj->setTimezone(new DateTimeZone(wp_timezone_string()));
                $last_update_formatted = $date_obj->format('d/m/Y H:i');
            } catch (Exception $e) {
                 $last_update_formatted = 'Error formato fecha';
            }
        } else {
             // Fallback si el meta no existe (poco probable ahora)
             $last_update_formatted = $product->get_date_modified() ? $product->get_date_modified()->date('d/m/Y H:i') : 'N/D';
        }

        // Construir la fila de datos para el CSV
        $row = [
            $product_id,
            $product->get_name(), // WC maneja UTF-8
            $product->get_sku(),
            wc_format_decimal($product->get_regular_price(), wc_get_price_decimals()), // Precio WC formateado
            $currency_api,
            is_numeric($price_api) ? number_format((float)$price_api, 2, ',', '.') : $price_api, // Formatear precio API
            $last_update_formatted,
            $tipo,
            $duration_api,
            $dias_calculados,
            $start_city,
            $circuit_id_api
        ];

        // Escribir fila al CSV
        fputcsv($output, $row); // Usar coma como delimitador
    }

    // Cerrar el flujo
    fclose($output);
    exit; // Terminar script después de generar el archivo
}
// *** FIN FUNCIÓN DE EXPORTACIÓN CSV MEJORADA ***


// 9. Menú de Administración
function eurorutas_create_admin_menu() {
    add_menu_page(
        'Eurorutas', // Título de la página
        'Eurorutas', // Título del menú
        'manage_options', // Capacidad requerida
        'eurorutas-main', // Slug del menú (cambiado para claridad)
        'eurorutas_admin_main_page', // Función de la página principal
        'dashicons-admin-site-alt3', // Icono
        30 // Posición
    );

    // Submenú para Logs detallados
    add_submenu_page(
        'eurorutas-main', // Slug del menú padre
        'Logs de Sincronización', // Título de la página
        'Logs Detallados', // Título del submenú
        'manage_options', // Capacidad
        'eurorutas-logs', // Slug del submenú
        'eurorutas_admin_logs_page_display' // Función para mostrar la tabla de logs
    );

    // Submenú para Reportes
    add_submenu_page(
        'eurorutas-main', // Slug del menú padre
        'Reportes Eurorutas', // Título de la página
        'Reportes', // Título del submenú
        'manage_options', // Capacidad
        'eurorutas-reports', // Slug del submenú
        'eurorutas_admin_reports_page' // Función de la página de reportes
    );
}
add_action('admin_menu', 'eurorutas_create_admin_menu');


// Función para mostrar la página de Logs Detallados usando WP_List_Table
function eurorutas_admin_logs_page_display() {
     ?>
    <div class="wrap">
        <h1><span class="dashicons dashicons-list-view" style="font-size: 1.5em; margin-right: 5px;"></span> Logs Detallados de Sincronización Eurorutas</h1>
        <p>Aquí se muestran todos los registros de las acciones realizadas por el plugin durante la sincronización.</p>
        <?php
        $log_table = new Eurorutas_Log_Table();
        $log_table->prepare_items();
        // Formulario necesario para acciones masivas si se implementaran
        echo '<form method="post">';
        // Input oculto necesario para WP_List_Table
        echo '<input type="hidden" name="page" value="eurorutas-logs">';
        $log_table->display();
        echo '</form>';
        ?>
    </div>
    <?php
}

// Limpieza al desactivar (Opcional pero recomendado)
register_deactivation_hook(__FILE__, 'eurorutas_deactivate');
function eurorutas_deactivate() {
    // Limpiar los cron jobs programados
    eurorutas_unschedule_cron_jobs();
    // Podrías añadir aquí limpieza de opciones si es necesario
    // delete_option('eurorutas_last_update');
    // etc.
}

?>