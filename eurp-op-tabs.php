<?php
/*
Plugin Name: Eurorutas API Integration (Optimized + YIKES Tabs)
Description: Integración optimizada de Eurorutas con WordPress/WooCommerce. Guarda Itinerario/Hoteles para el plugin YIKES Custom Product Tabs.
Version: 3.6
Author: Luis Silva (Optimized by AI)
Requires Plugins: woocommerce, [nombre-exacto-del-plugin-yikes] <--- ¡Añade el slug del plugin YIKES aquí si lo sabes!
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
        action varchar(255) NOT NULL,
        product_id mediumint(9) NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY created_at_idx (created_at)
    ) " . $wpdb->get_charset_collate() . ";";

	 $sql_circuits = "CREATE TABLE " . EURORUTAS_TABLE_CIRCUITS . " (
        circuit_id mediumint(9) NOT NULL,
        price_from decimal(10,2) NOT NULL,
        duration mediumint(9) NOT NULL,
        name varchar(255) NOT NULL,
        start_city varchar(255) NOT NULL,
        image_url varchar(512) NOT NULL,
        itinerary longtext NOT NULL,
        hotels longtext NOT NULL,
        currency varchar(10) NOT NULL,
		tipo varchar(10) NOT NULL DEFAULT 'Regular',
        last_api_update datetime NULL,
        PRIMARY KEY  (circuit_id)
    ) " . $wpdb->get_charset_collate() . ";";

    dbDelta($sql_logs);
	dbDelta($sql_circuits);
}

// 2. Clase para mostrar logs (sin cambios)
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
            'action' => 'Acción / Mensaje',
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
        $per_page = 25;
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
                // Intentar obtener la zona horaria de WP
                 try {
                     $date = new DateTime($item[$column_name], new DateTimeZone('GMT'));
                     $date->setTimezone(new DateTimeZone(wp_timezone_string()));
                     return esc_html($date->format('Y-m-d H:i:s'));
                 } catch (Exception $e) {
                     // Fallback si hay error con la zona horaria
                     return esc_html(date_i18n('Y-m-d H:i:s', strtotime($item[$column_name])));
                 }
            case 'circuit_id':
            case 'circuit_name':
            case 'action':
                return esc_html($item[$column_name]);
            case 'product_id': // Ya manejado por column_product_id
                 return $item[$column_name];
            default:
                return print_r($item, true);
        }
    }
}

// 3. Funciones de WooCommerce Auxiliares (sin cambios recientes)
function eurorutas_wc_get_category($category_name) {
    $term = term_exists($category_name, 'product_cat');
    if (!$term) {
        $term_data = wp_insert_term($category_name, 'product_cat', ['description' => 'Circuitos Eurorutas', 'slug' => sanitize_title($category_name)]);
        if (is_wp_error($term_data)) {
            error_log("EURORUTAS Error: No se pudo crear la categoría '$category_name': " . $term_data->get_error_message());
            return false;
        }
        $term = $term_data;
    }
    return is_wp_error($term) ? false : $term['term_id'];
}

function eurorutas_wc_upload_image($image_url, $product_name) {
    if (!function_exists('media_sideload_image')) {
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
    }
    if (filter_var($image_url, FILTER_VALIDATE_URL) === FALSE) {
         error_log('EURORUTAS Error: URL de imagen no válida para "' . $product_name . '": ' . $image_url);
         return new WP_Error('invalid_image_url', 'URL de imagen no válida.');
    }
     $image_id = media_sideload_image($image_url, null, 'Imagen: '. sanitize_text_field($product_name), 'id');
    if (is_wp_error($image_id)) {
        error_log('EURORUTAS Error al descargar imagen para "' . $product_name . '": '.$image_id->get_error_message() . ' URL: ' . $image_url);
        return $image_id;
    }
    return $image_id;
}

function eurorutas_build_itinerary_html($itinerary) {
    if (!is_array($itinerary) || empty($itinerary)) return '';
    if (isset($itinerary[0]['orden'])) {
        usort($itinerary, function($a, $b) { return ($a['orden'] ?? 999) <=> ($b['orden'] ?? 999); });
    }
    // Modificado para generar una lista simple, ya que el HTML complejo lo manejará YIKES
    $html = '<ol class="eurorutas-itinerary-list">';
    foreach ($itinerary as $day) {
        $title = isset($day['title']) ? esc_html($day['title']) : '';
        $description = isset($day['description']) ? wp_kses_post($day['description']) : '';
        $html .= sprintf('<li><strong>%s</strong><div class="description">%s</div></li>', $title, $description);
    }
    $html .= '</ol>';
    return $html;
}

function eurorutas_build_hotels_html($hotels) {
    if (!is_array($hotels) || empty($hotels)) return '';
    // Modificado para generar una lista simple
    $html = '<ul class="eurorutas-hotels-list">';
    foreach ($hotels as $hotel) {
        $city = isset($hotel['city']) ? esc_html($hotel['city']) : '';
        $hotelName = isset($hotel['hotelName']) ? esc_html($hotel['hotelName']) : '';
        $html .= sprintf('<li><strong>%s:</strong> %s</li>', $city, $hotelName);
    }
    $html .= '</ul>';
    return $html;
}


// *** FUNCIÓN eurorutas_wc_create_product ACTUALIZADA PARA INTEGRACIÓN YIKES ***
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
    $itinerary_data = @json_decode($circuit['itinerary'], true);
    $hotels_data = @json_decode($circuit['hotels'], true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('EURORUTAS Advertencia: Error decodificando JSON para circuito ' . $circuit['circuit_id'] . ': ' . json_last_error_msg());
        $itinerary_data = []; // Limpiar si hay error
        $hotels_data = [];
    }

    $sku = 'EURORUTAS-'.$circuit['circuit_id'];
    $product_id = wc_get_product_id_by_sku($sku);

    $product = $product_id ? wc_get_product($product_id) : new WC_Product_Simple();

    if (!$product) {
         error_log('EURORUTAS Error: No se pudo obtener/crear objeto WC_Product para SKU: ' . $sku);
         return new WP_Error('product_object_failed', 'No se pudo obtener/crear el objeto del producto.');
    }

    $currency = $circuit['currency'] ?? '€';
    // Descripción base SIN itinerario/hoteles para la descripción principal
    $descripcion_base = 'Circuito desde '.esc_html($circuit['start_city'])."\n\n";

    try {
        // Establecer propiedades básicas del producto
        $product->set_name(sanitize_text_field($circuit['name']));
        $product->set_status('publish');
        $product->set_catalog_visibility('visible');
        $product->set_description(wp_kses_post($descripcion_base)); // <-- Descripción principal corta
        $product->set_short_description(sanitize_text_field('Duración: '.$circuit['duration'].' días'));
        $product->set_regular_price(floatval($circuit['price_from']));
        $product->set_price(floatval($circuit['price_from']));
        $product->set_sku($sku);
        $product->set_manage_stock(false);
        $product->set_stock_status('instock');
        $product->set_virtual(true);
        $product->set_weight('');
        $product->set_length('');
        $product->set_width('');
        $product->set_height('');

        // Categoría
        $category_name = 'Circuitos';
        $category_id = eurorutas_wc_get_category($category_name);
        if ($category_id) {
            $product->set_category_ids([$category_id]);
        } else {
             error_log('EURORUTAS Advertencia: No se pudo obtener/crear la categoría: ' . $category_name . ' para ' . $sku);
        }

        // Imagen destacada (si no tiene ya una)
        if (!empty($circuit['image_url']) && !$product->get_image_id()) {
             $image_result = eurorutas_wc_upload_image($circuit['image_url'], $circuit['name']);
             if ($image_result && !is_wp_error($image_result)) {
                 $product->set_image_id($image_result);
             } elseif (is_wp_error($image_result)) {
                  error_log('EURORUTAS Advertencia: Error al cargar imagen para ' . $sku . ': ' . $image_result->get_error_message());
             }
        }

        // Guardar producto (primera vez o para actualizar propiedades básicas)
        $product_id_saved = $product->save();
        // Intentar obtener ID si save() devuelve 0 pero el producto existe
        $final_product_id = $product_id_saved ?: $product->get_id();

        if (!$final_product_id || $final_product_id <= 0) {
            error_log('EURORUTAS Error: Fallo al guardar/obtener ID del producto WC para SKU: ' . $sku . '. Save() devolvió: '.$product_id_saved);
            return new WP_Error('product_save_failed', 'Fallo al guardar/obtener ID del producto.');
        }

        // --- INICIO: Metadatos estándar y lógica de integración YIKES ---

        // Metadatos personalizados estándar
        update_post_meta($final_product_id, '_circuit_id', sanitize_text_field($circuit['circuit_id']));
        update_post_meta($final_product_id, '_start_city', sanitize_text_field($circuit['start_city']));
        update_post_meta($final_product_id, '_duration', intval($circuit['duration']));
        update_post_meta($final_product_id, '_currency', sanitize_text_field($currency));
        update_post_meta($final_product_id, '_price', floatval($circuit['price_from']));
        update_post_meta($final_product_id, '_last_wc_update', current_time('mysql', 1)); // GMT
        update_post_meta($final_product_id, '_tipo', sanitize_text_field($circuit['tipo'] ?? 'Regular'));

        // Calcular días
        $dias = 0;
        if (is_array($itinerary_data) && !empty($itinerary_data)) {
            $orden_values = array_column($itinerary_data, 'orden');
            $orden_values = array_filter($orden_values, 'is_numeric');
            if (!empty($orden_values)) {
                 // Asumiendo que 'orden' representa el número del día (1, 2, ...)
                 $dias = max($orden_values);
            } else {
                 // Fallback si no hay 'orden' numérico
                 $dias = count($itinerary_data);
            }
        }
        if ($dias <= 0) {
             $dias = intval($circuit['duration']);
        }
        update_post_meta($final_product_id, '_dias', $dias);

        // Generar HTML para Itinerario y Hoteles usando las funciones auxiliares
        $itinerario_html = eurorutas_build_itinerary_html($itinerary_data);
        $hoteles_html = eurorutas_build_hotels_html($hotels_data);

        // --- Lógica de Integración con YIKES Custom Tabs Plugin ---
        $meta_key_custom_tabs = 'yikes_woo_products_tabs'; // Meta key confirmado por el usuario

        // Obtener pestañas existentes guardadas por el plugin YIKES
        $tabs_existentes = get_post_meta($final_product_id, $meta_key_custom_tabs, true);
        if (!is_array($tabs_existentes)) {
            $tabs_existentes = [];
        }

        // Estructura confirmada: Array de arrays, cada sub-array tiene 'title', 'id', 'content'
        $title_key = 'title';
        $id_key = 'id';
        $content_key = 'content';

        // Filtrar pestañas antiguas de Itinerario/Hoteles para evitar duplicados
        $tabs_filtradas = array_filter($tabs_existentes, function($tab) use ($title_key) {
            // Asegurarse que el sub-array tiene la clave de título antes de accederla
            // Comparamos con los títulos exactos "Itinerario:" y "Hoteles:" con dos puntos.
            return isset($tab[$title_key]) && $tab[$title_key] !== 'Itinerario:' && $tab[$title_key] !== 'Hoteles:';
        });

        // Añadir la nueva pestaña de Itinerario si hay contenido HTML generado
        if (!empty($itinerario_html)) {
            $tabs_filtradas[] = [
                $title_key   => 'Itinerario:', // Título exacto con dos puntos
                $id_key      => 'itinerario',  // ID exacto
                $content_key => wp_kses_post($itinerario_html) // Usar wp_kses_post por seguridad
                // Si YIKES necesita otras claves (ej. 'order'), añadirlas aquí
            ];
        }

         // Añadir la nueva pestaña de Hoteles si hay contenido HTML generado
         if (!empty($hoteles_html)) {
             $tabs_filtradas[] = [
                 $title_key   => 'Hoteles:',     // Título exacto con dos puntos
                 $id_key      => 'hoteles',      // ID exacto
                 $content_key => wp_kses_post($hoteles_html) // Usar wp_kses_post por seguridad
                 // Si YIKES necesita otras claves (ej. 'order'), añadirlas aquí
             ];
         }

         // Si se necesitara un orden específico y YIKES usara una clave 'order':
         // usort($tabs_filtradas, function($a, $b) { return ($a['order'] ?? 99) <=> ($b['order'] ?? 99); });

        // Guardar el array completo y actualizado de pestañas de nuevo en el meta key de YIKES
        // update_post_meta devolverá false si el valor no cambió, true si se actualizó, o meta_id si se añadió.
        $update_result = update_post_meta($final_product_id, $meta_key_custom_tabs, $tabs_filtradas);

        // Opcional: Loguear si la actualización de pestañas YIKES tuvo éxito o no
        // if ($update_result === false) {
        //     error_log("EURORUTAS Info: Metadato YIKES tabs para $final_product_id no necesitó actualización.");
        // } elseif ($update_result) {
        //      error_log("EURORUTAS Info: Metadato YIKES tabs para $final_product_id actualizado/añadido.");
        // } else {
        //      error_log("EURORUTAS Error: Falló la actualización del metadato YIKES tabs para $final_product_id.");
        // }
        // --- Fin Lógica de Integración ---


        // Limpiar caché de producto
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($final_product_id);
        }

        // Devolver el ID del producto
        return $final_product_id;

    } catch (WC_Data_Exception $e) {
        $error_message = 'WC_Data_Exception: ' . $e->getMessage() . ' para SKU: ' . $sku . ' | Data: ' . print_r($e->getErrorData(), true);
        error_log('EURORUTAS Error: ' . $error_message);
        return new WP_Error('wc_data_exception', $e->getMessage());
    } catch (Exception $e) {
        $error_message = 'Excepción General en WC: ' . $e->getMessage() . ' para SKU: ' . $sku;
        error_log('EURORUTAS Error: ' . $error_message);
        return new WP_Error('general_wc_exception', $e->getMessage());
    }
}
// *** FIN FUNCIÓN eurorutas_wc_create_product ***


// 4. Filtros de Precio y Moneda (sin cambios)
add_filter('woocommerce_currency_symbol', 'eurorutas_custom_currency_symbol', 30, 2);
function eurorutas_custom_currency_symbol($symbol, $currency) {
    if (is_product()) {
        global $post;
        if ($post && isset($post->ID)) {
            $product = wc_get_product($post->ID);
            if ($product && method_exists($product, 'get_id')) {
                 $product_currency = get_post_meta($product->get_id(), '_currency', true);
                 if ($product_currency === '$') return '$';
                 if ($product_currency === '€') return '€';
            }
        }
    }
    return $symbol;
}

add_filter('woocommerce_get_price_html', 'eurorutas_custom_price_format', 20, 2);
function eurorutas_custom_price_format($price_html, $product) {
    if (!$product || !method_exists($product, 'get_id')) return $price_html;
    $product_currency_symbol = get_post_meta($product->get_id(), '_currency', true);
    $product_base_price = get_post_meta($product->get_id(), '_price', true);
    if (!empty($product_base_price) && in_array($product_currency_symbol, ['$', '€'])) {
         $formatted_price = wc_price($product_base_price, array('currency' => $product_currency_symbol));
         return $formatted_price;
    }
    return $price_html;
}


// 5. Funciones principales del plugin (Logging y Guardado - sin cambios recientes)
function eurorutas_log_action($circuit_id, $circuit_name, $action, $product_id = null) {
    global $wpdb;
    $circuit_name_log = mb_substr(sanitize_text_field($circuit_name), 0, 250);
    $action_log = mb_substr(sanitize_text_field($action), 0, 250);
    $wpdb->insert(EURORUTAS_TABLE_LOGS, [
        'circuit_id' => intval($circuit_id),
        'circuit_name' => $circuit_name_log,
        'action' => $action_log,
        'product_id' => $product_id ? intval($product_id) : null,
        'created_at' => current_time('mysql', 1) // GMT
    ]);
}

function eurorutas_save_to_database($data, $tipo = 'Regular') {
    global $wpdb;
    if (!isset($data['id']) || !isset($data['name'])) {
        error_log("EURORUTAS Error: Datos de circuito inválidos recibidos de la API: " . print_r($data, true));
        eurorutas_log_action(0, 'Datos Inválidos', 'Error API: Faltan ID o Nombre', null);
        return;
    }
    $circuit_id = intval($data['id']);
    $currency = '€';
    if (!empty($data['salidas']) && is_array($data['salidas'])) {
        foreach ($data['salidas'] as $salida) {
            if (isset($salida['currency']) && in_array($salida['currency'], ['$', '€'])) {
                $currency = $salida['currency'];
                break;
            }
        }
    }
    $circuit_data = [
        'circuit_id'    => $circuit_id,
        'price_from'    => (float) ($data['priceFrom'] ?? 0),
        'duration'      => (int) ($data['duration'] ?? 0),
        'name'          => sanitize_text_field($data['name'] ?? ''),
        'start_city'    => sanitize_text_field($data['startCity'] ?? ''),
        'image_url'     => esc_url_raw($data['imageURL'] ?? ''),
        'itinerary'     => wp_json_encode($data['itinerary'] ?? []),
        'hotels'        => wp_json_encode($data['hotels'] ?? []),
        'currency'      => sanitize_text_field($currency),
        'tipo'          => ($tipo === 'OnRequest') ? 'OnRequest' : 'Regular',
        'last_api_update' => current_time('mysql', 1)
    ];
    $exists = $wpdb->get_var($wpdb->prepare("SELECT circuit_id FROM " . EURORUTAS_TABLE_CIRCUITS . " WHERE circuit_id = %d", $circuit_id));

    // Insertar o Actualizar en la tabla de circuitos
    $db_error_msg = '';
    if ($exists) {
        $result_db = $wpdb->update(EURORUTAS_TABLE_CIRCUITS, $circuit_data, ['circuit_id' => $circuit_id]);
        if($result_db === false) $db_error_msg = $wpdb->last_error; // Capturar error si update falla
        $log_action_db = ($result_db !== false) ? 'Datos API Actualizados en DB' : 'Error al Actualizar Datos API en DB';
    } else {
        $result_db = $wpdb->insert(EURORUTAS_TABLE_CIRCUITS, $circuit_data);
         if($result_db === false) $db_error_msg = $wpdb->last_error; // Capturar error si insert falla
        $log_action_db = ($result_db !== false) ? 'Datos API Insertados en DB' : 'Error al Insertar Datos API en DB';
    }
     // Añadir error de DB al log si existe
    if(!empty($db_error_msg)) $log_action_db .= ' | DB Error: ' . $db_error_msg;
    eurorutas_log_action($circuit_id, $circuit_data['name'], $log_action_db);

    // Si la operación en la DB fue exitosa, intentar crear/actualizar el producto WC
    if ($result_db !== false) {
        $wc_product_result = eurorutas_wc_create_product($circuit_data); // Llamar a la función actualizada
        if (is_wp_error($wc_product_result)) {
            eurorutas_log_action($circuit_id, $circuit_data['name'], 'Error Producto WC: ' . $wc_product_result->get_error_message());
        } elseif ($wc_product_result === false) {
            eurorutas_log_action($circuit_id, $circuit_data['name'], 'Fallo Producto WC (Error Interno)');
        } elseif ($wc_product_result > 0) {
            $wc_action = $product_id ? 'Producto WC Actualizado' : 'Producto WC Creado'; // Usar product_id detectado antes
            eurorutas_log_action($circuit_id, $circuit_data['name'], $wc_action, $wc_product_result);
        } else {
             eurorutas_log_action($circuit_id, $circuit_data['name'], 'Resultado Inesperado WC');
        }
    } else {
         // Si falló la operación en la DB, loguear que se omite WC
         eurorutas_log_action($circuit_id, $circuit_data['name'], 'Operación WC omitida debido a error en DB');
    }
}


// Funciones de obtención de datos API (con timeout ajustado)
function eurorutas_get_static_info() {
    $api_url = 'https://xml.eurorutas.com/v2/tour/staticInfo?output=JSON';
    $api_key = 'Basic ZXVyb3ZpcHM6a3p3UXU9XnM4UTY3c05ZUQ==';
    $start_time = microtime(true);
    $response = wp_remote_get($api_url, ['headers' => ['Authorization' => $api_key], 'timeout' => 120]);
    if (is_wp_error($response)) { $error_message = 'Error API (Regular): '.$response->get_error_message(); eurorutas_log_action(0, 'API Fetch', $error_message); return apply_filters('eurorutas_cron_result', $error_message); }
    $response_code = wp_remote_retrieve_response_code($response); $response_body = wp_remote_retrieve_body($response);
    if ($response_code != 200) { $error_message = 'Error en API (Regular): Código '. $response_code . ' | Respuesta: ' . substr($response_body, 0, 500); eurorutas_log_action(0, 'API Fetch', $error_message); return apply_filters('eurorutas_cron_result', $error_message); }
    $data = json_decode($response_body, true);
    if (json_last_error() !== JSON_ERROR_NONE) { $error_message = 'Error decodificando JSON (Regular): ' . json_last_error_msg(); eurorutas_log_action(0, 'API Fetch', $error_message); return apply_filters('eurorutas_cron_result', $error_message); }
    if (empty($data) || !is_array($data)) { $log_message = 'No se encontraron circuitos (Regular) o formato inesperado.'; eurorutas_log_action(0, 'API Fetch', $log_message); return apply_filters('eurorutas_cron_result', $log_message); }
    $count = 0; foreach ($data as $circuit) { eurorutas_save_to_database($circuit, 'Regular'); $count++; }
    $end_time = microtime(true); $duration = round($end_time - $start_time, 2);
    $success_message = 'Actualizados '. $count .' circuitos (Regular) en ' . $duration . ' segundos.';
    eurorutas_log_action(0, 'API Fetch', $success_message); update_option('eurorutas_last_update', current_time('mysql'));
    return apply_filters('eurorutas_cron_result', $success_message);
}

function eurorutas_get_static_info_on_request() {
    $api_url = 'https://xml.eurorutas.com/v2/tour/onRequest/staticInfo?output=JSON';
    $api_key = 'Basic ZXVyb3ZpcHM6a3p3UXU9XnM4UTY3c05ZUQ==';
    $start_time = microtime(true);
    $response = wp_remote_get($api_url, ['headers' => ['Authorization' => $api_key], 'timeout' => 120]);
    if (is_wp_error($response)) { $error_message = 'Error API (OnRequest): '.$response->get_error_message(); eurorutas_log_action(0, 'API Fetch OnRequest', $error_message); return apply_filters('eurorutas_cron_result', $error_message); }
    $response_code = wp_remote_retrieve_response_code($response); $response_body = wp_remote_retrieve_body($response);
    if ($response_code != 200) { $error_message = 'Error en API (OnRequest): Código '. $response_code . ' | Respuesta: ' . substr($response_body, 0, 500); eurorutas_log_action(0, 'API Fetch OnRequest', $error_message); return apply_filters('eurorutas_cron_result', $error_message); }
    $data = json_decode($response_body, true);
    if (json_last_error() !== JSON_ERROR_NONE) { $error_message = 'Error decodificando JSON (OnRequest): ' . json_last_error_msg(); eurorutas_log_action(0, 'API Fetch OnRequest', $error_message); return apply_filters('eurorutas_cron_result', $error_message); }
    if (empty($data) || !is_array($data)) { $log_message = 'No se encontraron circuitos (OnRequest) o formato inesperado.'; eurorutas_log_action(0, 'API Fetch OnRequest', $log_message); return apply_filters('eurorutas_cron_result', $log_message); }
    $count = 0; foreach ($data as $circuit) { eurorutas_save_to_database($circuit, 'OnRequest'); $count++; }
    $end_time = microtime(true); $duration = round($end_time - $start_time, 2);
    $success_message = 'Actualizados '. $count .' circuitos (OnRequest) en ' . $duration . ' segundos.';
    eurorutas_log_action(0, 'API Fetch OnRequest', $success_message); update_option('eurorutas_last_update_on_request', current_time('mysql'));
    return apply_filters('eurorutas_cron_result', $success_message);
}


// 6. Configuración de Cronjobs (sin cambios)
register_activation_hook(__FILE__, 'eurorutas_schedule_cron_jobs');
register_deactivation_hook(__FILE__, 'eurorutas_unschedule_cron_jobs');
function eurorutas_schedule_cron_jobs() {
    if (!wp_next_scheduled('eurorutas_daily_sync')) { wp_schedule_event(strtotime('03:00:00'), 'daily', 'eurorutas_daily_sync'); }
    if (!wp_next_scheduled('eurorutas_daily_sync_on_request')) { wp_schedule_event(strtotime('04:00:00'), 'daily', 'eurorutas_daily_sync_on_request'); }
}
function eurorutas_unschedule_cron_jobs() {
    wp_clear_scheduled_hook('eurorutas_daily_sync'); wp_clear_scheduled_hook('eurorutas_daily_sync_on_request');
}
add_action('eurorutas_daily_sync', 'eurorutas_get_static_info');
add_action('eurorutas_daily_sync_on_request', 'eurorutas_get_static_info_on_request');


// 7. Gestión de resultados de cron (sin cambios)
function eurorutas_update_last_run($result) {
    if (strpos($result, 'Actualizados') !== false) {
        if (strpos($result, '(OnRequest)') !== false) { update_option('eurorutas_last_auto_update_on_request', current_time('mysql')); }
        else if (strpos($result, '(Regular)') !== false) { update_option('eurorutas_last_auto_update', current_time('mysql')); }
    } return $result;
}
add_filter('eurorutas_cron_result', 'eurorutas_update_last_run');


// 8. Función de Purga y Resincronización (sin cambios recientes)
function eurorutas_purge_and_resync() {
    global $wpdb;
    $results_log = [];
    eurorutas_log_action(0, 'Purga y Resync', 'Inicio del proceso'); $results_log[] = "Inicio Purga y Resync: " . current_time('mysql');
    $args = [ 'limit' => -1, 'status' => 'any', 'meta_query' => [['key' => '_circuit_id', 'compare' => 'EXISTS']], 'return' => 'ids' ];
    $product_ids = wc_get_products($args); $results_log[] = "Encontrados " . count($product_ids) . " productos WC para eliminar.";
    $deleted_count = 0;
    if (!empty($product_ids)) {
        foreach ($product_ids as $product_id) { if (wp_delete_post($product_id, true)) $deleted_count++; else eurorutas_log_action(0, 'Purga', 'Error al eliminar producto WC ID: ' . $product_id); }
        $results_log[] = "Eliminados " . $deleted_count . " productos WC."; eurorutas_log_action(0, 'Purga', "Eliminados $deleted_count productos WC");
    }
    $truncated_circuits = $wpdb->query("TRUNCATE TABLE " . EURORUTAS_TABLE_CIRCUITS); $truncated_logs = $wpdb->query("TRUNCATE TABLE " . EURORUTAS_TABLE_LOGS);
    $results_log[] = "Tabla Circuits vaciada: " . ($truncated_circuits !== false ? 'OK' : 'Error'); $results_log[] = "Tabla Logs vaciada: " . ($truncated_logs !== false ? 'OK' : 'Error');
    eurorutas_log_action(0, 'Purga', "Tablas Circuits y Logs vaciadas");
    $results_log[] = "Iniciando resincronización API...";
    $result_regular = eurorutas_get_static_info(); $results_log[] = "Resultado Sincro Regular: " . esc_html($result_regular);
    $result_onrequest = eurorutas_get_static_info_on_request(); $results_log[] = "Resultado Sincro OnRequest: " . esc_html($result_onrequest);
    update_option('eurorutas_last_update', current_time('mysql')); update_option('eurorutas_last_update_on_request', current_time('mysql'));
    $results_log[] = "Opciones de última actualización manual reseteadas."; $results_log[] = "Fin Purga y Resync: " . current_time('mysql');
    eurorutas_log_action(0, 'Purga y Resync', 'Proceso completado');
    return $results_log;
}


// 9. Interfaz de administración (sin cambios recientes)
function eurorutas_admin_main_page() {
    ?>
    <div class="wrap">
        <h1><span class="dashicons dashicons-admin-site-alt3" style="font-size: 1.5em; margin-right: 5px;"></span> Eurorutas Integration</h1>
         <?php
        $notice_message = ''; $notice_type = 'info';
        if (isset($_POST['eurorutas_purge_resync']) && check_admin_referer('eurorutas_purge_action', 'eurorutas_nonce')) { $results = eurorutas_purge_and_resync(); $notice_message = '<strong>Resincronización Completa:</strong><br>' . implode('<br>', array_map('esc_html', $results)); $notice_type = 'success'; }
        elseif (isset($_POST['eurorutas_update'])) { if (check_admin_referer('eurorutas_update_action', 'eurorutas_update_nonce')) { $result = eurorutas_get_static_info(); $notice_message = 'Resultado Sincronización Manual Regular: ' . esc_html($result); $notice_type = strpos($result, 'Error') === false ? 'success' : 'error'; } else { $notice_message = 'Error de seguridad (Nonce inválido).'; $notice_type = 'error'; } }
        elseif (isset($_POST['eurorutas_update_on_request'])) { if (check_admin_referer('eurorutas_update_onreq_action', 'eurorutas_update_onreq_nonce')) { $result = eurorutas_get_static_info_on_request(); $notice_message = 'Resultado Sincronización Manual OnRequest: ' . esc_html($result); $notice_type = strpos($result, 'Error') === false ? 'success' : 'error'; } else { $notice_message = 'Error de seguridad (Nonce inválido).'; $notice_type = 'error'; } }
        if (!empty($notice_message)) { echo '<div class="notice notice-' . esc_attr($notice_type) . ' is-dismissible"><p>' . wp_kses_post($notice_message) . '</p></div>'; }
        ?>
        <div id="dashboard-widgets-wrap"> <div id="dashboard-widgets" class="metabox-holder">
        	<div id="postbox-container-1" class="postbox-container"> <div class="meta-box-sortables ui-sortable">
                 <div class="postbox"> <h2 class="hndle"><span><span class="dashicons dashicons-update"></span> Sincronización Manual</span></h2> <div class="inside">
                        <p><strong>Última manual Regular:</strong> <?php echo esc_html(get_option('eurorutas_last_update', 'Nunca')); ?></p>
                        <form method="post"> <?php wp_nonce_field('eurorutas_update_action', 'eurorutas_update_nonce'); ?> <input type="hidden" name="eurorutas_update" value="1"> <?php submit_button('Sincronizar Regular Ahora', 'primary', 'submit_regular', false); ?> </form> <hr style="margin: 15px 0;">
                        <p><strong>Última manual OnRequest:</strong> <?php echo esc_html(get_option('eurorutas_last_update_on_request', 'Nunca')); ?></p>
                        <form method="post"> <?php wp_nonce_field('eurorutas_update_onreq_action', 'eurorutas_update_onreq_nonce'); ?> <input type="hidden" name="eurorutas_update_on_request" value="1"> <?php submit_button('Sincronizar OnRequest Ahora', 'secondary', 'submit_onreq', false); ?> </form> </div> </div>
                 <div class="postbox"> <h2 class="hndle"><span><span class="dashicons dashicons-calendar-alt"></span> Programación Automática (Cron)</span></h2> <div class="inside">
                         <p><strong>Última Sincro. Auto Regular:</strong> <?php echo esc_html(get_option('eurorutas_last_auto_update', 'Nunca')); ?></p> <?php $next_regular = wp_next_scheduled('eurorutas_daily_sync'); ?> <p><strong>Próxima Sincro. Regular:</strong> <?php echo $next_regular ? esc_html(get_date_from_gmt(date('Y-m-d H:i:s', $next_regular), 'Y-m-d H:i:s')) : 'No programada'; ?></p> <hr style="margin: 15px 0;">
                         <p><strong>Última Sincro. Auto OnRequest:</strong> <?php echo esc_html(get_option('eurorutas_last_auto_update_on_request', 'Nunca')); ?></p> <?php $next_onreq = wp_next_scheduled('eurorutas_daily_sync_on_request'); ?> <p><strong>Próxima Sincro. OnRequest:</strong> <?php echo $next_onreq ? esc_html(get_date_from_gmt(date('Y-m-d H:i:s', $next_onreq), 'Y-m-d H:i:s')) : 'No programada'; ?></p>
                         <p><small>Nota: Las horas mostradas son las de tu sitio WordPress (<?php echo wp_timezone_string(); ?>). La ejecución real depende del tráfico (WP-Cron).</small></p> </div> </div>
                 <div class="postbox" style="border-left: 4px solid #dc3545;"> <h2 class="hndle" style="color: #dc3545;"><span><span class="dashicons dashicons-warning"></span> Herramienta Avanzada</span></h2> <div class="inside"> <p><strong>¡CUIDADO!</strong> Esta acción borrará todos los circuitos de la base de datos local, todos los productos de WooCommerce creados por este plugin y todos los logs. Luego intentará resincronizar todo desde la API.</p> <form method="post" onsubmit="return confirm('¿Estás REALMENTE seguro?\nEsto es irreversible y borrará TODOS los circuitos y productos Eurorutas existentes.');"> <?php wp_nonce_field('eurorutas_purge_action', 'eurorutas_nonce'); ?> <input type="hidden" name="eurorutas_purge_resync" value="1"> <?php submit_button('Borrar Todo y Resincronizar', 'delete', 'submit_purge', false); ?> </form> </div> </div>
            </div> </div>
            <div id="postbox-container-2" class="postbox-container"> <div class="meta-box-sortables ui-sortable">
                <div class="postbox"> <h2 class="hndle"><span><span class="dashicons dashicons-list-view"></span> Últimos Registros de Sincronización</span></h2> <div class="inside"> <?php
                        global $wpdb; $logs = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . EURORUTAS_TABLE_LOGS . " ORDER BY created_at DESC LIMIT %d", 15), ARRAY_A);
                        if ($logs) { echo '<table class="wp-list-table widefat striped fixed" style="font-size: 12px;">'; echo '<thead><tr><th style="width:130px;">Fecha (Sitio)</th><th>Nombre</th><th>Acción/Mensaje</th><th style="width:80px;">Prod. WC</th></tr></thead>'; echo '<tbody>';
                            foreach ($logs as $log) { $row_class = (stripos($log['action'], 'error') !== false || stripos($log['action'], 'fallo') !== false) ? ' style="background-color: #fef7f7;"' : '';
                                echo '<tr' . $row_class . '>';
                                try { $log_date = new DateTime($log['created_at'], new DateTimeZone('GMT')); $log_date->setTimezone(new DateTimeZone(wp_timezone_string())); $log_date_formatted = $log_date->format('y-m-d H:i:s'); } catch (Exception $e) { $log_date_formatted = date_i18n('y-m-d H:i:s', strtotime($log['created_at'])); }
                                echo '<td>' . esc_html($log_date_formatted) . '</td>'; echo '<td>' . esc_html($log['circuit_name']) . '</td>'; echo '<td>' . esc_html($log['action']) . '</td>'; echo '<td>';
                                if (!empty($log['product_id'])) { echo '<a href="' . esc_url(get_edit_post_link($log['product_id'])) . '" target="_blank">#' . esc_html($log['product_id']) . '</a>'; } else { echo '-'; } echo '</td>'; echo '</tr>'; } echo '</tbody>'; echo '</table>';
                            echo '<p><a href="' . esc_url(admin_url('admin.php?page=eurorutas-logs')) . '">Ver todos los logs</a></p>'; } else { echo '<p>No hay registros de logs todavía.</p>'; } ?> </div> </div>
            </div> </div>
        </div> </div> </div> <style> #dashboard-widgets .postbox-container { width: 49%; margin-right: 2%; } #dashboard-widgets #postbox-container-2 { margin-right: 0; } @media screen and (max-width: 782px) { #dashboard-widgets .postbox-container { width: 100%; margin-right: 0; } } </style>
    <?php
}


// 10. Generador de reportes (Función Mejorada - sin cambios recientes)
function eurorutas_admin_reports_page() {
     ?> <div class="wrap"> <h1><span class="dashicons dashicons-chart-bar" style="font-size: 1.5em; margin-right: 5px;"></span> Reporte de Productos Eurorutas</h1> <?php if (isset($_GET['eurorutas_report_notice']) && $_GET['eurorutas_report_notice'] === 'no_products') { echo '<div class="notice notice-warning is-dismissible"><p>No se encontraron productos de Eurorutas publicados para generar el reporte.</p></div>'; } ?> <div class="card"> <p>Genera un archivo CSV (compatible con Excel) con la información de los productos de Eurorutas actualmente publicados en WooCommerce.</p> <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"> <input type="hidden" name="action" value="eurorutas_export_products"> <?php wp_nonce_field('eurorutas_export_action', 'eurorutas_export_nonce'); ?> <?php submit_button('Generar Reporte CSV', 'primary'); ?> </form> </div> </div> <?php
}
add_action('admin_post_eurorutas_export_products', 'eurorutas_handle_export_request');
function eurorutas_handle_export_request() {
    if (!isset($_POST['eurorutas_export_nonce']) || !wp_verify_nonce($_POST['eurorutas_export_nonce'], 'eurorutas_export_action')) wp_die('Error de seguridad.');
    if (!current_user_can('manage_options')) wp_die('No tienes permisos para exportar.');
    eurorutas_export_products_csv();
}
function eurorutas_export_products_csv() {
    $products = wc_get_products(['limit'=>-1,'status'=>'publish','category'=>['Circuitos'],'return'=>'objects']);
    if (empty($products)) { wp_redirect(add_query_arg('eurorutas_report_notice', 'no_products', admin_url('admin.php?page=eurorutas-reports'))); exit; }
    $filename = "reporte_eurorutas_" . date('Y-m-d_H-i') . ".csv";
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $filename . '"'); header('Pragma: no-cache'); header('Expires: 0');
    $output = fopen('php://output', 'w'); fwrite($output, "\xEF\xBB\xBF");
    $headers = ['ID Producto WC','Nombre Circuito','SKU','Precio Regular ('.get_woocommerce_currency_symbol().')','Moneda API','Precio API','Fecha Última Actualización WC','Tipo Circuito','Duración (días API)','Días Calculados (Itin.)','Ciudad Inicio','ID Circuito API'];
    fputcsv($output, $headers);
    foreach ($products as $product) {
        if (!is_a($product, 'WC_Product')) continue; $product_id = $product->get_id();
        $circuit_id_api = get_post_meta($product_id, '_circuit_id', true) ?: 'N/A'; $currency_api = get_post_meta($product_id, '_currency', true) ?: 'N/A'; $price_api = get_post_meta($product_id, '_price', true) ?: 'N/A'; $last_update_meta = get_post_meta($product_id, '_last_wc_update', true); $tipo = get_post_meta($product_id, '_tipo', true) ?: 'Regular'; $duration_api = get_post_meta($product_id, '_duration', true) ?: 'N/A'; $dias_calculados = get_post_meta($product_id, '_dias', true) ?: 'N/A'; $start_city = get_post_meta($product_id, '_start_city', true) ?: 'N/A';
        $last_update_formatted = 'N/A';
        if (!empty($last_update_meta)) { try { $date_obj = new DateTime($last_update_meta, new DateTimeZone('GMT')); $date_obj->setTimezone(new DateTimeZone(wp_timezone_string())); $last_update_formatted = $date_obj->format('d/m/Y H:i'); } catch (Exception $e) { $last_update_formatted = $product->get_date_modified() ? $product->get_date_modified()->format('d/m/Y H:i') : 'Error formato'; } }
        else { $last_update_formatted = $product->get_date_modified() ? $product->get_date_modified()->format('d/m/Y H:i') : 'N/D'; }
        $row = [$product_id,$product->get_name(),$product->get_sku(),wc_format_decimal($product->get_regular_price(), wc_get_price_decimals()),$currency_api,is_numeric($price_api) ? number_format((float)$price_api, 2, ',', '.') : $price_api,$last_update_formatted,$tipo,$duration_api,$dias_calculados,$start_city,$circuit_id_api];
        fputcsv($output, $row);
    }
    fclose($output); exit;
}


// 11. Menú de Administración (sin cambios recientes)
function eurorutas_create_admin_menu() {
    add_menu_page('Eurorutas','Eurorutas','manage_options','eurorutas-main','eurorutas_admin_main_page','dashicons-admin-site-alt3',30);
    add_submenu_page('eurorutas-main','Logs de Sincronización','Logs Detallados','manage_options','eurorutas-logs','eurorutas_admin_logs_page_display');
    add_submenu_page('eurorutas-main','Reportes Eurorutas','Reportes','manage_options','eurorutas-reports','eurorutas_admin_reports_page');
}
add_action('admin_menu', 'eurorutas_create_admin_menu');


// 12. Función para mostrar la página de Logs Detallados (sin cambios recientes)
function eurorutas_admin_logs_page_display() {
     ?> <div class="wrap"> <h1><span class="dashicons dashicons-list-view" style="font-size: 1.5em; margin-right: 5px;"></span> Logs Detallados de Sincronización Eurorutas</h1> <p>Aquí se muestran todos los registros de las acciones realizadas por el plugin durante la sincronización.</p> <?php $log_table = new Eurorutas_Log_Table(); $log_table->prepare_items(); echo '<form method="post">'; echo '<input type="hidden" name="page" value="eurorutas-logs">'; $log_table->display(); echo '</form>'; ?> </div> <?php
}


// 13. Limpieza al desactivar (sin cambios)
register_deactivation_hook(__FILE__, 'eurorutas_deactivate');
function eurorutas_deactivate() {
    eurorutas_unschedule_cron_jobs();
}

// *** ¡NO MÁS FUNCIONES RELACIONADAS CON add_filter('woocommerce_product_tabs',...) DEBERÍAN ESTAR AQUÍ! ***

?>