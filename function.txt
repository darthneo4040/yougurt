<?php
/**
 * Theme functions and definitions
 *
 * @package HelloElementor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'HELLO_ELEMENTOR_VERSION', '3.1.1' );

if ( ! isset( $content_width ) ) {
	$content_width = 800; // Pixels.
}

if ( ! function_exists( 'hello_elementor_setup' ) ) {
	/**
	 * Set up theme support.
	 *
	 * @return void
	 */
	function hello_elementor_setup() {
		if ( is_admin() ) {
			hello_maybe_update_theme_version_in_db();
		}

		if ( apply_filters( 'hello_elementor_register_menus', true ) ) {
			register_nav_menus( [ 'menu-1' => esc_html__( 'Header', 'hello-elementor' ) ] );
			register_nav_menus( [ 'menu-2' => esc_html__( 'Footer', 'hello-elementor' ) ] );
		}

		if ( apply_filters( 'hello_elementor_post_type_support', true ) ) {
			add_post_type_support( 'page', 'excerpt' );
		}

		if ( apply_filters( 'hello_elementor_add_theme_support', true ) ) {
			add_theme_support( 'post-thumbnails' );
			add_theme_support( 'automatic-feed-links' );
			add_theme_support( 'title-tag' );
			add_theme_support(
				'html5',
				[
					'search-form',
					'comment-form',
					'comment-list',
					'gallery',
					'caption',
					'script',
					'style',
				]
			);
			add_theme_support(
				'custom-logo',
				[
					'height'      => 100,
					'width'       => 350,
					'flex-height' => true,
					'flex-width'  => true,
				]
			);

			/*
			 * Editor Style.
			 */
			add_editor_style( 'classic-editor.css' );

			/*
			 * Gutenberg wide images.
			 */
			add_theme_support( 'align-wide' );

			/*
			 * WooCommerce.
			 */
			if ( apply_filters( 'hello_elementor_add_woocommerce_support', true ) ) {
				// WooCommerce in general.
				add_theme_support( 'woocommerce' );
				// Enabling WooCommerce product gallery features (are off by default since WC 3.0.0).
				// zoom.
				add_theme_support( 'wc-product-gallery-zoom' );
				// lightbox.
				add_theme_support( 'wc-product-gallery-lightbox' );
				// swipe.
				add_theme_support( 'wc-product-gallery-slider' );
			}
		}
	}
}
add_action( 'after_setup_theme', 'hello_elementor_setup' );

function hello_maybe_update_theme_version_in_db() {
	$theme_version_option_name = 'hello_theme_version';
	// The theme version saved in the database.
	$hello_theme_db_version = get_option( $theme_version_option_name );

	// If the 'hello_theme_version' option does not exist in the DB, or the version needs to be updated, do the update.
	if ( ! $hello_theme_db_version || version_compare( $hello_theme_db_version, HELLO_ELEMENTOR_VERSION, '<' ) ) {
		update_option( $theme_version_option_name, HELLO_ELEMENTOR_VERSION );
	}
}

if ( ! function_exists( 'hello_elementor_display_header_footer' ) ) {
	/**
	 * Check whether to display header footer.
	 *
	 * @return bool
	 */
	function hello_elementor_display_header_footer() {
		$hello_elementor_header_footer = true;

		return apply_filters( 'hello_elementor_header_footer', $hello_elementor_header_footer );
	}
}

if ( ! function_exists( 'hello_elementor_scripts_styles' ) ) {
	/**
	 * Theme Scripts & Styles.
	 *
	 * @return void
	 */
	function hello_elementor_scripts_styles() {
		$min_suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		if ( apply_filters( 'hello_elementor_enqueue_style', true ) ) {
			wp_enqueue_style(
				'hello-elementor',
				get_template_directory_uri() . '/style' . $min_suffix . '.css',
				[],
				HELLO_ELEMENTOR_VERSION
			);
		}

		if ( apply_filters( 'hello_elementor_enqueue_theme_style', true ) ) {
			wp_enqueue_style(
				'hello-elementor-theme-style',
				get_template_directory_uri() . '/theme' . $min_suffix . '.css',
				[],
				HELLO_ELEMENTOR_VERSION
			);
		}

		if ( hello_elementor_display_header_footer() ) {
			wp_enqueue_style(
				'hello-elementor-header-footer',
				get_template_directory_uri() . '/header-footer' . $min_suffix . '.css',
				[],
				HELLO_ELEMENTOR_VERSION
			);
		}
	}
}
add_action( 'wp_enqueue_scripts', 'hello_elementor_scripts_styles' );

