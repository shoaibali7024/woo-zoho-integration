<?php

if (! class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Zoho_Sync_Logs_Table extends WP_List_Table
{
    public function __construct()
    {
        parent::__construct([
            'singular' => 'zoho_log',
            'plural'   => 'zoho_logs',
            'ajax'     => false
        ]);
    }

    public function get_columns()
    {
        return [
            'cb'         => '<input type="checkbox" />',
            'item_id'    => 'Zoho Item ID',  // Now first
            'status'     => 'Status',
            'message'    => 'Message',
            'logged_at'  => 'Date',
        ];
    }

    protected function column_cb($item)
    {
        return sprintf(
            '<input type="checkbox" name="zoho_log[]" value="%s" />',
            esc_attr($item['log_id'])
        );
    }

    // protected function get_bulk_actions()
    // {
    //     return [
    //         'bulk_delete' => 'Delete',
    //     ];
    // }


    protected function get_bulk_actions()
    {
        return [
            'delete' => 'Delete',
            // 'bulk_export' => 'Export as CSV',
        ];
    }

    // public function process_bulk_action()
    // {
    //     global $wpdb;
    //     if ('delete' === $this->current_action() && !empty($_POST['contact'])) {
    //         $ids = $_POST['contact'];
    //         $ids = array_map('intval', (array) $ids);
    //         $wpdb->query("DELETE FROM {$this->table_name} WHERE id IN (" . implode(',', $ids) . ")");
    //     }
    // }

    public function process_bulk_action()
    {
        $action = $this->current_action();
        if ($action === 'bulk_export') {
            global $wpdb;
            // Reuse the same query logic to retrieve all current filtered rows
            // Make sure $this->items is already populated, so:
            $rows = $this->items; // Current page items

            // Output CSV headers
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="zoho_sync_logs.csv"');

            $fp = fopen('php://output', 'w');

            // Add column headers
            $columns = array_keys($this->get_columns());
            // Remove 'cb' if present
            $columns = array_filter($columns, function ($col) {
                return 'cb' !== $col;
            });
            fputcsv($fp, $columns);

            // Add rows
            foreach ($rows as $row) {
                $data = [];
                foreach ($columns as $col) {
                    $data[] = $row[$col] ?? '';
                }
                fputcsv($fp, $data);
            }

            fclose($fp);
            exit;  // Important to prevent HTML output from following
        } else if ($action === 'delete' && !empty($_POST['zoho_log'])) {
            global $wpdb;
            $ids = array_map('intval', (array) $_POST['zoho_log']);
            $wpdb->query(
                "DELETE FROM {$wpdb->prefix}zoho_sync_logs WHERE log_id IN (" . implode(',', $ids) . ")"
            );
        }
    }

    protected function column_item_id($item)
    {
        // $delete_nonce = wp_create_nonce('delete_log');
        $actions = [
            'view' => sprintf(
                '<a href="%s">View</a>',
                esc_url(admin_url('tools.php?page=zoho_view_log_entry&log_id=' . absint($item['log_id'])))
            ),
            // 'delete' => sprintf(
            //     '<a href="?page=%s&action=%s&zoho_log=%s&_wpnonce=%s">Delete</a>',
            //     esc_attr($_REQUEST['page']),
            //     'delete',
            //     absint($item['log_id']),
            //     $delete_nonce
            // ),
        ];
        return sprintf('%s %s', esc_html($item['item_id']), $this->row_actions($actions));
    }

    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'log_id':
            case 'item_id':
            case 'status':
            case 'message':
            case 'logged_at':
                return esc_html($item[$column_name]);

            default:
                return print_r($item, true); // Fallback
        }
    }

    public function column_log_id($item)
    {
        $view_url = admin_url('tools.php?page=zoho_view_log_entry&log_id=' . $item['log_id']);
        $delete_url = wp_nonce_url(
            add_query_arg(['delete_log' => $item['log_id']]),
            'zoho_delete_log_' . $item['log_id']
        );

        return sprintf(
            '%1$s <br/><a href="%2$s">View</a> | <a href="%3$s" onclick="return confirm(\'Are you sure?\')">Delete</a>',
            esc_html($item['log_id']),
            esc_url($view_url),
            esc_url($delete_url)
        );
    }

    protected function get_sortable_columns()
    {
        return [
            'log_id'    => ['log_id', false],
            'logged_at' => ['logged_at', false]
        ];
    }

    // public function prepare_items()
    // {
    //     global $wpdb;

    //     $per_page = 20;
    //     $current_page = $this->get_pagenum();

    //     $this->process_bulk_action();

    //     // Build base query
    //     $query = "FROM {$wpdb->prefix}zoho_sync_logs WHERE 1=1";

    //     // Search filter
    //     if (!empty($_REQUEST['s'])) {
    //         $search = esc_sql($wpdb->esc_like($_REQUEST['s']));
    //         $query .= $wpdb->prepare(" AND (item_id LIKE %s OR message LIKE %s)", "%{$search}%", "%{$search}%");
    //     }

    //     // Date range filter
    //     if (!empty($_REQUEST['from_date'])) {
    //         $query .= $wpdb->prepare(" AND logged_at >= %s", $_REQUEST['from_date'] . ' 00:00:00');
    //     }
    //     if (!empty($_REQUEST['to_date'])) {
    //         $query .= $wpdb->prepare(" AND logged_at <= %s", $_REQUEST['to_date'] . ' 23:59:59');
    //     }

    //     // Sorting
    //     $orderby = !empty($_REQUEST['orderby']) ? sanitize_key($_REQUEST['orderby']) : 'logged_at';
    //     $order   = !empty($_REQUEST['order']) ? sanitize_text_field($_REQUEST['order']) : 'DESC';
    //     $query .= " ORDER BY $orderby $order";

    //     // Count total
    //     $total_items = $wpdb->get_var("SELECT COUNT(*) $query");


    //     // Fetch items
    //     $offset = ($current_page - 1) * $per_page;
    //     $rows = $wpdb->get_results("SELECT * $query LIMIT $offset, $per_page", ARRAY_A);
    //     $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];
    //     $this->items = $rows;

    //     $this->set_pagination_args([
    //         'total_items' => $total_items,
    //         'per_page'    => $per_page,
    //     ]);
    // }

    public function prepare_items()
    {
        global $wpdb;

        $per_page = 20;
        $current_page = $this->get_pagenum();

        $this->process_bulk_action();

        $query_base = "FROM {$wpdb->prefix}zoho_sync_logs WHERE 1=1";
        $query_args = [];

        // Search filter
        if (!empty($_REQUEST['s'])) {
            $search = esc_sql($wpdb->esc_like($_REQUEST['s']));
            $query_base .= " AND (item_id LIKE %s OR message LIKE %s)";
            $query_args[] = "%{$search}%";
            $query_args[] = "%{$search}%";
        }

        // Date range filters
        if (!empty($_REQUEST['from_date'])) {
            $query_base .= " AND logged_at >= %s";
            $query_args[] = $_REQUEST['from_date'] . ' 00:00:00';
        }
        if (!empty($_REQUEST['to_date'])) {
            $query_base .= " AND logged_at <= %s";
            $query_args[] = $_REQUEST['to_date'] . ' 23:59:59';
        }

        // Status filter using exact values
        if (!empty($_REQUEST['status_filter'])) {
            $status_filter = sanitize_text_field($_REQUEST['status_filter']);

            $allowed_map = [
                'Trashed' => [
                    'Trashed - Webhook Sync',
                    'Trashed - Manual Sync',
                    'Trashed - Auto Weekly Sync',
                ],
                'Success' => [
                    'Success - Webhook Sync',
                    'Success - Manual Sync',
                    'Success - Auto Weekly Sync',
                ],
                'Skipped' => [
                    'Skipped - Webhook Sync',
                    'Skipped - Manual Sync',
                    'Skipped - Auto Weekly Sync',
                ],
            ];

            if (isset($allowed_map[$status_filter])) {
                $values = $allowed_map[$status_filter];
                $placeholders = implode(',', array_fill(0, count($values), '%s'));
                $query_base .= " AND status IN ($placeholders)";
                $query_args = array_merge($query_args, $values);
            }
        }

        // Sorting
        $orderby = !empty($_REQUEST['orderby']) ? sanitize_key($_REQUEST['orderby']) : 'logged_at';
        $order = !empty($_REQUEST['order']) ? sanitize_text_field($_REQUEST['order']) : 'DESC';

        // Count total items
        $total_items = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) $query_base",
            ...$query_args
        ));

        // Set up pagination
        $offset = ($current_page - 1) * $per_page;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * $query_base ORDER BY {$orderby} {$order} LIMIT %d, %d",
            ...array_merge($query_args, [$offset, $per_page])
        ), ARRAY_A);

        $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];
        $this->items = $rows;

        $this->set_pagination_args([
            'total_items' => $total_items,
            'per_page'    => $per_page,
        ]);
    }

    public function extra_tablenav($which)
    {
        if ($which === 'top') {
            $status_filter = $_REQUEST['status_filter'] ?? '';
?>
            <div class="alignleft actions" style="display: flex; gap: 10px; align-items: flex-end; margin-bottom: 10px;">
                <div>
                    <label for="from_date">From:
                        <input type="date" name="from_date" id="from_date" value="<?php echo esc_attr($_REQUEST['from_date'] ?? ''); ?>" />
                    </label>
                </div>
                <div>
                    <label for="to_date">To:
                        <input type="date" name="to_date" id="to_date" value="<?php echo esc_attr($_REQUEST['to_date'] ?? ''); ?>" />
                    </label>
                </div>
                <div>
                    <label for="status_filter">Status:
                        <select name="status_filter" id="status_filter">
                            <option value="">All</option>
                            <option value="Success" <?php selected($status_filter, 'Success'); ?>>Success</option>
                            <option value="Trashed" <?php selected($status_filter, 'Trashed'); ?>>Trashed</option>
                            <option value="Skipped" <?php selected($status_filter, 'Skipped'); ?>>Skipped</option>
                        </select>
                    </label>
                </div>
                <div>
                    <button type="submit" class="button">Filter</button>
                </div>
            </div>
<?php
        }
    }
}
