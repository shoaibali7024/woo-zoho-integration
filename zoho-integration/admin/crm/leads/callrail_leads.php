<?php

class CallRail_Webhook
{
    protected static $_instance = null;
    public static function get_instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_rest_endpoint']);

    }

    /**
     * Register the REST API endpoint
     */
    public function register_rest_endpoint()
    {
        register_rest_route('callrail/v1', '/lead', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_webhook'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Webhook handler for CallRail
     */
    public function handle_webhook(WP_REST_Request $request)
    {
        $data = $request->get_json_params();
        $lead_from = "CallRail Event";
        $crm = ck_zoho_crm_object();
        $access_token = ck_zoho_api_integration()->get_access_token();
        // Always log incoming webhook
        $this->log_webhook_data(['incoming' => $data]);

        if (empty($data['customer_phone_number'])) {
            $this->log_webhook_data(['error' => 'Missing customer_phone_number']);
            return new WP_REST_Response(['error' => 'Missing customer_phone_number'], 400);
        }

        // // Search Leads first
        // $body     = $search_module('Leads', $phone);
        $module   = 'Leads';
        $email = $data['contact']['email'] ?? '';
        $phone = $data['customer_phone_number']; 
        // $lead_id  = $body['data'][0]['id'] ?? null;
        // $existing = $body['data'][0] ?? [];

        $contact = $crm->searchZohoRecord('Leads', 'phone', $phone, $access_token);
        $lead_id  = $contact['id'] ?? null;
        $existing = $contact ?? [];

        // If not found, check Contacts
        if (empty($lead_id)) {

            $contact = $crm->searchZohoRecord('Contacts', 'phone', $phone, $access_token);
            $lead_id  = $contact['id'] ?? null;
            $existing = $contact ?? [];

            // $body     = $search_module('Contacts', $phone);
            // $lead_id  = $body['data'][0]['id'] ?? null;
            // $existing = $body['data'][0] ?? [];
            if (!empty($lead_id)) {
                $module = 'Contacts';
            }
        }

        // Rule : Don't create Lead if the call is outbound and do not have any previous history.
        if (empty($lead_id) && isset($data['call_type']) && $data['call_type'] == 'abandoned') {
            $payload = ['webhook_data' => $data];
            $message = "Lead operation ignored for the abandoned call!";
            $res = ["Abandoned Call without previous history!"];
            $status = 'lead_creation_skipped';
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message, $status); // Store Logs
            return new WP_REST_Response(['status' => 'skipped'], 200);;
        }

        $created_date = jma_get_created_date();

        // Handle GCLID / GBRAID (priority gclid)
        $gclid  = $this->getTouchValue($data, 'gclid');
        $gbraid = $this->getTouchValue($data, 'gbraid');

        $googleClickId = !empty($gclid) ? $gclid : $gbraid;

         /*----- Lead Source & last touch source (start) ------*/

         // Construct Lead_Source as "utm_source / utm_medium"
        $utm_source = empty($this->getTouchValue($data, 'utm_source')) ? $this->getTouchValue($data, 'source') : $this->getTouchValue($data, 'utm_source');
        $utm_medium = empty($this->getTouchValue($data, 'utm_medium')) ? $this->getTouchValue($data, 'medium') : $this->getTouchValue($data, 'utm_medium');

        $lead_source = $utm_source;
        if (!empty($utm_source) && !empty($utm_medium)) {
            $lead_source = $utm_source . '  ' . $utm_medium;
        }

        $last_touch_utm_source = empty($this->getTouchValue($data, 'utm_source', 'last_touch')) ? $this->getTouchValue($data, 'source', 'last_touch') : $this->getTouchValue($data, 'utm_source', 'last_touch');
        $last_touch_utm_medium = empty($this->getTouchValue($data, 'utm_medium', 'last_touch')) ? $this->getTouchValue($data, 'medium', 'last_touch') : $this->getTouchValue($data, 'utm_medium', 'last_touch');

        $last_lead_source = $last_touch_utm_source;
        if (!empty($last_touch_utm_source) && !empty($last_touch_utm_medium)) {
            $last_lead_source = $last_touch_utm_source . '  ' . $last_touch_utm_medium;
        }

        $lead_source = empty($lead_source) ? ($this->getTouchValue($data, 'source') ?? '') : $lead_source;

        /*----- Lead Source & last touch source (end) ------*/
        $utm_source = empty($this->getTouchValue($data, 'utm_source')) ? $this->getTouchValue($data, 'source') : $this->getTouchValue($data, 'utm_source');

        $utm_medium = empty($this->getTouchValue($data, 'utm_medium')) ? $this->getTouchValue($data, 'medium') : $this->getTouchValue($data, 'utm_medium');
        $utm_campaign = empty($this->getTouchValue($data, 'utm_campaign')) ? $this->getTouchValue($data, 'campaign') : $this->getTouchValue($data, 'utm_campaign');

        $fields = [
            'City'                         => $data['customer_city'] ?? '',
            'Country'                      => $data['customer_country'] ?? '',
            'State'                        => $data['customer_state'] ?? '',
            'Phone'                        => $phone,
            'Lead_Source'                  => $lead_source,
            'Last_Touch_Source'            => $last_lead_source,
            'Custom_Lead_via_dialpad_callrail' => 'Yes',
            'Website_Session_ID'           => $data['custom']['wp_analytics_session'] ?? '', 
            'Created_Date'                 => $created_date,
            'Utm_Source'                   => $utm_source,
            'Utm_Medium'                   => $utm_medium,
            'Utm_Content'                  => $this->getTouchValue($data, 'utm_content'),
            'Utm_Term'                     => $this->getTouchValue($data, 'utm_term'),
            'Utm_Campaign'                 => $utm_campaign,
            'Google_Click_Identifier'      => $googleClickId,
            'GBRAID'                       => $this->getTouchValue($data, 'gbraid'),
            'WBRAID'                       => $this->getTouchValue($data, 'wbraid'),
            'msclkid'                      => $this->getTouchValue($data, 'msclkid'),
            'Landing_Page_URL_1'           => $this->getTouchValue($data, 'landing'),
            'Fbclid'                       => $this->getTouchValue($data, 'fbclid') ?? ''
        ];

        if (!empty($fields['Landing_Page_URL_1'])) {
            // Remove unwanted spaces
            $fields['Landing_Page_URL_1'] = preg_replace('/\s+/', '', $fields['Landing_Page_URL_1']);

            // Optional: validate
            if (!filter_var($fields['Landing_Page_URL_1'], FILTER_VALIDATE_URL)) {
                error_log("Invalid Landing_Page_URL_1: " . $fields['Landing_Page_URL_1']);
                unset($fields['Landing_Page_URL_1']); // drop it if invalid
            }
        }

        // --- Build update payload
        $zoho_data = [];

        $utm_source = empty($this->getTouchValue($data, 'utm_source')) ? $this->getTouchValue($data, 'source') : $this->getTouchValue($data, 'utm_source');
        $fbclid = $this->getTouchValue($data, 'fbclid') ?? '';

        if (!empty($lead_id)) {
            $zoho_data['id'] = $lead_id;

            // mark whether existing lead has UTM already
            $existing_utm_source = $existing['Lead_Source'] ?? '';
            $has_existing_utm = !empty($existing_utm_source);

            if(!$has_existing_utm){

                // list of UTM‑related fields we treat specially
                $utm_fields = [
                    'Utm_Source',
                    'Utm_Medium',
                    'Utm_Content',
                    'Utm_Term',
                    'Utm_Campaign',
                    'Google_Click_Identifier',
                    'Landing_Page_URL_1',
                    'Fbclid'
                ];

                foreach ($fields as $field => $value) {
                    // Skip empty values
                    if (empty($value)) {
                        continue;
                    }

                    // if this is a UTM‑related field and lead already had UTM → skip
                    if ($has_existing_utm && in_array($field, $utm_fields, true)) {
                        continue;
                    }

                    // Update only if the field is empty
                    if (empty($existing[$field])) {
                        $zoho_data[$field] = $value;
                    }
                }

                // $owner_id = jma_get_owner_id($utm_source, $fbclid);
                // $zoho_data['Owner'] = ['id' => $owner_id];

                // Send update if there’s something to update
                if (count($zoho_data) > 1) {
                    $res = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/{$module}", [
                        'method'  => 'PUT',
                        'headers' => [
                            'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                            'Content-Type'  => 'application/json'
                        ],
                        'body' => json_encode(['data' => [$zoho_data]])
                    ]);

                    $message = "$module updated successfully!";
                    $email = $data['contact']['email'] ?? '';
                    $payload = ['webhook_data' => $data, "lead_payloads" => $zoho_data];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message, "lead_updated"); // Store Logs
                }

            } else {
                $message = "$module already has UTM data!";
                $email = $data['contact']['email'] ?? '';
                $payload = ['webhook_data' => $data, "lead_payloads" => $zoho_data];
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message, "lead_updated"); // Store Logs
            }

        } else {

                
            // --- CHANGE 2: Creation Lock to prevent simultaneous Lead creation ---
            // if (get_transient("dpz_lead_lock_$phone")) {
            //     // If a lock exists, wait 3 seconds and try one last search before giving up
            //     sleep(6);
                
            //     $contact = $crm->searchZohoRecord('Leads', 'phone', $phone, $access_token);
                
            //     if (!empty($contact['id'])) {
            //         // Log that we found the lead after waiting and are restarting for an UPDATE
            //         $message = "Race Condition Detected: Lead found for $phone after 2s sleep. Restarting to update existing Lead: " . $contact['id'];
            //         $crm->insert_zoho_lead_log(['webhook_data' => $data], ['status' => 'rerouted'], $lead_from, $email, $phone, $message, 'lead_creation_rerouted');

            //         // Lead was just created by Dialpad, restart logic to UPDATE it instead
            //         return $this->handle_webhook($request); 
            //     }

            //     // Log that we are skipping because the lock is still active and no lead was found yet
            //     $message = "Lead creation skipped: Lock 'dpz_lead_lock' is active for $phone and no record found after retry.";
            //     $crm->insert_zoho_lead_log(['webhook_data' => $data], ['status' => 'skipped'], $lead_from, $email, $phone, $message, 'lead_creation_skipped');

            //     return new WP_REST_Response(['status' => 'skipped_due_to_lock'], 200);
            // }

            // // Set the lock for 40 seconds to claim this phone number for creation
            // set_transient("dpz_lead_lock_$phone", true, 40);

            // --- CHANGE 2: Creation Lock with Polling Retry ---
            if (get_transient("dpz_lead_lock_$phone")) {
                $max_retries = 5; // Total 10 seconds wait
                $retry_count = 0;
                $found_lead = null;

                while ($retry_count < $max_retries) {
                    sleep(2); // Wait 2 seconds per loop
                    $retry_count++;

                    // Try to find the lead again
                    $search = $crm->searchZohoRecord('Leads', 'phone', $phone, $access_token);
                    if (!empty($search['id'])) {
                        $found_lead = $search;
                        break; // Exit loop early if found
                    }
                }

                if ($found_lead) {
                    $message = "Race Condition Resolved: Lead found for $phone after " . ($retry_count * 2) . "s polling. Rerouting to update Lead: " . $found_lead['id'];
                    $crm->insert_zoho_lead_log(['webhook_data' => $data], ['status' => 'rerouted'], $lead_from, $email, $phone, $message, 'lead_creation_rerouted');

                    // Lead found, now restart the function to perform an UPDATE
                    return $this->handle_webhook($request); 
                }

                // Final check of the 'last_created_lead' transient as a last resort
                $transient_id = get_transient("last_created_lead_$phone");
                if ($transient_id) {
                    $message = "Race Condition Resolved via Transient: ID $transient_id found after polling.";
                    $crm->insert_zoho_lead_log(['webhook_data' => $data], ['status' => 'rerouted_via_transient'], $lead_from, $email, $phone, $message, 'lead_creation_rerouted');
                    return $this->handle_webhook($request);
                }

                // If we still haven't found it, log a warning but don't skip yet
                $message = "Lead creation warning: Lock active for $phone but no record found after 10s. Forcing fallback search.";
                $crm->insert_zoho_lead_log(['webhook_data' => $data], ['status' => 'polling_timeout'], $lead_from, $email, $phone, $message, 'polling_timeout');
                
                // If the lock is still there but no lead is found after 10s, 
                // the other process might have crashed. We proceed to create the lead as a fallback.
            }

            // Set the lock for 40 seconds to claim this phone number
            set_transient("dpz_lead_lock_$phone", true, 40);

            // No existing record → Create new lead
            $name_in = $this->split_name($data['customer_name'] ?? '');
            $name = $this->name_with_fallback($name_in, $data['phone'] ?? '');
            $zoho_data = $fields;
            $zoho_data['First_Name'] = $name['first'];
            $zoho_data['Last_Name'] = $name['last'];
            $owner_id = jma_get_owner_id($utm_source, $fbclid);
            $zoho_data['Owner'] = ['id' => $owner_id];
            $zoho_data['Web_Source'] = $lead_from;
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

            $code      = wp_remote_retrieve_response_code($res);
            $body_json = wp_remote_retrieve_body($res);
            $body      = json_decode($body_json, true);

            $lead_id = $body['data'][0]['details']['id'] ?? null;

            $payload = ['webhook_data' => $data, "lead_payloads" => $zoho_data]; 
            $message = "Lead created successfully!";
            $email = $data['contact']['email'] ?? '';
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $res, $lead_from, $email, $phone, $message); // Store Logs

            if ($code === 201 && $lead_id) {
                // $this->create_dialpad_zoho_lead_log((string)$lead_id, $phone);
            }
        }

        if ($module === 'Leads') {
            $record_type = 'lead';
            $record_id = $lead_id;
        } elseif ($module === 'Contacts') {
            $record_type = 'contact';
            $record_id = $lead_id;
        }

        if(isset($data['milestones']) && is_array($data['milestones'])){
            if(!empty($data['milestones'])){
                $incoming_last_touch = empty($this->getTouchValue($data, 'utm_source', 'last_touch')) ? $this->getTouchValue($data, 'source', 'last_touch') : $this->getTouchValue($data, 'utm_source', 'last_touch');
                // Get last logged UTM source from Zoho (string)
                $last_logged_source = $crm->get_latest_dialpad_utm($record_type, $record_id) ?? '';
                if ($incoming_last_touch && $incoming_last_touch !== $last_logged_source) {
                    foreach($data['milestones'] as $key => $value){
                        if($key == 'lead_created'){
                            continue;
                        }
                        
                        $this->create_visit_log_from_callrail($record_id,$record_type, $data, $res, $zoho_data, $lead_from, $key);
                    }
                }else{
                    $message = "DialPad_Logs could not updated because either last touch already exists in CRM or incoming last touch is blank!";
                    $payload = ['webhook_data' => $data, "incoming_last_touch" => $incoming_last_touch,'last_logged_source'=>$last_logged_source];
                    $response = [];
                    ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "DialPad_Logs"); // Store Logs
                }
            }else{
                $message = "DialPad_Logs could not be updated because no touchpoints found for this $record_type : $record_id";
                $payload = ['webhook_data' => $data, "incoming_last_touch" => $incoming_last_touch,'last_logged_source'=>$last_logged_source];
                $response = [];
                ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "DialPad_Logs"); // Store Logs
            }
        }else{
            $message = "No Touch Points: DialPad_Logs could not be updated because no touchpoints set for this $record_type : $record_id";
            $payload = ['webhook_data' => $data, "incoming_last_touch" => $incoming_last_touch,'last_logged_source'=>$last_logged_source];
            $response = [];
            ck_zoho_crm_object()->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, "DialPad_Logs"); // Store Logs
        }

        return new WP_REST_Response(['status' => 'success'], 200);
        
    }

    public function create_visit_log_from_callrail($record_id, $module, $data, $lead_response, $zoho_data, $lead_from, $key = 'last_touch', $comman_payload = []){
 
        $access_token = ck_zoho_api_integration()->get_access_token();
        // Handle GCLID / GBRAID for CustomModule4
        $cm4_gclid  = $this->getTouchValue($data, 'gclid', $key);
        $cm4_gbraid = $this->getTouchValue($data, 'gbraid', $key);
        $cm4_clickId = !empty($cm4_gclid) ? $cm4_gclid : '';
        $phone = $data['customer_phone_number']; 
        $created_date = jma_get_created_date();
        $utm_source = empty($this->getTouchValue($data, 'utm_source', $key)) ? $this->getTouchValue($data, 'source', $key) : $this->getTouchValue($data, 'utm_source', $key);
        $utm_medium = empty($this->getTouchValue($data, 'utm_medium', $key)) ? $this->getTouchValue($data, 'medium', $key) : $this->getTouchValue($data, 'utm_medium', $key);
        $utm_campaign = empty($this->getTouchValue($data, 'utm_campaign', $key)) ? $this->getTouchValue($data, 'campaign', $key) : $this->getTouchValue($data, 'utm_campaign', $key);

        $lead_source = $utm_source;
        if (!empty($utm_source) && !empty($utm_medium)) {
            $lead_source = $utm_source . '  ' . $utm_medium;
        }

        // --- Build CustomModule4 payload (always new log row)
        $CustomModule4_data = [
            'Name'                         => $data['customer_name'] ?? '',
            'Email'                        => $data['contact']['email'] ?? '',
            'Phone'                        => $phone,
            'Lead_Source'                  => $lead_source,
            'Custom_Lead_via_dialpad_callrail' => 'Yes',
            'Created_Date'                 => $created_date,
            'UTM_Source'                   => $utm_source,
            'UTM_Medium'                   => $utm_medium,
            'UTM_Content'                  => $this->getTouchValue($data, 'utm_content', $key),
            'UTM_Term'                     => $this->getTouchValue($data, 'utm_term', $key),
            'UTM_Campaign'                 => $utm_campaign,
            'msclkid'                      => $this->getTouchValue($data, 'msclkid'),
            'G_clid'                       => $cm4_clickId,
            'GBRAID'                       => $cm4_gbraid ?? '',
            'Time_Visited'                 => $this->getTouchValue($data, 'event_date', $key),
            'Landing_Page_URL_1'           => $this->getTouchValue($data, 'landing', $key),
            'FBclid'                       => $this->getTouchValue($data, 'fbclid', $key),
            'Website_Session_ID'           => $data['custom']['wp_analytics_session'] ?? '',
        ];

        if (!empty($CustomModule4_data['Landing_Page_URL_1'])) {
            // Remove unwanted spaces
            $CustomModule4_data['Landing_Page_URL_1'] = preg_replace('/\s+/', '', $CustomModule4_data['Landing_Page_URL_1']);

            // Optional: validate
            if (!filter_var($CustomModule4_data['Landing_Page_URL_1'], FILTER_VALIDATE_URL)) {
                error_log("Invalid Landing_Page_URL_1: " . $CustomModule4_data['Landing_Page_URL_1']);
                unset($CustomModule4_data['Landing_Page_URL_1']); // drop it if invalid
            }
        }

        // Attach Lead/Contact lookup references
        if ($module === 'lead') {
            $CustomModule4_data['Lead'] = ['id' => $record_id];
        } elseif ($module === 'contact') {
            $CustomModule4_data['Contacts'] = ['id' => $record_id];
        }

        // Always create CustomModule4 log entry
        $DialPad_Logs_res = wp_remote_request(ZOHO_CRM_API_BASE_URL . "/DialPad_Logs", [
            'method'  => 'POST',
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type'  => 'application/json'
            ],
            'body' => json_encode(['data' => [$CustomModule4_data]])
        ]);

        // Log final payload
        $this->log_webhook_data([
            'lead_payload'       => $zoho_data,
            'zoho_result'        => $lead_response ?? null,
            'custommodule4_data' => $CustomModule4_data,
            'dialpad_logs_res'   => $DialPad_Logs_res ?? null
        ]);

        $message = 'Visit log created for the '.$module.' : '.$record_id;
        $email = $CustomModule4_data['Email'] ?? '';
        $phone = $CustomModule4_data['Phone'] ?? '';
        $payload = ['webhook_data' => $data, "zoho_dialpad_logs_payload" => $CustomModule4_data];
        ck_zoho_crm_object()->insert_zoho_lead_log($payload, $DialPad_Logs_res, $lead_from, $email, $phone, $message, "DialPad_Logs"); // Store Logs
    }


    /**
     * Log all webhook data to file (always)
     */
    private function log_webhook_data($data)
    {
        $log_file = WP_CONTENT_DIR . '/callrail-webhook-log.txt';
        $timestamp = date('Y-m-d H:i:s');
        $log_entry = "[$timestamp] " . print_r($data, true) . "\n\n";
        file_put_contents($log_file, $log_entry, FILE_APPEND);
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

    function getTouchValue($data, $key, $flag = null)
    {
        // 1. Identify the milestone array
        $milestones = isset($data['milestones']) ? $data['milestones'] : null;
        if (!$milestones) {
            return '';
        }

        // 2. Select the specific touchpoint based on the flag
        $touchpoint = ($flag === 'last_touch') ? ($milestones['last_touch'] ?? null) : ($milestones['first_touch'] ?? null);

        if (empty($touchpoint) || !is_array($touchpoint)) {
            return '';
        }

        /**
         * RULE 1: Priority Search in landing_page_url_params
         * We check here first for specific UTMs, GCLIDs, etc.
         */
        if (!empty($touchpoint['landing_page_url_params']) && is_array($touchpoint['landing_page_url_params'])) {
            $params = $touchpoint['landing_page_url_params'];
            if (isset($params[$key]) && $params[$key] !== '') {
                return $params[$key];
            }
        }

        /**
         * RULE 2: Fallback to Direct Key in the touchpoint
         * If the key (like 'landing') isn't in params, grab it from the root of the touchpoint.
         */
        if (isset($touchpoint[$key]) && $touchpoint[$key] !== '') {
            return $touchpoint[$key];
        }

        /* It is being commented because it is creating confusion and also in most of the cases it will not have the value at root level of payload, the value in this is either in first_touch or last_touch array, example :- in the contact 6171402000050279359, first touch was direct and last touch was google cpc, but the top-level gclid was in the last touch. So to avoid confusion and to make sure we are getting the value from right place we are commenting this below part but if in future we find that there are some values which are coming at root level of payload then we can uncomment this part. */

        /**
         * RULE 3: Final fallback to top-level webhook data
         * Checking the root of the payload.
         */
        // if (isset($data[$key]) && $data[$key] !== '') {
        //     return $data[$key];
        // }

        return '';
    }
}

// new CallRail_Webhook();

function ck_callrail_leads_object()
{
    return CallRail_Webhook::get_instance();
}
ck_callrail_leads_object();