if ( ! function_exists( 'hello_elementor_register_elementor_locations' ) ) {
	/**
	 * Register Elementor Locations.
	 *
	 * @param ElementorPro\Modules\ThemeBuilder\Classes\Locations_Manager $elementor_theme_manager theme manager.
	 *
	 * @return void
	 */
	function hello_elementor_register_elementor_locations( $elementor_theme_manager ) {
		if ( apply_filters( 'hello_elementor_register_elementor_locations', true ) ) {
			$elementor_theme_manager->register_all_core_location();
		}
	}
}
add_action( 'elementor/theme/register_locations', 'hello_elementor_register_elementor_locations' );

if ( ! function_exists( 'hello_elementor_content_width' ) ) {
	/**
	 * Set default content width.
	 *
	 * @return void
	 */
	function hello_elementor_content_width() {
		$GLOBALS['content_width'] = apply_filters( 'hello_elementor_content_width', 800 );
	}
}
add_action( 'after_setup_theme', 'hello_elementor_content_width', 0 );

if ( ! function_exists( 'hello_elementor_add_description_meta_tag' ) ) {
	/**
	 * Add description meta tag with excerpt text.
	 *
	 * @return void
	 */
	function hello_elementor_add_description_meta_tag() {
		if ( ! apply_filters( 'hello_elementor_description_meta_tag', true ) ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( empty( $post->post_excerpt ) ) {
			return;
		}

		echo '<meta name="description" content="' . esc_attr( wp_strip_all_tags( $post->post_excerpt ) ) . '">' . "\n";
	}
}
add_action( 'wp_head', 'hello_elementor_add_description_meta_tag' );

// Admin notice
if ( is_admin() ) {
	require get_template_directory() . '/includes/admin-functions.php';
}

// Settings page
require get_template_directory() . '/includes/settings-functions.php';

// Header & footer styling option, inside Elementor
require get_template_directory() . '/includes/elementor-functions.php';

if ( ! function_exists( 'hello_elementor_customizer' ) ) {
	// Customizer controls
	function hello_elementor_customizer() {
		if ( ! is_customize_preview() ) {
			return;
		}

		if ( ! hello_elementor_display_header_footer() ) {
			return;
		}

		require get_template_directory() . '/includes/customizer-functions.php';
	}
}
add_action( 'init', 'hello_elementor_customizer' );

if ( ! function_exists( 'hello_elementor_check_hide_title' ) ) {
	/**
	 * Check whether to display the page title.
	 *
	 * @param bool $val default value.
	 *
	 * @return bool
	 */
	function hello_elementor_check_hide_title( $val ) {
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$current_doc = Elementor\Plugin::instance()->documents->get( get_the_ID() );
			if ( $current_doc && 'yes' === $current_doc->get_settings( 'hide_title' ) ) {
				$val = false;
			}
		}
		return $val;
	}
}
add_filter( 'hello_elementor_page_title', 'hello_elementor_check_hide_title' );

/**
 * BC:
 * In v2.7.0 the theme removed the `hello_elementor_body_open()` from `header.php` replacing it with `wp_body_open()`.
 * The following code prevents fatal errors in child themes that still use this function.
 */
if ( ! function_exists( 'hello_elementor_body_open' ) ) {
	function hello_elementor_body_open() {
		wp_body_open();
	}
}


// Agregar el campo de "Ciudad de salida" en la página de edición de productos
add_action('woocommerce_product_options_general_product_data', 'agregar_campo_ciudad_salida');
function agregar_campo_ciudad_salida() {
    woocommerce_wp_text_input( array(
        'id' => '_ciudad_salida',
        'label' => __('Ciudad de salida', 'woocommerce'),
        'placeholder' => 'Escribe la ciudad de salida aquí',
        'desc_tip' => 'true',
        'description' => __('Ciudad desde donde se despacha el producto.', 'woocommerce')
    ));

    // Campo para subir el ícono
    woocommerce_wp_text_input( array(
        'id' => '_icono_ciudad_salida',
        'label' => __('Ícono de ciudad de salida', 'woocommerce'),
        'placeholder' => 'Sube el ícono aquí',
        'desc_tip' => 'true',
        'description' => __('URL del ícono para la ciudad de salida.', 'woocommerce')
    ));
	
	  woocommerce_wp_text_input( array(
        'id' => '_dias',
        'label' => __('Dias', 'woocommerce'),
        'placeholder' => 'Escribe la cantidad de que va durar el tour:',
        'desc_tip' => 'true',
        'description' => __('Dias de duracion.', 'woocommerce')
    ));

}

