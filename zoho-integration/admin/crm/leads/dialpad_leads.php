<?php

if (!class_exists('DPZ_Dialpad_Zoho_Webhooks')):

    final class DPZ_Dialpad_Zoho_Webhooks
    {
        /** boot singleton */
        public static function boot(): void
        {
            static $inst = null;
            if (!$inst) {
                $inst = new self();
            }
        }

        private function __construct()
        {
            add_action('rest_api_init', [$this, 'register_routes']);
            add_action('dpz_flow_log', function (string $what, array $ctx = []) {
                error_log('[DPZ-FLOW] ' . $what . ' :: ' . wp_json_encode($ctx, JSON_UNESCAPED_SLASHES));
            }, 10, 2);

            add_filter('dpz_zoho_access_token', fn() => ck_zoho_api_integration()->get_access_token());
        }


        /* =======================
   * ROUTES
   * ======================= */
        public function register_routes(): void
        {
            register_rest_route('dialpad/v1', '/webhook', [
                'methods'             => 'GET',
                'permission_callback' => '__return_true',
                'callback'            => fn() => new WP_REST_Response(['ok' => true, 'message' => 'POST ringing/connected/missed/hangup'], 200),
            ]);

            $this->register_state('/ringing',   [$this, 'handle_ringing']);
            $this->register_state('/connected', [$this, 'handle_connected']);
            $this->register_state('/missed',    [$this, 'handle_missed']);
            $this->register_state('/hangup',    [$this, 'handle_hangup']);
        }

        private function register_state(string $path, $callback): void
        {
            register_rest_route('dialpad/v1', $path, [
                'methods'             => 'POST',
                'permission_callback' => '__return_true',
                'callback'            => $callback,
            ]);
        }

        /* =======================
   * HANDLERS
   * ======================= */
        public function handle_ringing(WP_REST_Request $r)
        {
            return $this->handle_state($r, 'ringing');
        }

        public function handle_connected(WP_REST_Request $r)
        {
            return $this->handle_state($r, 'connected');
        }

        public function handle_missed(WP_REST_Request $r)
        {
            return $this->handle_state($r, 'missed');
        }

        public function handle_hangup(WP_REST_Request $r)
        {
            return $this->handle_state($r, 'hangup');
        }

        private function handle_state(WP_REST_Request $request, string $expected_state)
        {
            $event = $this->read_event($request, $expected_state);
            if ($event instanceof WP_REST_Response) return $event;

            error_log("[DPZ] Webhook OK @{$expected_state}");
            do_action('dialpad_webhook_event', $event);
            do_action("dialpad_webhook_{$expected_state}", $event);

            $event['_route'] = $expected_state;
            $this->log_event_to_file($event);
            // $this->maybe_email_event($event);

            //if (strtolower($event['direction'] ?? '') === 'inbound') {
            switch ($expected_state) {
                case 'ringing':
                    $this->flow_ringing($event);
                    break;
                case 'missed':
                    $this->flow_missed($event);
                    break;
                case 'connected':
                    $this->flow_connected($event);
                    break;
                case 'hangup':
                    $this->flow_hangup($event);
                    break;
            }
            //  }

            return new WP_REST_Response(['ok' => true, 'state' => $expected_state], 200);
        }

        /* =======================
   * EVENT / JWT
   * ======================= */
        private function read_event(WP_REST_Request $request, string $expected_state)
        {
            $raw = $request->get_body();
            if ($raw === '' || $raw === null) {
                error_log("[DPZ] Empty body (@{$expected_state})");
                return new WP_REST_Response(['ok' => false, 'error' => 'empty body'], 400);
            }
            if (strlen($raw) > 1024 * 1024) {
                error_log("[DPZ] Body too large (@{$expected_state})");
                return new WP_REST_Response(['ok' => false, 'error' => 'body too large'], 413);
            }
            $secret = $this->get_secret();
            if ($secret && substr_count($raw, '.') === 2) {
                $event = $this->verify_jwt_hs256($raw, $secret);
                if ($event === null) return new WP_REST_Response(['ok' => false, 'error' => 'invalid jwt'], 401);
            } else {
                $event = json_decode($raw, true);
                if (!is_array($event)) return new WP_REST_Response(['ok' => false, 'error' => 'invalid payload'], 400);
            }
            $incoming_state = (string) ($event['state'] ?? $event['event'] ?? $event['type'] ?? '');
            if ($incoming_state && strtolower($incoming_state) !== strtolower($expected_state)) {
                error_log("[DPZ] State mismatch: expected={$expected_state} got={$incoming_state}");
                return new WP_REST_Response(['ok' => true, 'ignored' => true, 'reason' => 'state mismatch'], 202);
            }
            return $event;
        }

        private function get_secret(): ?string
        {
            $env = getenv('DIALPAD_WEBHOOK_SECRET');
            if (is_string($env) && $env !== '') return $env;
            if (defined('DIALPAD_WEBHOOK_SECRET') && DIALPAD_WEBHOOK_SECRET) return (string) DIALPAD_WEBHOOK_SECRET;
            return null;
        }

        private function verify_jwt_hs256(string $jwt, string $secret): ?array
        {
            $parts = explode('.', $jwt);
            if (count($parts) !== 3) return null;
            [$h, $p, $s] = $parts;
            $header = json_decode($this->b64url_decode($h), true);
            if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') return null;
            $expected = hash_hmac('sha256', "$h.$p", $secret, true);
            $given    = $this->b64url_decode($s);
            if (!hash_equals($expected, $given)) return null;
            $payload = json_decode($this->b64url_decode($p), true);
            return is_array($payload) ? $payload : null;
        }

        private function b64url_decode(string $data): string
        {
            $data = strtr($data, '-_', '+/');
            $pad = strlen($data) % 4;
            if ($pad) $data .= str_repeat('=', 4 - $pad);
            $out = base64_decode($data, true);
            return $out === false ? '' : $out;
        }

        /* =======================
   * LOGGING + EMAIL
   * ======================= */
        private function log_event_to_file(array $event): void
        {
            $upload_dir = wp_upload_dir();
            if (!is_array($upload_dir) || empty($upload_dir['basedir'])) {
                error_log('[DPZ] wp_upload_dir() failed');
                return;
            }
            $base = trailingslashit($upload_dir['basedir']) . 'dialpad-webhooks';
            if (!is_dir($base) && !wp_mkdir_p($base)) {
                error_log('[DPZ] Failed to create log dir: ' . $base);
                return;
            }
            $file = $base . '/' . gmdate('Y-m-d') . '.log';
            $rec  = [
                'ts'    => gmdate('c'),
                'ip'    => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'event' => $event['event'] ?? $event['type'] ?? ($event['state'] ?? 'unknown'),
                'data'  => $event,
            ];
            $line = wp_json_encode($rec, JSON_UNESCAPED_SLASHES) . PHP_EOL;
            $fh = @fopen($file, 'ab');
            if ($fh) {
                if (flock($fh, LOCK_EX)) {
                    fwrite($fh, $line);
                    fflush($fh);
                    flock($fh, LOCK_UN);
                }
                fclose($fh);
            } else {
                error_log('[DPZ] Unable to open log file: ' . $file);
            }
        }

        private function maybe_email_event(array $event): void
        {
            if (!defined('DIALPAD_WEBHOOK_EMAIL') || !DIALPAD_WEBHOOK_EMAIL) return;
            $to      = (string) DIALPAD_WEBHOOK_EMAIL;
            $subject = 'Dialpad Webhook: ' . ($event['state'] ?? $event['event'] ?? $event['type'] ?? 'unknown') . ' @ ' . get_bloginfo('name');
            $body    = "Received at: " . gmdate('c') . "\n"
                . "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n\n"
                . json_encode($event, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            add_filter('wp_mail_content_type', [$this, 'mail_plain_text']);
            wp_mail($to, $subject, $body);
            remove_filter('wp_mail_content_type', [$this, 'mail_plain_text']);
        }
        public function mail_plain_text()
        {
            return 'text/plain';
        }

        /* =======================
   * DIALPAD HELPERS
   * ======================= */
        private function contact_from_event(array $e): array
        {
            return [
                'phone' => $this->extract_phone_e164($e),
                'name'  => (string) ($e['contact']['name']  ?? ''),
                'email' => (string) ($e['contact']['email'] ?? ''), // rarely present
            ];
        }

        private function extract_phone_e164(array $e): ?string
        {
            $c = [
                $e['external_number'] ?? null,
                $e['contact']['phone'] ?? null,
                $e['call']['from_number'] ?? null,
                $e['caller_number'] ?? null,
            ];
            foreach ($c as $v) {
                if (!is_string($v) || $v === '') continue;
                $num = preg_replace('/[^\d+]/', '', $v);
                if ($num) return $num;
            }
            return null;
        }

        private function split_name(?string $full): array
        {
            $full = trim((string)$full);
            if ($full === '') return ['first' => '', 'last' => ''];
            $parts = preg_split('/\s+/', $full);
            $first = array_shift($parts);
            $last  = implode(' ', $parts);
            return ['first' => $first, 'last' => $last];
        }

        private function name_with_fallback(array $name_parts, string $phone): array
        {
            $first = trim($name_parts['first'] ?? '');
            $last  = trim($name_parts['last']  ?? '');
            if ($last === '') {
                $last = $first !== '' ? $first : ($phone !== '' ? $phone : 'Unknown');
                if ($first !== '' && $last === $first) $first = '';
            }
            return ['first' => $first, 'last' => $last];
        }

        private function target_from_event(array $e): array
        {
            $t = $e['target'] ?? [];
            if (($t['type'] ?? '') === 'user') {
                return [
                    'id'    => $t['id']    ?? '',
                    'name'  => $t['name']  ?? '',
                    'email' => $t['email'] ?? '',
                    'phone' => $t['phone'] ?? '',
                ];
            }
            return ['id' => '', 'name' => '', 'email' => '', 'phone' => ''];
        }





        /* =======================
   * ZOHO CORE
   * ======================= */
        private function zoho_token(): ?string
        {
            $filtered = apply_filters('dpz_zoho_access_token', null);
            if (is_string($filtered) && $filtered !== '') return $filtered;
            if (defined('DPZ_ZOHO_OAUTH_TOKEN') && DPZ_ZOHO_OAUTH_TOKEN) return (string) DPZ_ZOHO_OAUTH_TOKEN;
            error_log('[DPZ][ZOHO] No access token — hook dpz_zoho_access_token or define DPZ_ZOHO_OAUTH_TOKEN');
            return null;
        }

        private function http(string $method, string $url, array $headers, $body = null): array
        {
            $args = ['method' => strtoupper($method), 'headers' => $headers, 'timeout' => 20];
            if (!is_null($body)) $args['body'] = is_string($body) ? $body : wp_json_encode($body);
            $resp = wp_remote_request($url, $args);
            if (is_wp_error($resp)) return ['code' => 0, 'json' => null, 'error' => $resp->get_error_message()];
            return [
                'code' => wp_remote_retrieve_response_code($resp),
                'text' => wp_remote_retrieve_body($resp),
                'json' => json_decode(wp_remote_retrieve_body($resp), true)
            ];
        }



        // shubham

        function zoho_lead_operation_ringing($data, $phone): void
        {
            $access_token = $this->zoho_token();
            $lead_from = 'Dialpad Ringing Event';

            // Helper to search Zoho module
            $search_module = function ($module, $phone) use ($access_token) {
                $res = wp_remote_get(ZOHO_CRM_API_BASE_URL . "/{$module}/search?phone=" . urlencode($phone), [
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token
                    ]
                ]);
                if (is_wp_error($res)) {
                    return [];
                }
                return json_decode(wp_remote_retrieve_body($res), true);
            };

            // Try Leads first
            $body = $search_module('Leads', $phone);

            $module = 'Leads';
            $lead_id = $body['data'][0]['id'] ?? null;
            $existing = $body['data'][0] ?? [];

            // If no lead found → try Contacts
            if (empty($lead_id)) {
                $body = $search_module('Contacts', $phone);
                $lead_id = $body['data'][0]['id'] ?? null;
                $existing = $body['data'][0] ?? [];
                if (!empty($lead_id)) {
                    $module = 'Contacts';
                }
            }

            // $created_date = get_date_from_gmt(gmdate('Y-m-d H:i:s'), 'c');
            $created_date = jma_get_created_date();
            $name_in = $this->split_name($data['contact']['name'] ?? '');
            $name = $this->name_with_fallback($name_in, $data['phone'] ?? '');

            // Candidate fields
            $fields = [
                'First_Name' => $name['first'],
                'Last_Name' => $name['last'],
                'Email' => $data['contact']['email'] ?? '',
                'Phone' => $phone,
                'Custom_Lead_via_dialpad_callrail' => 'Yes',
                'Lead_Status' => 'Not Contacted',
                // 'Web_Source' => $lead_from,
                // 'Owner' => ['id' => '6171402000003444001'], // Don't overwrite in case of existing lead.
            ];

            $zoho_data = [];

            if (!empty($lead_id)) {
                $zoho_data['id'] = $lead_id;

                // Update only if empty
                foreach ($fields as $field => $value) {
                    if (empty($existing[$field]) && !empty($value)) {
                        $zoho_data[$field] = $value;
                    }
                }

                if (count($zoho_data) > 1) { // id + something else
                    $response = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/{$module}", [
                        'method' => 'PUT',
                        'headers' => [
                            'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                            'Content-Type' => 'application/json'
                        ],
                        'body' => json_encode(['data' => [$zoho_data]])
                    ]);

                    $message = "$module updated successfully!";
                    $email = '';
                    $payload = [
                        "webhook_data" => $data,
                        "lead_payload" => $zoho_data
                    ];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "lead_updated"); // Store Logs
                }
                // else {
                // $message = "Lead created successfully!";
                // $lead_from = 'Dialpad';
                // $email = '';
                // ck_zoho_crm_object()->insert_zoho_lead_log($zoho_data, $response, $lead_from, $email, $phone, $message); // Store Logs
                // }
            } else {

                // Check transient lock to avoid race conditions
                if (get_transient("dpz_lead_lock_$phone")) {
                    $payload = ['webhook_data' => $data];
                    $message = "Lead operation already locked for 35 sec!";
                    $email = $data['contact']['email'] ?? '';
                    $res = ["Duplicate avoided"];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs
                    return;
                }

                set_transient("dpz_lead_lock_$phone", true, 35); // lock for 35 seconds

                // Not found in Leads or Contacts → create new Lead
                $zoho_data = $fields;
                $zoho_data['Owner'] = ['id' => '6171402000003444001'];
                $zoho_data['Web_Source'] = 'Dialpad';
                $zoho_data['Created_Date'] = $created_date;
                $zoho_data['Lead_Status'] = 'Not Contacted';

                // 'Web_Source' => $lead_from,

                $res = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/Leads", [
                    'method' => 'POST',
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                        'Content-Type' => 'application/json'
                    ],
                    'body' => json_encode(['data' => [$zoho_data]])
                ]);

                $code = wp_remote_retrieve_response_code($res);
                $body_json = wp_remote_retrieve_body($res);
                $body = json_decode($body_json, true);


                if (!empty($body['data'][0]['details']['id'])) {
                    $message = "Lead created successfully!";
                } else {
                    $message = $body['message'] ?? 'Zoho API returned unexpected response';
                }

                $email = '';
                $payload = [
                    "webhook_data" => $data,
                    "lead_payload" => $zoho_data
                ];
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

                // print_r($res);

                $lead_id = $body['data'][0]['details']['id'] ?? null;
                if ($code === 201 && $lead_id) {
                    $this->create_dialpad_zoho_lead_log((string) $lead_id, $phone);
                }
            }
        }



        function zoho_lead_operation_missed($data, $phone): void
        {
            $access_token = $this->zoho_token();
            $lead_from = "Dialpad Missed Event";

            // Helper to search Zoho module
            $search_module = function ($module, $phone) use ($access_token) {
                $res = wp_remote_get(ZOHO_CRM_API_BASE_URL . "/{$module}/search?phone=" . urlencode($phone), [
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token
                    ]
                ]);
                if (is_wp_error($res)) {
                    return [];
                }
                return json_decode(wp_remote_retrieve_body($res), true);
            };

            // Search in Leads first
            $body = $search_module('Leads', $phone);
            $module = 'Leads';
            $lead_id = $body['data'][0]['id'] ?? null;
            $existing = $body['data'][0] ?? [];

            // If no lead found → search in Contacts
            if (empty($lead_id)) {
                $body = $search_module('Contacts', $phone);
                $lead_id = $body['data'][0]['id'] ?? null;
                $existing = $body['data'][0] ?? [];
                if (!empty($lead_id)) {
                    $module = 'Contacts';
                }
            }

            // $created_date = get_date_from_gmt(current_time('mysql'), 'c');
            $name_in = $this->split_name($data['contact']['name'] ?? '');
            $name = $this->name_with_fallback($name_in, $data['phone'] ?? '');

            // Candidate fields
            $fields = [
                'First_Name' => $name['first'],
                'Last_Name' => $name['last'],
                'Email' => $data['contact']['email'] ?? '',
                'Phone' => $phone,
                'Custom_Lead_via_dialpad_callrail' => 'Yes',
                // 'Created_Date'                => $created_date,
            ];

            $zoho_data = [];

            // Update only if empty
            foreach ($fields as $field => $value) {
                if (empty($existing[$field]) && !empty($value)) {
                    $zoho_data[$field] = $value;
                }
            }

            if (!empty($lead_id)) {
                $zoho_data['id'] = $lead_id;

                if (count($zoho_data) > 1) { // id + some updates
                    $response = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/{$module}", [
                        'method' => 'PUT',
                        'headers' => [
                            'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                            'Content-Type' => 'application/json'
                        ],
                        'body' => json_encode(['data' => [$zoho_data]])
                    ]);

                    $message = "$module updated successfully!";
                    $email = '';
                    $payload = [
                        "webhook_data" => $data,
                        "lead_payload" => $zoho_data
                    ];

                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "lead_updated"); // Store Logs
                }
            } else {

                // Check transient lock to avoid race conditions
                if (get_transient("dpz_lead_lock_$phone")) {
                    $payload = ['webhook_data' => $data];
                    $message = "Lead operation already locked for 35 sec!";
                    $email = $data['contact']['email'] ?? '';
                    $res = ["Duplicate avoided"];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs
                    return;
                }

                set_transient("dpz_lead_lock_$phone", true, 35); // lock for 35 seconds

                $zoho_data['Owner'] = ['id' => '6171402000003444001'];
                $zoho_data['Web_Source'] = "Dialpad";
                $zoho_data['Created_Date'] = jma_get_created_date();
                $zoho_data['Lead_Status'] = 'Not Contacted';

                $res = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/Leads", [
                    'method'  => 'POST',
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                        'Content-Type'  => 'application/json'
                    ],
                    'body' => json_encode(['data' => [$zoho_data]])
                ]);

                // $code      = wp_remote_retrieve_response_code($res);
                $body_json = wp_remote_retrieve_body($res);
                $body      = json_decode($body_json, true);

                $lead_id = $body['data'][0]['details']['id'] ?? null;

                $payload = ['webhook_data' => $data];
                $message = "Lead created successfully!";
                $email = $data['contact']['email'] ?? '';
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

            }
        }


        function zoho_lead_operation_connected($data, $phone): void
        {
            $access_token = $this->zoho_token();
            $lead_from = "Dialpad Connected Event";

            // Helper to search Zoho module
            $search_module = function ($module, $phone) use ($access_token) {
                $res = wp_remote_get(ZOHO_CRM_API_BASE_URL . "/{$module}/search?phone=" . urlencode($phone), [
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token
                    ]
                ]);
                if (is_wp_error($res)) {
                    return [];
                }
                return json_decode(wp_remote_retrieve_body($res), true);
            };

            // Search in Leads first
            $body = $search_module('Leads', $phone);
            $module = 'Leads';
            $lead_id = $body['data'][0]['id'] ?? null;
            $existing = $body['data'][0] ?? [];

            // If no lead found → search in Contacts
            if (empty($lead_id)) {
                $body = $search_module('Contacts', $phone);
                $lead_id = $body['data'][0]['id'] ?? null;
                $existing = $body['data'][0] ?? [];
                if (!empty($lead_id)) {
                    $module = 'Contacts';
                }
            }

            // $created_date = get_date_from_gmt(current_time('mysql'), 'c');
            $name_in = $this->split_name($data['contact']['name'] ?? '');
            $name = $this->name_with_fallback($name_in, $data['phone'] ?? '');

            // Candidate fields
            $fields = [
                'First_Name' => $name['first'],
                'Last_Name' => $name['last'],
                'Email' => $data['contact']['email'] ?? '',
                'Phone' => $phone,
                'Custom_Lead_via_dialpad_callrail' => 'Yes',
                // 'Created_Date'                => $created_date,
                // 'Owner'                       => ['email' => $data['target']['email'] ?? '']
            ];

            $zoho_data = [];

            // Only update if Zoho’s field is empty
            foreach ($fields as $field => $value) {
                if (empty($existing[$field]) && !empty($value)) {
                    $zoho_data[$field] = $value;
                }
            }

            if (!empty($lead_id)) {
                $zoho_data['id'] = $lead_id;

                if (count($zoho_data) > 1) { // id + at least one field
                    $response = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/{$module}", [
                        'method' => 'PUT',
                        'headers' => [
                            'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                            'Content-Type' => 'application/json'
                        ],
                        'body' => json_encode(['data' => [$zoho_data]])
                    ]);

                    $message = "$module updated successfully!";
                    $email = '';
                    $payload = ['webhook_data' => $data, "zoho_lead_payload" => $zoho_data];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "lead_updated"); // Store Logs
                }
            } else {

                // Check transient lock to avoid race conditions
                if (get_transient("dpz_lead_lock_$phone")) {
                    $payload = ['webhook_data' => $data];
                    $message = "Lead operation already locked for 35 sec!";
                    $email = $data['contact']['email'] ?? '';
                    $res = ["Duplicate Lead Creation avoided!"];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs
                    return;
                }

                set_transient("dpz_lead_lock_$phone", true, 35); // lock for 35 seconds

                // $zoho_data = $fields;
                $zoho_data['Owner'] = ['id' => '6171402000003444001'];
                $zoho_data['Web_Source'] = "Dialpad";
                $zoho_data['Created_Date'] = jma_get_created_date();
                $zoho_data['Lead_Status'] = 'Not Contacted';

                $res = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/Leads", [
                    'method'  => 'POST',
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                        'Content-Type'  => 'application/json'
                    ],
                    'body' => json_encode(['data' => [$zoho_data]])
                ]);

                // $code      = wp_remote_retrieve_response_code($res);
                $body_json = wp_remote_retrieve_body($res);
                $body      = json_decode($body_json, true);
                $payload = ['webhook_data' => $data];
                $message = "Lead created successfully!";
                $email = $data['contact']['email'] ?? '';
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs
            }
        }


        /**
         * Main handler for Dialpad Hangup events.
         * Logic: Filters duplicates, syncs Lead/Contact, and creates a Call record only if an ID exists.
        */
        function zoho_lead_operation_hangup(array $data, string $phone): void
        {
            /**
             * --- 1. SESSION TRACKING & DUPLICATE PREVENTION ---
             * We identify the "Senior" ID of the call session to prevent multiple legs 
             * (Office, Department, User) from creating duplicate entries in Zoho.
             */
            $parent_id = $data['master_call_id'] 
                        ?? $data['entry_point_call_id'] 
                        ?? $data['call_id'] 
                        ?? wp_generate_uuid4(); // Fallback to UUID if Dialpad IDs are missing

            $lock_key = "dpz_final_lock_" . $parent_id;

            // Check if this specific call interaction was already processed in the last 2 minutes
            if (get_transient($lock_key)) {
                $msg = "Duplicate Suppressed: Interaction $parent_id already handled.";
                $this->log_skipped_event($data, $msg, 'duplicate_avoided', $phone);
                return;
            }
            
            // Set lock immediately to catch near-simultaneous webhooks
            set_transient($lock_key, true, 120);

            /**
             * --- 2. INITIALIZATION & SEARCH ---
             */
            $wp_unique_id = wp_generate_uuid4();
            $access_token = $this->zoho_token();
            $lead_from    = "Dialpad Hangup event";

            // Search for existing Lead first, then Contact
            $module = 'Leads';
            $existing_record = $this->search_zoho_record('Leads', $phone, $access_token);
            
            if (empty($existing_record)) {
                $existing_record = $this->search_zoho_record('Contacts', $phone, $access_token);
                if (!empty($existing_record)) { 
                    $module = 'Contacts'; 
                }
            }

            $lead_id = $existing_record['id'] ?? null;

            /**
             * --- 3. BUSINESS RULES (OUTBOUND & CREATION LOCKS) ---
             */
            // Rule: Don't create new Leads for Outbound calls if no history exists
            if (empty($lead_id) && ($data['direction'] ?? '') === 'outbound') {
                $this->log_skipped_event($data, "Outbound call ignored: No existing Lead/Contact found.", 'outbound_skip', $phone);
                return;
            }

            /**
             * --- 4. PREPARE & SYNC LEAD/CONTACT DATA ---
             */
            $zoho_data = $this->prepare_zoho_lead_data($data, $phone, $existing_record);
            
            if (!empty($lead_id)) {
                /**
                 * CASE: UPDATE EXISTING RECORD
                 */
                $zoho_data['id'] = $lead_id;
                $response = $this->execute_zoho_request($module, 'PUT', $zoho_data, $access_token);
                
                $status = is_wp_error($response) ? 'error_updating' : 'lead_updated';
                $msg = is_wp_error($response) ? "Error updating $module" : "$module updated successfully!";
                
                ck_zoho_crm_object()->insert_zoho_lead_log(
                    ["wp_unique_id" => $wp_unique_id, "zoho_lead_payload" => $zoho_data, 'webhook_data' => $data], 
                    $response, $lead_from, '', $phone, $msg, $status
                );
            } else {
                /**
                 * CASE: CREATE NEW LEAD
                 */
                // Secondary lock based on phone to prevent race conditions on new Lead creation
                if (get_transient("dpz_lead_lock_$phone")) {
                    error_log("[DPZ] Creation Lock active for $phone. Skipping.");
                    return;
                }
                set_transient("dpz_lead_lock_$phone", true, 35);

                $zoho_data['Owner']       = ['id' => '6171402000003444001']; // Default Owner (Santiago Leon)
                $zoho_data['Web_Source']  = "Dialpad";
                $zoho_data['Created_Date'] = jma_get_created_date();
                $zoho_data['Lead_Status'] = 'Not Contacted';

                $response = $this->execute_zoho_request('Leads', 'POST', $zoho_data, $access_token);
                $body     = json_decode(wp_remote_retrieve_body($response), true);
                $lead_id  = $body['data'][0]['details']['id'] ?? null;

                $msg = $lead_id ? "Lead created successfully!" : "Failed to create Lead.";
                ck_zoho_crm_object()->insert_zoho_lead_log(
                    ['webhook_data' => $data, 'payload_data' => $zoho_data], 
                    $response, $lead_from, '', $phone, $msg
                );
            }

            /**
             * --- 5. CREATE CALL RECORD (STRICT RULE) ---
             * We ONLY create the call record if we have a valid Lead/Contact ID (What_Id).
             */
            if (!empty($lead_id)) {
                $call_payload = $this->prepare_zoho_call_data($data, $lead_id, $module);
                $call_res = $this->execute_zoho_request('Calls', 'POST', $call_payload, $access_token);

                $status = is_wp_error($call_res) ? 'call_error' : 'call_created';
                $msg = is_wp_error($call_res) ? "Failed to log Call in Zoho" : "Call updated successfully for $module #$lead_id";

                ck_zoho_crm_object()->insert_zoho_lead_log(
                    ["wp_unique_id" => $wp_unique_id, "zoho_call_payload" => $call_payload, 'webhook_data' => $data], 
                    $call_res, $lead_from, '', $phone, $msg, $status
                );
            } else {
                // Log that Call creation was skipped because no Lead ID was available
                error_log("[DPZ] Call log skipped: No Lead/Contact ID found for phone $phone");
                ck_zoho_crm_object()->insert_zoho_lead_log(
                    ['webhook_data' => $data], 
                    ["error" => "No What_Id available"], 
                    $lead_from, '', $phone, "Call record skipped: No Lead/Contact ID associated.", 'call_skipped'
                );
            }
        }

        /**
         * HELPER: Formats Lead/Contact fields including Subforms.
         */
        private function prepare_zoho_lead_data(array $data, string $phone, array $existing): array
        {
            $name_in = $this->split_name($data['contact']['name'] ?? '');
            $name    = $this->name_with_fallback($name_in, $data['phone'] ?? '');

            $zoho_data = [];
            
            // Core Fields: Only populate if the existing record in Zoho is missing this data
            $core = [
                'First_Name' => $name['first'],
                'Last_Name'  => $name['last'],
                'Email'      => $data['contact']['email'] ?? '',
                'Phone'      => $phone,
                'Custom_Lead_via_dialpad_callrail' => 'Yes',
            ];
            foreach ($core as $f => $v) { 
                if (empty($existing[$f]) && !empty($v)) $zoho_data[$f] = $v; 
            }

            // Call Details: Always synced to the Lead for the latest call context
            $zoho_data['Call_Id1']        = (string) ($data['call_id'] ?? '');
            $zoho_data['Call_State']      = ($data['state'] ?? '') === 'hangup' ? 'Hangup' : ($data['state'] ?? '');
            $zoho_data['Direction']       = ($data['direction'] ?? '') === 'inbound' ? 'Inbound' : 'Outbound';
            $zoho_data['Caller_ID']       = (string) ($data['contact']['id'] ?? '');
            $zoho_data['Caller_Name']     = $data['contact']['name'] ?? '';
            $zoho_data['Caller_Phone']    = $data['contact']['phone'] ?? '';
            $zoho_data['Voicemail_Link']  = $data['voicemail_link'] ?? '';
            $zoho_data['Talk_Time']       = $data['talk_time'] ?? '';
            $zoho_data['Receiver_Name']   = $data['target']['name'] ?? '';
            $zoho_data['External_Number'] = $data['external_number'] ?? '';
            
            // Timezone conversion to America/New_York
            $tz = new DateTimeZone('America/New_York');
            if (!empty($data['date_started'])) $zoho_data['Date_Started'] = (new DateTime('@' . intval($data['date_started'] / 1000)))->setTimezone($tz)->format('c');
            if (!empty($data['date_ended']))   $zoho_data['Date_Ended']   = (new DateTime('@' . intval($data['date_ended'] / 1000)))->setTimezone($tz)->format('c');

            // Subform: Admin Recording URLs
            if (!empty($data['admin_recording_urls'])) {
                $zoho_data['Admin_Recording_Urls'] = array_map(fn($u) => ['Admin_Recording_Url' => $u], $data['admin_recording_urls']);
            }

            // Subform: Detailed Recording Info
            if (!empty($data['recording_details'])) {
                $zoho_data['Recording_Details'] = array_map(fn($r) => [
                    "Recording_ID"       => (string)($r['id'] ?? ''),
                    "Recording_Duration" => $r['duration'] ?? 0,
                    "Recording_URL"      => $r['url'] ?? ''
                ], $data['recording_details']);
            }

            return $zoho_data;
        }

        /**
         * HELPER: Formats the payload for the Zoho CRM Calls module.
         */
        private function prepare_zoho_call_data(array $data, string $lead_id, string $module): array
        {
            $tz = new DateTimeZone('America/New_York');
            $duration_sec = intval(($data['duration'] ?? 0) / 1000);

            $payload = [
                "Subject"                  => "Dialpad " . ucfirst($data['direction'] ?? 'Call'),
                "Call_Type"                => ($data['direction'] ?? '') === 'inbound' ? "Inbound" : "Outbound",
                "Call_Start_Time"          => !empty($data['date_started']) ? (new DateTime('@' . intval($data['date_started'] / 1000)))->setTimezone($tz)->format('c') : date('c'),
                "Call_Duration"            => gmdate("i:s", $duration_sec),
                "Call_Duration_in_seconds" => $duration_sec,
                "Call_Purpose"             => "Prospecting",
                "Call_Result"              => "Interested",
                "Description"              => "Call ended with state: " . ($data['state'] ?? ''),
                "Call_Agenda"              => $data['target']['name'] ?? '',
                '$se_module'               => $module,
            ];

            if($module == 'Leads') {
                $payload['What_Id'] = ["id" => $lead_id,'$se_module' => $module];
            }else{
                $payload['Who_Id'] = ["id" => $lead_id,'$se_module' => $module];
            }

            if (!empty($data['external_number'])) $payload["Dialled_Number"] = $data['external_number'];
            if (!empty($data['contact']['phone']))  $payload["Caller_ID"]    = $data['contact']['phone'];

            // Append recording URLs into the Description for quick access
            if (!empty($data['admin_recording_urls'])) {
                $payload['Description'] .= "\nAdmin Recording URLs: " . implode(", ", $data['admin_recording_urls']);
            }
            if (!empty($data['recording_details'])) {
                foreach ($data['recording_details'] as $rec) {
                    $payload['Description'] .= "\nRecording: " . ($rec['url'] ?? '') . " (Duration: " . ($rec['duration'] ?? 0) . " ms)";
                }
            }

            return $payload;
        }

        /**
         * HELPER: Search Record
         */
        private function search_zoho_record($module, $phone, $token) {
            $res = wp_remote_get(ZOHO_CRM_API_BASE_URL . "/{$module}/search?phone=" . urlencode($phone), [
                'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $token]
            ]);
            if (is_wp_error($res)) return [];
            $body = json_decode(wp_remote_retrieve_body($res), true);
            return $body['data'][0] ?? [];
        }

        /**
         * HELPER: Execute API Request
         */
        private function execute_zoho_request($module, $method, $data, $token) {
            $url = ($module === 'Calls') ? "https://www.zohoapis.com/crm/v8/Calls" : ZOHO_CRM_API_BASE_URL . "/$module";
            return wp_remote_request($url, [
                'method'  => $method,
                'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $token, 'Content-Type' => 'application/json'],
                'body'    => json_encode(['data' => [$data]])
            ]);
        }

        /**
         * HELPER: Logs skipped events to the in-house log table for debugging.
         */
        private function log_skipped_event(array $data, string $message, string $status, string $phone = ''): void {
            if (!$phone) $phone = $this->extract_phone_e164($data) ?? 'No Phone';
            $payload = ['webhook_data' => $data];
            $res = ["status" => "Filtered"];
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, "Dialpad Filter Logic", '', $phone, $message, $status);
        }

        /* function zoho_lead_operation_hangup($data, $phone): void
        {
            $wp_unique_id = wp_generate_uuid4();
            $access_token = $this->zoho_token();
            $lead_from = "Dialpad Hangup event";
            // --- Helper to search Lead/Contact
            $search_module = function ($module, $phone) use ($access_token) {
                $res = wp_remote_get(ZOHO_CRM_API_BASE_URL . "/{$module}/search?phone=" . urlencode($phone), [
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token
                    ]
                ]);
                if (is_wp_error($res)) {
                    return [];
                }
                return json_decode(wp_remote_retrieve_body($res), true);
            };

            // --- Step 1: Search Lead first
            $body = $search_module('Leads', $phone);
            $module = 'Leads';
            $lead_id = $body['data'][0]['id'] ?? null;
            $existing = $body['data'][0] ?? [];

            // --- Step 2: If not found → search Contacts
            if (empty($lead_id)) {
                $body = $search_module('Contacts', $phone);
                $lead_id = $body['data'][0]['id'] ?? null;
                $existing = $body['data'][0] ?? [];
                if (!empty($lead_id)) {
                    $module = 'Contacts';
                }
            }

            // Rule : Don't create Lead if the call is outbound and do not have any previous history.
            if (empty($lead_id) && isset($data['direction']) && $data['direction'] == 'outbound') {
                $payload = ['webhook_data' => $data];
                $message = "Lead operation ignored for the outbound call!";
                $email = $data['contact']['email'] ?? '';
                $res = ["Outbound Call without previous history!"];
                $status = 'lead_creation_skipped';
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message, $status); // Store Logs
                return;
            }

            // $created_date = get_date_from_gmt(current_time('mysql'), 'c');
            $name_in = $this->split_name($data['contact']['name'] ?? '');
            $name = $this->name_with_fallback($name_in, $data['phone'] ?? '');

            // Core fields
            $core_fields = [
                'First_Name' => $name['first'],
                'Last_Name' => $name['last'],
                'Email' => $data['contact']['email'] ?? '',
                'Phone' => $phone,
                'Custom_Lead_via_dialpad_callrail' => 'Yes',
                // 'Created_Date'                => $created_date,
            ];

            // Call-specific custom fields
            $call_fields = [
                'Call_Id1' => (string) ($data['call_id'] ?? ''),
                'Call_State' => ($data['state'] ?? '') === 'hangup' ? 'Hangup' : ($data['state'] ?? ''),
                'Direction' => ($data['direction'] ?? '') === 'inbound' ? 'Inbound' : 'Outbound',
                'Caller_ID' => (string) ($data['contact']['id'] ?? ''),
                'Caller_Name' => $data['contact']['name'] ?? '',
                'Caller_Phone' => $data['contact']['phone'] ?? '',
                'Voicemail_Link' => $data['voicemail_link'] ?? '',
                'Date_Started' => !empty($data['date_started'])
                    ? (new DateTime('@' . intval($data['date_started'] / 1000)))
                    ->setTimezone(new DateTimeZone('America/New_York'))
                    ->format('c')
                    : '',
                'Date_Ended' => !empty($data['date_ended'])
                    ? (new DateTime('@' . intval($data['date_ended'] / 1000)))
                    ->setTimezone(new DateTimeZone('America/New_York'))
                    ->format('c')
                    : '',
                'Talk_Time' => $data['talk_time'] ?? '',
                'Receiver_Name' => $data['target']['name'] ?? '',
                'External_Number' => $data['external_number'] ?? ''
            ];


            // Merge core fields (only if empty)
            foreach ($core_fields as $field => $value) {
                if (empty($existing[$field]) && !empty($value)) {
                    $zoho_data[$field] = $value;
                }
            }

            // Call-specific fields: always update
            foreach ($call_fields as $field => $value) {
                if (!empty($value)) {
                    $zoho_data[$field] = $value;
                }
            }

            // Subform: Admin Recording URLs
            if (!empty($data['admin_recording_urls'])) {
                $zoho_data['Admin_Recording_Urls'] = array_map(function ($url) {
                    return ['Admin_Recording_Url' => $url];
                }, $data['admin_recording_urls']);
            }

            // Subform: Recording Details
            if (!empty($data['recording_details'])) {
                $zoho_data['Recording_Details'] = array_map(function ($rec) {
                    return [
                        "Recording_ID" => (string) ($rec['id'] ?? ''),
                        "Recording_Duration" => $rec['duration'] ?? 0,
                        "Recording_URL" => $rec['url'] ?? ''
                    ];
                }, $data['recording_details']);
            }

            // --- Step 3: Update Lead/Contact (core + call fields)
            if (!empty($lead_id)) {
                $zoho_data['id'] = $lead_id;

                // if (empty($lead_id)) {
                //     $zoho_data['Owner'] = !empty($data['target']['email'])
                //         ? ['email' => $data['target']['email']]
                //         : ['id' => '6171402000003444001']; // Santiago Leon (fallback if email empty)
                // }

                // Update Lead/Contact
                if (count($zoho_data) > 1) {
                    $response = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/{$module}", [
                        'method' => 'PUT',
                        'headers' => [
                            'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                            'Content-Type' => 'application/json'
                        ],
                        'body' => json_encode(['data' => [$zoho_data]])
                    ]);

                    $message = "$module updated successfully!";
                    $email = '';
                    $payload = ["wp_unique_id" => $wp_unique_id, "zoho_lead_payload" => $zoho_data, 'webhook_data' => $data,];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "lead_updated"); // Store Logs
                }

                // print_r($abcd );die;
            } else {

                // Check transient lock to avoid race conditions
                if (get_transient("dpz_lead_lock_$phone")) {
                    $payload = ['webhook_data' => $data];
                    $message = "Lead operation already locked for 35 sec!";
                    $email = $data['contact']['email'] ?? '';
                    $res = ["Duplicate avoided"];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs
                    return;
                }

                set_transient("dpz_lead_lock_$phone", true, 35); // lock for 35 seconds

                // $zoho_data = $fields;
                $zoho_data['Owner'] = ['id' => '6171402000003444001'];
                $zoho_data['Web_Source'] = "Dialpad";
                $zoho_data['Created_Date'] = date('c', current_time('timestamp'));
                $zoho_data['Lead_Status'] = 'Not Contacted';

                $res = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/Leads", [
                    'method'  => 'POST',
                    'headers' => [
                        'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                        'Content-Type'  => 'application/json'
                    ],
                    'body' => json_encode(['data' => [$zoho_data]])
                ]);

                // $code      = wp_remote_retrieve_response_code($res);
                $body_json = wp_remote_retrieve_body($res);
                $body      = json_decode($body_json, true);

                $lead_id = $body['data'][0]['details']['id'] ?? null;

                $payload = ['webhook_data' => $data, 'payload_data' => $zoho_data];
                $message = "Lead created successfully!";
                $email = $data['contact']['email'] ?? '';
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

            }

            // --- Step 4: Always create a Calls record
            $call_payload = [
                "Subject" => "Dialpad " . ucfirst($data['direction'] ?? 'Call'),
                "Call_Type" => ($data['direction'] ?? '') === 'inbound' ? "Inbound" : "Outbound",
                // "Call_Start_Time" => !empty($data['date_started']) ? date('c', intval(value: $data['date_started'] / 1000)) : date('c'),
                "Call_Start_Time" => !empty($data['date_started'])
                    ? (new DateTime('@' . intval($data['date_started'] / 1000)))
                    ->setTimezone(new DateTimeZone('America/New_York'))
                    ->format('c')
                    : '',
                "Call_Duration" => gmdate("i:s", intval(($data['duration'] ?? 0) / 1000)),
                "Call_Duration_in_seconds" => intval(($data['duration'] ?? 0) / 1000),
                "Call_Purpose" => "Prospecting",
                "Call_Result" => "Interested",
                "Description" => "Call ended with state: " . ($data['state'] ?? ''),
                "Call_Agenda" => $data['target']['name'] ?? '',
            ];

            if (!empty($lead_id) && !empty($module)) {
                $call_payload["What_Id"] = [
                    "id" => $lead_id,
                    "module" => $module,
                ];
                $call_payload["se_module"] = $module;
            }

            if (!empty($data['external_number'])) {
                $call_payload["Dialled_Number"] = $data['external_number'];
            }
            if (!empty($data['contact']['phone'])) {
                $call_payload["Caller_ID"] = $data['contact']['phone'];
            }

            if (!empty($data['admin_recording_urls'])) {
                $call_payload['Description'] .= "\nAdmin Recording URLs: " . implode(", ", $data['admin_recording_urls']);
            }
            if (!empty($data['recording_details'])) {
                foreach ($data['recording_details'] as $rec) {
                    $call_payload['Description'] .= "\nRecording: " . ($rec['url'] ?? '') . " (Duration: " . ($rec['duration'] ?? 0) . " ms)";
                }
            }

            $response = wp_remote_request("https://www.zohoapis.com/crm/v8/Calls", [
                'method' => 'POST',
                'headers' => [
                    'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                    'Content-Type' => 'application/json'
                ],
                'body' => json_encode(['data' => [$call_payload]])
            ]);

            $message = "Call updated successfully for the Lead #$lead_id !";
            $email = '';
            $payload = ["wp_unique_id" => $wp_unique_id, "zoho_call_payload" => $call_payload, 'webhook_data' => $data];
            $call_log_from = "Dialpad Hangup event";
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $call_log_from, $email, $phone, $message); // Store Logs

            // --- Step 5: Log everything
            // $this->log_webhook_data([
            //     'lead_or_contact_module' => $module,
            //     'lead_or_contact_id'     => $lead_id,
            //     'lead_contact_payload'   => $zoho_data ?? [],
            //     'call_payload'           => $call_payload
            // ]);
        } */

        // shubham

        /* =======================
   * FLOWS
   * ======================= */


        // Ringing → Inbound: update existing Lead OR CREATE new Lead if missing; then ensure Contact (phone-only)
        private function flow_ringing(array $event): void
        {
            $c = $this->contact_from_event($event);
            $phone = (string) ($c['phone'] ?? '');
            if ($phone === '') return;

            //
            // Skip duplicates: only process the first (entry point) webhook
            if (!empty($event['entry_point_call_id'])) {
                return;
            }


            // Just log the data here, do not run the function $this->zoho_lead_operation_ringing($event, $phone);
            $message = 'Lead Creation did not initiated!';
            $email = '';
            $lead_from = 'Dialpad Ringing Event';
            $payload = [
                "webhook_data" => $event,
            ];
            $res = ['Developer Intentionally did not trigger Lead Creation API from the website on this DialPad event to avoid duplicacy of lead because Hang up event will create the Lead.'];
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

            // $this->zoho_lead_operation_ringing($event, $phone);
        }

        // Missed → Inbound: update Lead if found (no creation), ensure Contact
        private function flow_missed(array $event): void
        {
            $c = $this->contact_from_event($event);
            $phone = (string) ($c['phone'] ?? '');
            if ($phone === '') return;

            // Just log the data here, do not run the function $this->zoho_lead_operation_missed($event, $phone);
            $message = 'Lead Creation did not initiated!';
            $email = '';
            $lead_from = 'Dialpad Missed Event';
            $payload = [
                "webhook_data" => $event,
            ];
            $res = ['Developer Intentionally did not trigger Lead Creation API from the website on this DialPad event to avoid duplicacy of lead because Hang up event will create the Lead.'];
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

            // $this->zoho_lead_operation_missed($event, $phone);
        }

        // Connected → Inbound: write agent details to Contact
        private function flow_connected(array $event): void
        {
            $c = $this->contact_from_event($event);
            $phone = (string) ($c['phone'] ?? '');
            if ($phone === '') return;

            // Just log the data here, do not run the function $this->zoho_lead_operation_connected($event, $phone);
            $message = 'Lead Creation did not initiated!';
            $email = '';
            $lead_from = 'Dialpad Connected Event';
            $payload = [
                "webhook_data" => $event,
            ];
            $res = ['Developer Intentionally did not trigger Lead Creation API from the website on this DialPad event to avoid duplicacy of lead because Hang up event will create the Lead.'];
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

            // $this->zoho_lead_operation_connected($event, $phone);
        }

        // Hangup → Inbound: add Note with call details (create minimal Contact if needed)
        // private function flow_hangup(array $event): void
        // {

        //     $c = $this->contact_from_event($event);
        //     $phone = (string) ($c['phone'] ?? '');
        //     if ($phone === '') return;

        //     $this->zoho_lead_operation_hangup($event, $phone);
        // }
        
        private function flow_hangup(array $event): void
        {
            $target_type   = $event['target']['type'] ?? '';
            $has_voicemail = !empty($event['voicemail_link']);
            $talk_time     = intval($event['talk_time'] ?? 0);
            $call_id       = $event['call_id'] ?? 'N/A';
            $target_name   = $event['target']['name'] ?? 'Unknown';

            // 1. Filter: Non-human legs (Office/Department) skip karein agar voicemail nahi hai
            if ($target_type !== 'user' && !$has_voicemail) {
                $message = "Skipping non-user hangup leg (Type: $target_type)";
                error_log("[DPZ] $message | Call ID: $call_id");
                
                // In-house log for visibility
                $this->log_skipped_event($event, $message, 'leg_skipped');
                return;
            }

            // 2. Filter: Missed Ringing attempts (Talk time 0) skip karein
            if ($target_type === 'user' && $talk_time === 0 && !$has_voicemail) {
                $message = "Skipping zero talk-time user leg for agent: $target_name";
                error_log("[DPZ] $message | Call ID: $call_id");
                
                $this->log_skipped_event($event, $message, 'leg_skipped');
                return;
            }

            $c = $this->contact_from_event($event);
            $phone = (string) ($c['phone'] ?? '');
            if ($phone === '') return;

            $this->zoho_lead_operation_hangup($event, $phone);
        }

        // // Helper function to keep logs consistent
        // private function log_skipped_event($data, $message, $status) {
        //     $phone = $this->extract_phone_e164($data) ?? 'No Phone';
        //     $payload = ['webhook_data' => $data];
        //     $res = ["Status" => "Event Filtered Out"];
        //     ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, "Dialpad Filter Logic", '', $phone, $message, $status);
        // }

        public function create_dialpad_zoho_lead_log($zoho_lead_id, $phone)
        {
            global $wpdb;
            $table = $wpdb->prefix . 'dialpad_zoho_leads_log';

            if (empty($zoho_lead_id) || empty($phone)) {
                return false;
            }

            $wpdb->insert(
                $table,
                [
                    'lead_id' => (string) $zoho_lead_id,
                    'phone' => $phone,
                    'created_at' => current_time('mysql')
                ],
                ['%s', '%s', '%s']
            );

            if ($wpdb->last_error) {
                error_log('Insert failed: ' . $wpdb->last_error);
                return false;
            }

            return (string) $zoho_lead_id;
        }
    }

    /* bootstrap */
    DPZ_Dialpad_Zoho_Webhooks::boot();

endif;
