<?php
/**
 * Monitor 404 - Faciro (Nova Abordagem)
 * Description: Monitora e registra TODOS os erros 404 usando interceptação direta de requisições.
 * Version: 3.0
 * Author: Faciro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Impede o acesso direto ao arquivo.
}

class Faciro404Monitor {
    
    private $table_name;
    private $logged_urls = array(); // Evita logs duplicados na mesma requisição
    
    
    public function __construct() {
        global $wpdb;
        // Define o nome da tabela com o prefixo do WordPress.
        $this->table_name = $wpdb->prefix . 'faciro_404_logs';
        
        // Nova abordagem: Intercepta TODAS as requisições
        add_action( 'init', array( $this, 'check_404_on_init' ), 1 );
        
        // Backup: Hook tradicional
        add_action( 'template_redirect', array( $this, 'log_404_error' ), 999 );
        
        // Backup: Hook wp
        add_action( 'wp', array( $this, 'log_404_error_wp' ), 999 );
        
        // Backup: Hook footer
        add_action( 'wp_footer', array( $this, 'log_404_error_footer' ) );
        
        // Hooks para as funções de administração
        add_action( 'wp_ajax_faciro_get_404_logs', array( $this, 'get_404_logs_ajax' ) );
        add_action( 'wp_ajax_faciro_clear_404_logs', array( $this, 'clear_404_logs_ajax' ) );
        add_action( 'wp_ajax_faciro_delete_404_log', array( $this, 'delete_404_log_ajax' ) );
        add_action( 'wp_ajax_faciro_get_404_stats', array( $this, 'get_404_stats_ajax' ) );
        add_action( 'wp_ajax_faciro_save_404_settings', array( $this, 'save_404_settings_ajax' ) );
        
        // Adiciona menu de administração
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
        
    }
    
    /**
     * Nova abordagem: Verifica 404 no hook init - APENAS STATUS 404 REAIS
     */
    public function check_404_on_init() {
        // Só executa em requisições frontend
        if ( is_admin() ) {
            return;
        }
        
        // NÃO registra no hook init - muito cedo, pode capturar URLs válidas
        // Deixa apenas os hooks de backup que executam depois
        return;
    }
    
    /**
     * Função central para registrar requisições 404 (com verificações rigorosas)
     */
    private function log_404_request( $hook_source = 'UNKNOWN' ) {
        // Verifica se o monitoramento está habilitado
        if ( ! get_option( 'faciro_404_monitor_enabled', 0 ) ) {
            return;
        }
        
        $current_url = $this->get_current_url();
        
        // Evita logs duplicados na mesma requisição
        if ( in_array( $current_url, $this->logged_urls ) ) {
            return;
        }
        
        // VERIFICAÇÕES ADICIONAIS DE SEGURANÇA
        
        // 1. Verifica se a URL não é uma página válida do WordPress
        if ( is_home() || is_front_page() || is_archive() || is_search() || is_category() || is_tag() || is_author() || is_attachment() ) {
            return;
        }
        
        // 2. Verifica se não é uma página/post válido
        if ( is_page() && get_queried_object() ) {
            return;
        }
        
        if ( is_single() && get_queried_object() ) {
            return;
        }
        
        // 3. Verifica se o status HTTP é realmente 404
        $status_code = http_response_code();
        if ( $status_code !== 404 ) {
            return;
        }
        
        // 4. Verifica se não é um arquivo estático válido
        $path_info = pathinfo( $current_url );
        if ( isset( $path_info['extension'] ) ) {
            $valid_extensions = array( 'css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'pdf', 'zip' );
            if ( in_array( strtolower( $path_info['extension'] ), $valid_extensions ) ) {
                return;
            }
        }
        
        // 5. Verifica se não é uma URL de admin ou wp-admin
        if ( strpos( $current_url, '/wp-admin/' ) !== false || strpos( $current_url, '/wp-login.php' ) !== false ) {
            return;
        }
        
        $this->logged_urls[] = $current_url;
        
        
        global $wpdb;
        
        // Coleta as informações da requisição
        $referer    = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        $current_url = substr( $current_url, 0, 2000 );
        $referer     = substr( $referer, 0, 500 );
        $user_agent  = substr( $user_agent, 0, 255 );
        
        // Verifica se já existe um registro para esta URL hoje
        // Nota: Query direta necessária para verificar duplicatas em tempo real
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, count FROM %i WHERE url = %s AND timestamp >= %s LIMIT 1",
            $this->table_name,
            $current_url,
            current_time( 'Y-m-d' ) . ' 00:00:00'
        ) );
        
        if ( $existing ) {
            // Se já existe, atualiza o contador
            // Nota: Query direta necessária para atualizar contador em tempo real
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(
                $this->table_name,
                array(
                    'count'      => $existing->count + 1,
                    'timestamp'  => current_time( 'mysql' ),
                    'referer'    => $referer,
                    'user_agent' => $user_agent,
                ),
                array( 'id' => $existing->id )
            );
            
        } else {
            // Se não existe, insere um novo registro
            // Nota: Query direta necessária para inserir log em tempo real
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->insert(
                $this->table_name,
                array(
                    'url'        => $current_url,
                    'referer'    => $referer,
                    'user_agent' => $user_agent,
                    'timestamp'  => current_time( 'mysql' ),
                    'count'      => 1,
                )
            );
            
            if ( $result ) {
                faciro_prune_log( $this->table_name, 'timestamp', (int) $wpdb->insert_id );
            }
        }
    }
    
    /**
     * Adiciona menu de administração
     */
    public function add_admin_menu() {
        add_management_page(
            'Monitor 404',
            'Monitor 404',
            'manage_options',
            'faciro-404-monitor',
            array( $this, 'admin_page' )
        );
    }
    
    /**
     * Carrega scripts do admin
     */
    public function enqueue_admin_scripts( $hook ) {
        if ( 'tools_page_faciro-404-monitor' !== $hook ) {
            return;
        }
        
        wp_enqueue_script( 'jquery' );
    }
    
    /**
     * Página de administração
     */
    public function admin_page() {
        ?>
        <div class="wrap">
            <h1>Monitor 404 - Faciro</h1>
            
            <div class="tablenav top">
                <div class="alignleft actions">
                    <button type="button" id="refresh-logs" class="button">Atualizar</button>
                    <button type="button" id="clear-all-logs" class="button button-secondary">Limpar Todos os Logs</button>
                </div>
                <div class="alignright">
                    <span id="total-logs"></span>
                </div>
            </div>
            
            <div id="stats-container">
                <h3>Estatísticas</h3>
                <div id="stats-content"></div>
            </div>
            
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>URL</th>
                        <th>Referer</th>
                        <th>User Agent</th>
                        <th>Data/Hora</th>
                        <th>Visitas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody id="logs-table-body">
                    <tr>
                        <td colspan="6">Carregando...</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    
    
    /**
     * Função principal - template_redirect (mais rigorosa)
     */
    public function log_404_error() {
        // Verifica se é realmente uma página 404
        if ( ! is_404() ) {
            return;
        }

        // Verifica adicional se o status HTTP é 404
        $status_code = http_response_code();
        if ( $status_code !== 404 ) {
            return;
        }
        
        // Verifica se não é uma página válida do WordPress
        if ( is_home() || is_front_page() || is_archive() || is_search() || is_category() || is_tag() || is_author() ) {
            return;
        }
        
        $this->log_404_request( 'TEMPLATE_REDIRECT' );
    }
    
    /**
     * Função de backup - wp (mais rigorosa)
     */
    public function log_404_error_wp() {
        // Verifica se é realmente uma página 404
        if ( ! is_404() ) {
            return;
        }

        // Verifica adicional se o status HTTP é 404
        $status_code = http_response_code();
        if ( $status_code !== 404 ) {
            return;
        }
        
        // Verifica se não é uma página válida do WordPress
        if ( is_home() || is_front_page() || is_archive() || is_search() || is_category() || is_tag() || is_author() ) {
            return;
        }
        
        $this->log_404_request( 'WP_HOOK' );
    }
    
    /**
     * Função de backup - wp_footer (mais rigorosa)
     */
    public function log_404_error_footer() {
        // Verifica se é realmente uma página 404
        if ( ! is_404() ) {
            return;
        }
        
        // Verifica adicional se o status HTTP é 404
        $status_code = http_response_code();
        if ( $status_code !== 404 ) {
            return;
        }
        
        // Verifica se não é uma página válida do WordPress
        if ( is_home() || is_front_page() || is_archive() || is_search() || is_category() || is_tag() || is_author() ) {
            return;
        }
        
        // Verifica se estamos realmente no template 404
        if ( ! is_page_template( '404.php' ) && get_query_var( 'error' ) != '404' ) {
            return;
        }
        
        $this->log_404_request( 'WP_FOOTER' );
    }
    
    /**
     * Monta e sanitiza a URL completa da requisição.
     */
    private function get_current_url() {
        $protocol = is_ssl() ? 'https://' : 'http://';
        $host     = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
        $uri      = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        
        // Remove parâmetros da URL (ex: ?param=123) para evitar registros duplicados.
        $uri_without_query = strtok( $uri, '?' );
        
        return $protocol . $host . $uri_without_query;
    }

    /**
     * AJAX: Obtém logs 404
     */
    public function get_404_logs_ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permissão negada' );
        }
        
        // Verificação de nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'faciro_404_monitor' ) ) {
            wp_send_json_error( 'Nonce inválido' );
        }
        
        global $wpdb;
        
        // Parâmetros de paginação
        $page = isset( $_POST['page'] ) ? max( 1, intval( $_POST['page'] ) ) : 1;
        $per_page = isset( $_POST['per_page'] ) ? max( 1, intval( $_POST['per_page'] ) ) : 20;
        $offset = ( $page - 1 ) * $per_page;
        
        // Log para debug
        
        // Total de registros
        // Nota: Query direta necessária para paginação em tempo real
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $this->table_name ) );
        
        // Logs paginados
        // Nota: Query direta necessária para listagem paginada em tempo real
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $logs = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, url, referer, user_agent, timestamp, count FROM %i ORDER BY timestamp DESC LIMIT %d OFFSET %d",
                $this->table_name,
                $per_page,
                $offset
            )
        );
        
        // Log para debug
        
        if ( $wpdb->last_error ) {
            wp_send_json_error( 'Erro ao buscar logs: ' . $wpdb->last_error );
        }
        
        // Formatar logs para o JavaScript
        $formatted_logs = array();
        foreach ( $logs as $log ) {
            $formatted_logs[] = array(
                'id' => $log->id,
                'url' => $log->url,
                'referer' => $log->referer,
                'user_agent' => $log->user_agent,
                'timestamp' => $log->timestamp,
                'formatted_time' => mysql2date( 'd/m/Y H:i:s', $log->timestamp ),
                'count' => $log->count
            );
        }
        
        // Estatísticas
        $stats = $this->get_404_stats_data();
        
        $response_data = array(
            'logs' => $formatted_logs,
            'page' => $page,
            'per_page' => $per_page,
            'total' => $total,
            'total_pages' => ceil( $total / $per_page ),
            'stats' => $stats
        );
        
        wp_send_json_success( $response_data );
    }
    
    /**
     * AJAX: Limpa todos os logs
     */
    public function clear_404_logs_ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permissão negada' );
        }
        
        // Verificação de nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'faciro_404_monitor' ) ) {
            wp_send_json_error( 'Nonce inválido' );
        }
        
        global $wpdb;
        
        // Nota: Query direta necessária para limpeza de logs
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->query( $wpdb->prepare( "DELETE FROM %i", $this->table_name ) );
        
        if ( $result !== false ) {
            wp_send_json_success( 'Logs limpos com sucesso' );
        } else {
            wp_send_json_error( 'Erro ao limpar logs: ' . $wpdb->last_error );
        }
    }
    
    /**
     * AJAX: Exclui um log específico
     */
    public function delete_404_log_ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permissão negada' );
        }
        
        // Verificação de nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'faciro_404_monitor' ) ) {
            wp_send_json_error( 'Nonce inválido' );
        }
        
        $log_id = isset( $_POST['log_id'] ) ? intval( $_POST['log_id'] ) : 0;
        
        if ( ! $log_id ) {
            wp_send_json_error( 'ID do log inválido' );
        }
        
        global $wpdb;
        
        // Nota: Query direta necessária para exclusão de log específico
        $result = $wpdb->delete( $this->table_name, array( 'id' => $log_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        
        if ( $result !== false ) {
            wp_send_json_success( 'Log excluído com sucesso' );
        } else {
            wp_send_json_error( 'Erro ao excluir log: ' . $wpdb->last_error );
        }
    }
    
    /**
     * Função auxiliar para obter estatísticas dos logs 404
     */
    private function get_404_stats_data() {
        global $wpdb;
        
        // Total geral
        // Nota: Query direta necessária para estatísticas em tempo real
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $total = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(count) FROM %i", $this->table_name ) );
        
        // Hoje
        // Nota: Query direta necessária para estatísticas em tempo real
        $today = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching 
            $wpdb->prepare( 
                "SELECT SUM(count) FROM %i WHERE DATE(timestamp) = %s", 
                $this->table_name,
                current_time( 'Y-m-d' ) 
            ) 
        );
        
        // Esta semana
        $week_start = current_time( 'Y-m-d', false );
        // Nota: Query direta necessária para estatísticas em tempo real
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $week = $wpdb->get_var( 
            $wpdb->prepare( 
                "SELECT SUM(count) FROM %i WHERE timestamp >= %s", 
                $this->table_name,
                $week_start 
            ) 
        );
        
        // Este mês
        // Nota: Query direta necessária para estatísticas em tempo real
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $month = $wpdb->get_var( 
            $wpdb->prepare( 
                "SELECT SUM(count) FROM %i WHERE timestamp >= %s", 
                $this->table_name,
                current_time( 'Y-m-01' ) 
            ) 
        );
        
        return array(
            'total' => intval( $total ),
            'today' => intval( $today ),
            'week' => intval( $week ),
            'month' => intval( $month )
        );
    }
    
    /**
     * AJAX: Obtém estatísticas dos logs
     */
    public function get_404_stats_ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permissão negada' );
        }
        
        // Verificação de nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'faciro_404_monitor' ) ) {
            wp_send_json_error( 'Nonce inválido' );
        }
        
        $stats = $this->get_404_stats_data();
        wp_send_json_success( $stats );
    }
    
    /**
     * AJAX: Salva configurações do 404 Monitor
     */
    public function save_404_settings_ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permissão negada' );
        }
        
        // Verificação de nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'faciro_404_settings' ) ) {
            wp_send_json_error( 'Nonce inválido' );
        }
        
        // Salva a configuração
        $enabled = isset( $_POST['enabled'] ) ? (int) $_POST['enabled'] : 0;
        $result = update_option( 'faciro_404_monitor_enabled', $enabled );
        
        wp_send_json_success( array(
            'message' => $enabled ? 'Monitoramento 404 ativado' : 'Monitoramento 404 desativado',
            'enabled' => (bool) $enabled,
            'saved' => $result
        ) );
    }
}

// Inicia a classe para que o monitoramento comece.
new Faciro404Monitor();