add_action('woocommerce_process_product_meta', 'guardar_campo_ciudad_salida');

function guardar_campo_ciudad_salida($post_id) {
    // Verificar nonce para seguridad (agregar en la interfaz de usuario si no existe)
    if (!isset($_POST['woocommerce_meta_nonce']) || !wp_verify_nonce($_POST['woocommerce_meta_nonce'], 'woocommerce_save_data')) {
        return;
    }

    // Guardar campo ciudad salida
    if (isset($_POST['_ciudad_salida'])) {
        update_post_meta(
            $post_id,
            '_ciudad_salida',
            sanitize_text_field($_POST['_ciudad_salida'])
        );
    }

    // Guardar icono ciudad salida
    if (isset($_POST['_icono_ciudad_salida'])) {
        update_post_meta(
            $post_id,
            '_icono_ciudad_salida',
            esc_url_raw($_POST['_icono_ciudad_salida']) // Mejor usar esc_url_raw para guardar URLs
        );
    }

    // Guardar campo días - VERSIÓN CORREGIDA
    if (isset($_POST['_dias'])) {
        // Si es número, usar sanitize_text_field podría no ser lo ideal
        // Usar absint() si es campo numérico
        $dias = is_numeric($_POST['_dias']) ? absint($_POST['_dias']) : sanitize_text_field($_POST['_dias']);
        
        update_post_meta(
            $post_id,
            '_dias',
            $dias
        );
        
        // Depuración
        error_log('Valor de _dias: ' . $dias);
    } else {
        error_log('Campo _dias no recibido en POST');
    }
}

// Mostrar el campo personalizado "Ciudad de salida" debajo del título del producto
add_action('woocommerce_single_product_summary', 'mostrar_ciudad_salida', 6);
function mostrar_ciudad_salida() {
    global $product;
    $ciudad_salida = get_post_meta($product->get_id(), '_ciudad_salida', true);
    $icono_ciudad_salida = get_post_meta($product->get_id(), '_icono_ciudad_salida', true);
	$dias=get_post_meta($product->get_id(), '_dias', true);

    if ($ciudad_salida) {
        echo '<div class="ciudad-salida">';
        if ($icono_ciudad_salida) {
            echo '<img src="' . esc_url($icono_ciudad_salida) . '" alt="Ícono ciudad de salida" style="width: 20px; height: 20px; vertical-align: middle;">';
        }
		echo '<span> Dias: ' . esc_html($dias) . '</span></br>';
        echo '<span> Salida desde: ' . esc_html($ciudad_salida) . '</span>';
        echo '</div>';
    }
}

// Mostrar la ciudad de salida y el ícono debajo del título en la lista de productos
add_action('woocommerce_after_shop_loop_item_title', 'mostrar_ciudad_salida_icono_en_lista', 10);
function mostrar_ciudad_salida_icono_en_lista() {
    global $product;

    // Obtener la ciudad de salida
    $ciudad_salida = get_post_meta($product->get_id(), '_ciudad_salida', true);

    // Obtener el ícono de la ciudad de salida
    $icono_ciudad_salida = get_post_meta($product->get_id(), '_icono_ciudad_salida', true);

    if (!empty($ciudad_salida) || !empty($icono_ciudad_salida)) {
        echo '<div class="ciudad-salida-container" style="margin-top: 10px;">';
        
        if (!empty($ciudad_salida)) {
            echo '<p class="ciudad-salida" style="font-size: 14px; margin: 0;">Ciudad de salida: ' . esc_html($ciudad_salida) . '</p>';
        }

        if (!empty($icono_ciudad_salida)) {
            echo '<img class="icono-ciudad-salida" src="' . esc_url($icono_ciudad_salida) . '" alt="Ícono de la ciudad de salida" style="width:24px;height:24px;margin-top:5px;">';
        }

        echo '</div>';
    }
}

