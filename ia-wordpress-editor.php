<?php
/**
 * Plugin Name: AI WordPress Editor
 * Description: Endpoints de la REST API personalizados para estructurar cursos y contenidos automáticamente vía IA.
 * Version: 1.0.0
 * Author: NeuropediaLAB
 * Author URI: https://github.com/NeuropediaLAB
 * License: GPL2
 */

defined('ABSPATH') || exit;

class IA_WordPress_Editor {

    public function __construct() {
        // Inicializar rutas de la API
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    /**
     * Registra las rutas de la REST API
     */
    public function register_routes() {
        $namespace = 'ia-editor/v1';

        // 1. Crear una nueva página o entrada
        register_rest_route($namespace, '/create-post', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'create_post'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'title' => array(
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'content' => array(
                    'required'          => true,
                    'sanitize_callback' => 'wp_kses_post',
                ),
                'post_type' => array(
                    'default'           => 'page',
                    'sanitize_callback' => 'sanitize_key',
                ),
                'parent_id' => array(
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
                'status' => array(
                    'default'           => 'publish',
                    'sanitize_callback' => 'sanitize_key',
                ),
            ),
        ));

        // 2. Actualizar una página o entrada existente
        register_rest_route($namespace, '/update-post', array(
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => array($this, 'update_post'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'id' => array(
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ),
                'title' => array(
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'content' => array(
                    'sanitize_callback' => 'wp_kses_post',
                ),
                'parent_id' => array(
                    'sanitize_callback' => 'absint',
                ),
            ),
        ));

        // 3. Eliminar una página o entrada
        register_rest_route($namespace, '/delete-post', array(
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => array($this, 'delete_post'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'id' => array(
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ),
                'force' => array(
                    'default'           => false,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                ),
            ),
        ));

        // 4. Crear o buscar una categoría/taxonomía
        register_rest_route($namespace, '/create-term', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'create_term'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'name' => array(
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'taxonomy' => array(
                    'default'           => 'category',
                    'sanitize_callback' => 'sanitize_key',
                ),
                'parent_id' => array(
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
            ),
        ));
    }

    /**
     * Verifica que el cliente tenga permisos de edición
     */
    public function check_permission() {
        return current_user_can('edit_posts') && current_user_can('edit_pages');
    }

    /**
     * Endpoint: Crear Entrada / Página
     */
    public function create_post($request) {
        $title     = $request->get_param('title');
        $content   = $request->get_param('content');
        $post_type = $request->get_param('post_type');
        $parent_id = $request->get_param('parent_id');
        $status    = $request->get_param('status');

        $post_data = array(
            'post_title'   => $title,
            'post_content' => $content,
            'post_type'    => $post_type,
            'post_parent'  => $parent_id,
            'post_status'  => $status,
        );

        $post_id = wp_insert_post($post_data);

        if (is_wp_error($post_id)) {
            return new WP_Error('db_error', $post_id->get_error_message(), array('status' => 500));
        }

        return rest_ensure_response(array(
            'status'  => true,
            'post_id' => $post_id,
            'url'     => get_permalink($post_id),
        ));
    }

    /**
     * Endpoint: Actualizar Entrada / Página
     */
    public function update_post($request) {
        $id        = $request->get_param('id');
        $title     = $request->get_param('title');
        $content   = $request->get_param('content');
        $parent_id = $request->get_param('parent_id');

        // Verificar que el post existe
        $post = get_post($id);
        if (!$post) {
            return new WP_Error('not_found', 'La entrada o página especificada no existe', array('status' => 404));
        }

        $post_data = array('ID' => $id);

        if ($title !== null) {
            $post_data['post_title'] = $title;
        }
        if ($content !== null) {
            $post_data['post_content'] = $content;
        }
        if ($parent_id !== null) {
            $post_data['post_parent'] = $parent_id;
        }

        $post_id = wp_update_post($post_data);

        if (is_wp_error($post_id)) {
            return new WP_Error('db_error', $post_id->get_error_message(), array('status' => 500));
        }

        return rest_ensure_response(array(
            'status'  => true,
            'post_id' => $post_id,
            'url'     => get_permalink($post_id),
        ));
    }

    /**
     * Endpoint: Eliminar Entrada / Página
     */
    public function delete_post($request) {
        $id    = $request->get_param('id');
        $force = $request->get_param('force');

        $post = get_post($id);
        if (!$post) {
            return new WP_Error('not_found', 'La entrada o página especificada no existe', array('status' => 404));
        }

        $result = wp_delete_post($id, $force);

        if (!$result) {
            return new WP_Error('delete_failed', 'No se pudo eliminar la página', array('status' => 500));
        }

        return rest_ensure_response(array(
            'status'  => true,
            'message' => $force ? 'Eliminada permanentemente' : 'Enviada a la papelera',
        ));
    }

    /**
     * Endpoint: Crear Categoría / Término
     */
    public function create_term($request) {
        $name     = $request->get_param('name');
        $taxonomy = $request->get_param('taxonomy');
        $parent   = $request->get_param('parent_id');

        // Comprobar si la taxonomía existe
        if (!taxonomy_exists($taxonomy)) {
            return new WP_Error('invalid_taxonomy', 'La taxonomía especificada no existe', array('status' => 400));
        }

        // Si ya existe, devolver el término existente
        $existing = term_exists($name, $taxonomy, $parent);
        if ($existing !== 0 && $existing !== null) {
            $term_id = is_array($existing) ? $existing['term_id'] : $existing;
            return rest_ensure_response(array(
                'status'  => true,
                'term_id' => (int)$term_id,
                'message' => 'El término ya existía',
            ));
        }

        // Crear término
        $term = wp_insert_term($name, $taxonomy, array(
            'parent' => $parent,
        ));

        if (is_wp_error($term)) {
            return new WP_Error('db_error', $term->get_error_message(), array('status' => 500));
        }

        return rest_ensure_response(array(
            'status'  => true,
            'term_id' => $term['term_id'],
            'message' => 'Término creado correctamente',
        ));
    }
}

// Inicializar el plugin
new IA_WordPress_Editor();
