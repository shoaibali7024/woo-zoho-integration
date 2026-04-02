<?php
if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class CK_Traffic_Sources_Admin
{

    private $table_name;
    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'ck_traffic_sources';

        // Hook menu
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
    }

    public function register_menu()
    {
        add_menu_page(
            'Traffic Sources',
            'Traffic Sources',
            'manage_options',
            'ck-traffic-sources',
            [$this, 'render_page'],
            'dashicons-chart-area',
            26
        );
    }

    public function enqueue_scripts()
    {
        // Build the correct URL for your JS file
        wp_enqueue_script(
            'store-utm-details',
            plugins_url('js/store-utm-details.js', __FILE__),
            ['jquery'], // dependency (remove if you go vanilla JS)
            '1.0.0',
            true // load in footer
        );
    }

    public function enqueue_admin_assets($hook)
    {
        if ($hook !== 'toplevel_page_ck-traffic-sources') {
            return;
        }
?>
        <style>
            .traffic-url {
                max-width: 400px;
                /* adjust as needed */
                overflow-x: auto;
                white-space: nowrap;
                display: block;
                padding: 2px 4px;
                background: #fff;
            }
        </style>
<?php
    }

    public function render_page()
    {
        echo '<div class="wrap"><h1>Traffic Sources</h1>';
        echo '<form method="post">';
        $list_table = new CK_Traffic_Sources_List($this->table_name);
        $list_table->prepare_items();
        $list_table->display();
        echo '</form>';
        echo '</div>';
    }
}

class CK_Traffic_Sources_List extends WP_List_Table
{

    private $table_name;

    public function __construct($table_name)
    {
        parent::__construct([
            'singular' => 'traffic_source',
            'plural'   => 'traffic_sources',
            'ajax'     => false
        ]);

        $this->table_name = $table_name;
    }

    public function get_columns()
    {
        return [
            'cb'           => '<input type="checkbox" />',
            'id'           => 'ID',
            // 'user_id'      => 'User ID',
            'session_id'   => 'Session ID',
            'utm_source'   => 'UTM Source',
            'utm_medium'   => 'UTM Medium',
            'utm_campaign' => 'UTM Campaign',
            'landing_page' => 'Landing Page',
            'created_at'   => 'Created At',
        ];
    }

    protected function column_cb($item)
    {
        return sprintf('<input type="checkbox" name="bulk-delete[]" value="%s" />', $item['id']);
    }

    public function process_bulk_action()
    {
        if ('delete' === $this->current_action() && !empty($_POST['bulk-delete'])) {
            global $wpdb;

            $ids = array_map('intval', $_POST['bulk-delete']);
            $ids_placeholders = implode(',', array_fill(0, count($ids), '%d'));

            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$this->table_name} WHERE id IN ($ids_placeholders)",
                    $ids
                )
            );

            // Redirect to avoid resubmission
            wp_redirect(esc_url(add_query_arg()));
            exit;
        }
    }

    public function prepare_items()
    {
        global $wpdb;

        $this->process_bulk_action();

        $per_page = 20;
        $current_page = $this->get_pagenum();
        $offset = ($current_page - 1) * $per_page;

        $total_items = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table_name}");
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table_name} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ),
            ARRAY_A
        );
        $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];
        $this->items = $rows;

        $this->set_pagination_args([
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => ceil($total_items / $per_page)
        ]);
    }

    public function get_bulk_actions()
    {
        return [
            'delete' => 'Delete',
        ];
    }

    // public function column_default($item, $column_name)
    // {
    //     switch ($column_name) {
    //         case 'id':
    //         case 'session_id':
    //         case 'utm_source':
    //         case 'utm_medium':
    //         case 'utm_campaign':
    //         case 'referrer':
    //         case 'created_at':
    //             return esc_html($item[$column_name] ?? '');
    //         case 'landing_page':
    //             return !empty($item['landing_page'])
    //                 ? '<a href="' . esc_url($item['landing_page']) . '" target="_blank">View</a>'
    //                 : '';
    //         default:
    //             return '';
    //     }
    // }

    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'landing_page':
                if (!empty($item['landing_page'])) {
                    $full_url = esc_url($item['landing_page']);
                    return sprintf(
                        '<div class="traffic-url">%s</div>',
                        esc_html($full_url)
                    );
                }
                return '';
            default:
                return isset($item[$column_name]) ? esc_html($item[$column_name]) : '';
        }
    }
}

// Boot the admin page
new CK_Traffic_Sources_Admin();