// Shortcode para el formulario de búsqueda con AJAX y paginación
function custom_woocommerce_search_form() {
    ob_start();
    ?>
   <form role="search" method="get" id="searchform" action="<?php echo esc_url(home_url('/')); ?>" onsubmit="return buscarConAjax(event);" class="search-form">
    <input type="text" value="<?php echo get_search_query(); ?>" name="s" id="s" placeholder="Buscar productos..." class="search-input" />
    <button type="submit" id="searchsubmit" class="search-button">Buscar</button>
</form>
<div id="search-results" class="search-results-container"></div> <!-- Aquí se mostrarán los resultados de búsqueda -->

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        buscarConAjax(null, 1); // Cargar todos los productos al inicio en la primera página
    });

    function buscarConAjax(event, page = 1) {
        if (event) event.preventDefault(); // Evitar el comportamiento predeterminado del formulario
        
        var searchTerm = document.getElementById('s').value;

        var data = {
            action: 'custom_search',
            search_query: searchTerm,
            page: page // Enviar el número de página
        };

        // Llamada AJAX para cargar productos
        jQuery.post('<?php echo admin_url('admin-ajax.php'); ?>', data, function(response) {
            document.getElementById('search-results').innerHTML = response; // Mostrar resultados
        });

        return false;
    }

    function cambiarPagina(page) {
        buscarConAjax(null, page); // Llamar la búsqueda con el nuevo número de página
    }
    </script>
    <?php
    return ob_get_clean();
}
add_shortcode('custom_woocommerce_search_form', 'custom_woocommerce_search_form');

// Acción para manejar la búsqueda con AJAX y paginación
add_action('wp_ajax_custom_search', 'custom_woocommerce_ajax_search');
add_action('wp_ajax_nopriv_custom_search', 'custom_woocommerce_ajax_search');

function custom_woocommerce_ajax_search() {
    $posts_per_page = 10; // Número de productos por página
    $paged = isset($_POST['page']) ? intval($_POST['page']) : 1;

    if (isset($_POST['search_query']) && !empty($_POST['search_query'])) {
        $search_query = sanitize_text_field($_POST['search_query']);
        
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => $posts_per_page,
            'paged' => $paged,
            's' => $search_query,
            'tax_query' => array(
                array(
                    'taxonomy' => 'product_tag', // Búsqueda en etiquetas
                    'field' => 'name',
                    'terms' => $search_query,
                    'operator' => 'OR',
                ),
            ),
        );
    } else {
        // Cargar todos los productos si no hay un término de búsqueda
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => $posts_per_page,
            'paged' => $paged,
        );
    }

    $query = new WP_Query($args);

    ob_start();

   if ($query->have_posts()) {
    echo '<ul class="search-results-products">';
    while ($query->have_posts()) {
        $query->the_post();
        global $product;

        $ciudad_salida = get_post_meta(get_the_ID(), '_ciudad_salida', true);
		$dias=get_post_meta($product->get_id(), '_dias', true);
        ?>
        <li class="product-result responsive-product">
            <div class="product-info">
                <h2 class="product-title"><a href="<?php echo esc_url(get_permalink()); ?>"><?php the_title(); ?></a></h2>
				<p>Dias:<?php echo esc_html($dias); ?></p>
                <?php if (!empty($ciudad_salida)) : ?>
                    <p class="product-city">Ciudad de salida: <?php echo esc_html($ciudad_salida); ?></p>
                <?php endif; ?>
            </div>
            <div class="product-price">
                <span><?php echo $product->get_price_html(); ?></span>
            </div>
        </li>
        <?php
    }
    echo '</ul>';

  $total_pages = $query->max_num_pages;
$current_block = ceil($paged / 8); // Determina el bloque actual
$start_page = ($current_block - 1) * 8 + 1;
$end_page = min($start_page + 7, $total_pages); // Limitar al total de páginas

if ($total_pages > 1) {
    echo '<div class="pagination">';

    // Botón "Anterior" para bloques
    if ($current_block > 1) {
        $prev_block = ($current_block - 1) * 8;
        echo '<button onclick="cambiarPagina(' . $prev_block . ')" class="pagination-button">Anterior</button>';
    }

    // Mostrar botones de página en el bloque actual
    for ($i = $start_page; $i <= $end_page; $i++) {
        $active_class = ($i == $paged) ? ' active' : '';
        echo '<button onclick="cambiarPagina(' . $i . ')" class="pagination-button' . $active_class . '">' . $i . '</button>';
    }

    // Botón "Siguiente" para bloques
    if ($end_page < $total_pages) {
        $next_block = $end_page + 1;
        echo '<button onclick="cambiarPagina(' . $next_block . ')" class="pagination-button">Siguiente</button>';
    }

    echo '</div>';
}
} else {
    echo '<p class="no-results-message">No se encontraron productos que coincidan con tu búsqueda2.</p>';
}

    wp_reset_postdata();

    echo ob_get_clean();
    
    wp_die(); // Finalizar AJAX correctamente
}


function mostrar_todas_las_etiquetas_productos() {
    // Obtener todas las etiquetas de productos
    $terms = get_terms(array(
        'taxonomy' => 'product_tag',
        'hide_empty' => false, // Mostrar también las etiquetas sin productos
    ));

    if (!empty($terms) && !is_wp_error($terms)) {
        ob_start();
        echo '<ul class="product-tags-list responsive-list">';

        foreach ($terms as $term) {
            // Obtener la URL de la página de archivo de la etiqueta
            $term_link = esc_url(home_url('/circuitos')) . '?etiqueta=' . $term->slug;

            // Obtener la imagen de la etiqueta, si existe
            $thumbnail_id_or_url = get_term_meta($term->term_id, 'tag_image', true);

            // Verificar si el valor obtenido es un ID de adjunto o una URL directa
            if (is_numeric($thumbnail_id_or_url)) {
                // Si es un ID de adjunto, obtenemos la URL del adjunto
                $image_url = wp_get_attachment_url($thumbnail_id_or_url);
            } else {
                // Si es una URL directa, la utilizamos tal cual
                $image_url = $thumbnail_id_or_url;
            }

             echo '<li class="product-tag-item responsive-item">';
            echo '<a href="' . esc_url($term_link) . '">';
            if ($image_url) {
                echo '<img src="' . esc_url($image_url) . '" alt="' . esc_attr($term->name) . '" class="responsive-img"/>';
            } else {
                // Imagen por defecto si no hay imagen de etiqueta
                echo '<img src="' . esc_url(wc_placeholder_img_src()) . '" alt="' . esc_attr($term->name) . '" class="responsive-img""/>';
            }

            // Mostrar el nombre de la etiqueta
            echo '<h3>' . esc_html($term->name) . '</h3>';
            echo '</a>';
            echo '</li>';
        }

        echo '</ul>';
        return ob_get_clean();
    } else {
        return '<p>No hay etiquetas de productos disponibles.</p>';
    }
}

add_shortcode('mostrar_todas_etiquetas_productos', 'mostrar_todas_las_etiquetas_productos');


function mostrar_etiquetas_productos_limitado($atts) {
    // Atributo del shortcode para limitar el número de etiquetas
    $atts = shortcode_atts(array(
        'cantidad' => 5, // Por defecto muestra 5 etiquetas
    ), $atts, 'mostrar_etiquetas_limitadas');

    // Obtener las etiquetas de productos con la cantidad especificada
    $terms = get_terms(array(
        'taxonomy' => 'product_tag',
        'hide_empty' => false, // Mostrar también las etiquetas sin productos
        'number' => (int)$atts['cantidad'],
    ));

    if (!empty($terms) && !is_wp_error($terms)) {
        ob_start();
      echo '<ul class="product-tags-list responsive-list">';
		foreach ($terms as $term) {
    $term_link = esc_url(home_url('/circuitos')) . '?etiqueta=' . $term->slug;
    $thumbnail_id_or_url = get_term_meta($term->term_id, 'tag_image', true);

    if (is_numeric($thumbnail_id_or_url)) {
        $image_url = wp_get_attachment_url($thumbnail_id_or_url);
    } else {
        $image_url = $thumbnail_id_or_url;
    }

    echo '<li class="product-tag-item responsive-item">';
    echo '<a href="' . esc_url($term_link) . '">';
    if ($image_url) {
        echo '<img src="' . esc_url($image_url) . '" alt="' . esc_attr($term->name) . '" class="responsive-img"/>';
    } else {
        echo '<img src="' . esc_url(wc_placeholder_img_src()) . '" alt="' . esc_attr($term->name) . '" class="responsive-img"/>';
    }
    echo '<h3 class="responsive-title">' . esc_html($term->name) . '</h3>';
    echo '</a>';
    echo '</li>';
}
echo '</ul>';
        return ob_get_clean();
    } else {
        return '<p>No hay etiquetas de productos disponibles.</p>';
    }
}

add_shortcode('mostrar_etiquetas_limitadas', 'mostrar_etiquetas_productos_limitado');


function custom_woocommerce_search_results() {
    $args = array(); // Inicializamos $args vacío

    // Si se recibe el parámetro 'etiqueta' en la URL, realizar búsqueda por etiqueta
    if (isset($_GET['etiqueta']) && !empty($_GET['etiqueta'])) {
        $tag_slug = sanitize_text_field($_GET['etiqueta']);
        
        // Argumentos de la consulta para productos relacionados con la etiqueta
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => 10, // Ajusta el número de productos que deseas mostrar
            'tax_query' => array(
                array(
                    'taxonomy' => 'product_tag',
                    'field' => 'slug',
                    'terms' => $tag_slug,
                ),
            ),
        );
    }
    // Si no hay parámetro 'etiqueta', realizar la búsqueda normal
    elseif (isset($_GET['s']) && !empty($_GET['s'])) {
        $search_query = sanitize_text_field($_GET['s']);
        
        // Argumentos de búsqueda por título y etiquetas
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => 10, // Ajusta el número de productos que deseas mostrar
            's' => $search_query,
            'tax_query' => array(
                array(
                    'taxonomy' => 'product_tag',
                    'field' => 'name',
                    'terms' => $search_query,
                    'operator' => 'OR',
                ),
            ),
        );
    }

    // Si $args está vacío, significa que no se encontró ni 'etiqueta' ni 's'
    if (empty($args)) {
        return '';
    }

    // Ejecutar la consulta de productos solo si $args no está vacío
    $query = new WP_Query($args);

    ob_start();

    if ($query->have_posts()) {
        echo '<ul class="search-results-products">';
        while ($query->have_posts()) {
            $query->the_post();
            global $product;

            // Mostrar productos relacionados con la etiqueta o la búsqueda
            ?>
            <li class="product-result">
                <div class="product-info">
                    <h2 class="product-title"><a href="<?php echo esc_url(get_permalink()); ?>"><?php the_title(); ?></a></h2>
                    <?php if (has_post_thumbnail()) : ?>
                        <img src="<?php echo get_the_post_thumbnail_url($product->get_id(), 'medium'); ?>" alt="<?php the_title(); ?>" style="width: 150px; height: 150px; object-fit: cover;">
                    <?php else : ?>
                        <img src="<?php echo esc_url(wc_placeholder_img_src()); ?>" alt="<?php the_title(); ?>" style="width: 150px; height: 150px; object-fit: cover;">
                    <?php endif; ?>
                </div>
                <div class="product-price">
                    <span><?php echo $product->get_price_html(); ?></span>
                </div>
            </li>
            <?php
        }
        echo '</ul>';
    } else {
        echo '<p>No se encontraron productos que coincidan con tu búsqueda.</p>';
    }

    wp_reset_postdata();

    return ob_get_clean();
}
add_shortcode('custom_woocommerce_search_results', 'custom_woocommerce_search_results');

?>

<?php
 
// Añadir campo de imagen en la creación de una etiqueta de producto
function add_custom_image_field_to_product_tag() {
    ?>
    <div class="form-field">
        <label for="tag_image"><?php _e('Image', 'woocommerce'); ?></label>
        <input type="text" name="tag_image" id="tag_image" value="" />
        <button type="button" class="upload_image_button button"><?php _e('Upload Image', 'woocommerce'); ?></button>
        <img id="tag_image_preview" src="" style="max-width: 100px; display: none;" />
        <script type="text/javascript">
            jQuery(document).ready(function($){
                var mediaUploader;
                
                $('.upload_image_button').click(function(e) {
                    e.preventDefault();

                    // Si ya está inicializado, abrir el uploader
                    if (mediaUploader) {
                        mediaUploader.open();
                        return;
                    }

                    // Crear un nuevo frame de la biblioteca de medios
                    mediaUploader = wp.media({
                        title: 'Choose Image',
                        button: {
                            text: 'Choose Image'
                        },
                        multiple: false // Permitir la selección de solo una imagen
                    });

                    // Cuando se selecciona una imagen
                    mediaUploader.on('select', function() {
                        var attachment = mediaUploader.state().get('selection').first().toJSON();
                        
                        // Asignar la URL de la imagen seleccionada al campo de texto
                        $('#tag_image').val(attachment.url);
                        
                        // Mostrar la vista previa de la imagen seleccionada
                        $('#tag_image_preview').attr('src', attachment.url).show();
                    });

                    // Abrir el uploader
                    mediaUploader.open();
                });
            });
        </script>
    </div>
    <?php
}
add_action('product_tag_add_form_fields', 'add_custom_image_field_to_product_tag', 10, 2);

// Añadir campo de imagen en la edición de una etiqueta existente
function edit_custom_image_field_for_product_tag($term) {
    // Obtener el valor actual de la imagen (si existe)
    $tag_image = get_term_meta($term->term_id, 'tag_image', true);
    ?>
    <tr class="form-field">
        <th scope="row" valign="top"><label for="tag_image"><?php _e('Image', 'woocommerce'); ?></label></th>
        <td>
            <input type="text" name="tag_image" id="tag_image" value="<?php echo esc_attr($tag_image); ?>" />
            <button type="button" class="upload_image_button button"><?php _e('Upload Image', 'woocommerce'); ?></button>
            <img id="tag_image_preview" src="<?php echo esc_url($tag_image); ?>" style="max-width: 100px; <?php echo $tag_image ? '' : 'display: none;'; ?>" />
            <script type="text/javascript">
                jQuery(document).ready(function($){
                    var mediaUploader;

                    $('.upload_image_button').click(function(e) {
                        e.preventDefault();

                        // Si ya está inicializado, abrir el uploader
                        if (mediaUploader) {
                            mediaUploader.open();
                            return;
                        }

                        // Crear un nuevo frame de la biblioteca de medios
                        mediaUploader = wp.media({
                            title: 'Choose Image',
                            button: {
                                text: 'Choose Image'
                            },
                            multiple: false // Permitir la selección de solo una imagen
                        });

                        // Cuando se selecciona una imagen
                        mediaUploader.on('select', function() {
                            var attachment = mediaUploader.state().get('selection').first().toJSON();
                            
                            // Asignar la URL de la imagen seleccionada al campo de texto
                            $('#tag_image').val(attachment.url);
                            
                            // Mostrar la vista previa de la imagen seleccionada
                            $('#tag_image_preview').attr('src', attachment.url).show();
                        });

                        // Abrir el uploader
                        mediaUploader.open();
                    });
                });
            </script>
        </td>
    </tr>
    <?php
}
add_action('product_tag_edit_form_fields', 'edit_custom_image_field_for_product_tag', 10, 2);

// Guardar la imagen personalizada de la etiqueta cuando se crea
function save_custom_image_for_product_tag($term_id) {
    if (isset($_POST['tag_image'])) {
        update_term_meta($term_id, 'tag_image', esc_url($_POST['tag_image']));
    }
}
add_action('created_product_tag', 'save_custom_image_for_product_tag', 10, 2);
add_action('edited_product_tag', 'save_custom_image_for_product_tag', 10, 2);

// Mostrar la imagen personalizada de la etiqueta en el frontend
function display_custom_tag_image() {
    if (is_tax('product_tag')) {
        $term = get_queried_object();
        $tag_image = get_term_meta($term->term_id, 'tag_image', true);

        if ($tag_image) {
            echo '<div class="tag-image">';
            echo '<img src="' . esc_url($tag_image) . '" alt="' . esc_attr($term->name) . '" />';
            echo '</div>';
        }
    }
}
add_action('woocommerce_archive_description', 'display_custom_tag_image', 10);


add_action('woocommerce_single_product_summary', 'add_product_name_to_form', 5);
function add_product_name_to_form() {
    global $product;
    echo '<input type="hidden" id="product-name" value="' . esc_attr($product->get_name()) . '">';
}

add_filter('woocommerce_product_single_add_to_cart_text', 'change_add_to_cart_text');
add_filter('woocommerce_product_add_to_cart_text', 'change_add_to_cart_text'); // Para la vista de archivos

function change_add_to_cart_text() {
    return __('Solicitar', 'woocommerce'); // Cambia el texto aquí
}


add_filter('woocommerce_get_price_html', 'agregar_desde_al_precio_correctamente');

function agregar_desde_al_precio_correctamente($precio) {
      return '<div class="precio">'.$precio.'<span style="color:#000; font-size: smaller;">&nbspPor&nbsp;persona&nbsp;base&nbsp;doble</span></div>';
}

function dividir_etiquetas_multiples($product_id) {
    $etiquetas = wp_get_post_terms($product_id, 'product_tag');
    foreach ($etiquetas as $etiqueta) {
        $nombre_etiqueta = $etiqueta->name;
        if (strpos($nombre_etiqueta, ' - ') !== false) {
            $partes_etiqueta = array_map('trim', explode(' - ', $nombre_etiqueta));
            $partes_etiqueta = array_slice($partes_etiqueta, 0, 6);
            foreach ($partes_etiqueta as $parte) {
                if (!term_exists($parte, 'product_tag')) {
                    wp_insert_term($parte, 'product_tag');
                }
                wp_set_post_terms($product_id, $parte, 'product_tag', true);
            }
            wp_remove_object_terms($product_id, $nombre_etiqueta, 'product_tag');
        }
    }
}

add_action('save_post_product', 'dividir_etiquetas_multiples');

function procesar_etiquetas_todos_los_productos() {
    // Verifica si ya se ha ejecutado esta función antes
    if (get_option('etiquetas_procesadas') !== 'yes') {
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => -1,
            'post_status' => 'publish',
        );
        $productos = get_posts($args);
        foreach ($productos as $producto) {
            dividir_etiquetas_multiples($producto->ID);
        }
        // Marca que ya se ha ejecutado para no repetirla
        update_option('etiquetas_procesadas', 'yes');
    }
}

// Ejecutar la función solo una vez al cargar el panel de administración
add_action('admin_init', 'procesar_etiquetas_todos_los_productos');

function clean_br_tags_in_product_descriptions() {
    // Argumentos para obtener todos los productos
    $args = array(
        'post_type' => 'product',
        'posts_per_page' => -1, // Obtiene todos los productos
        'post_status' => 'publish',
    );

    // Consulta para obtener productos
    $products = new WP_Query($args);

    // Recorre cada producto y limpia la descripción
    if ($products->have_posts()) {
        while ($products->have_posts()) {
            $products->the_post();
            $product_id = get_the_ID();

            // Obtener la descripción del producto
            $description = get_post_meta($product_id, '_description', true);

            // Reemplazar </br> con texto vacío
            $clean_description = str_replace('<br/>', '', $description);

            // Guardar la descripción limpia solo si se modificó
            if ($description !== $clean_description) {
                wp_update_post(array(
                    'ID'           => $product_id,
                    'post_content' => $clean_description
                ));
            }
        }
    }

    // Resetear el query global de WordPress
    wp_reset_postdata();
}

// Llamar la función al inicializar WordPress en el backend
add_action('init', 'clean_br_tags_in_product_descriptions');

// Hook para calcular y guardar el número de elementos del itinerario en el campo personalizado '_dias'
function save_itinerary_item_count($post_id) {
    // Verificar que se trata de un producto de WooCommerce
    if (get_post_type($post_id) !== 'product') {
        return;
    }
    
    // Obtener el producto
    $product = wc_get_product($post_id);
    
    // Obtener la descripción completa del producto
    $itinerary = $product->get_description();
    
    // Usar preg_match_all para contar las secciones que inician con mayúsculas seguidas de un guion
    preg_match_all('/[A-ZÁÉÍÓÚÑ]+( - [A-ZÁÉÍÓÚÑ]+)*:/', $itinerary, $matches);
    
    // Contar el número de elementos encontrados
    $count = count($matches[0]);
    
    // Guardar el valor en el campo personalizado '_dias'
   // update_post_meta($post_id, '_dias', $count);
}

// Hook para ejecutar la función al guardar un producto
add_action('save_post', 'save_itinerary_item_count');

function remove_image_zoom_support() {
    remove_theme_support( 'wc-product-gallery-zoom' );
}
add_action( 'wp', 'remove_image_zoom_support', 100 );

// Añadir un campo para seleccionar el símbolo de moneda en el panel de producto
add_action('woocommerce_product_options_pricing', 'add_currency_symbol_selector');
function add_currency_symbol_selector() {
    woocommerce_wp_select(array(
        'id' => '_currency_symbol',
        'label' => __('Símbolo de Moneda', 'woocommerce'),
        'options' => array(
            '' => __('Seleccionar', 'woocommerce'),
            '$' => __('Dólares ($)', 'woocommerce'),
            '€' => __('Euros (€)', 'woocommerce'),
        ),
        'description' => __('Selecciona el símbolo de moneda para este producto.', 'woocommerce'),
    ));
}

// Guardar el valor del campo personalizado
add_action('woocommerce_admin_process_product_object', 'save_currency_symbol_selector');
function save_currency_symbol_selector($product) {
    if (isset($_POST['_currency_symbol'])) {
        $product->update_meta_data('_currency_symbol', sanitize_text_field($_POST['_currency_symbol']));
    }
}

// Mostrar el símbolo de moneda en el frontend
add_filter('woocommerce_currency_symbol', 'custom_currency_symbol_for_product', 10, 2);
function custom_currency_symbol_for_product($currency_symbol, $currency) {
    global $product;
    
    // Verificar si estamos en una página de producto
    if (is_product()) {
        $product_id = get_the_ID();
        $product = wc_get_product($product_id);
        $custom_symbol = $product->get_meta('_currency_symbol');
        
        // Si hay un símbolo personalizado, usarlo
        if (!empty($custom_symbol)) {
            return $custom_symbol;
        }
    }
    
    // Devolver el símbolo predeterminado
    return $currency_symbol;
}



?>



