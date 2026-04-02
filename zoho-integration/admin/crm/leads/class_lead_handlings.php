<?php

/**
 * @class    Zoho CRM Leads
 * @category Class
 * @author   RAKESHH PAWAR
 * */
class ZohoCrmLeads
{
    protected static $_instance = null;
    public $organization_id, $api_domain, $account_domain, $client_id, $client_secret, $redirect_uri;
    public $grant_token, $access_token, $refresh_token, $ck_zoho_config, $zoho_object, $santiago_leon_owner_id, $utm_to_zoho_source;
    public static function get_instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance; 
    }

    public function __construct()
    {
        $this->ck_zoho_config = ck_zoho_api_integration()->ck_zoho_config;
        $this->client_id =  $this->ck_zoho_config['client_id'];
        $this->client_secret =  $this->ck_zoho_config['client_secret'];
        $this->grant_token = $this->ck_zoho_config['grant_token'];
        $this->organization_id = $this->ck_zoho_config['crm_organization_id'];
        $this->santiago_leon_owner_id = '6171402000003444001';
        // $this->organization_id = '849184445'; //$this->ck_zoho_config['organization_id'];
        $this->include_modules();
        $this->hooks();
        $this->zoho_object = ck_zoho_api_integration();
    }

    function include_modules()
    {
        require_once 'dialpad_leads.php';
        require_once 'callrail_leads.php';
    }

    function hooks() {

    }

    /* ==========================================================================
       CORE BUSINESS LOGIC
       ========================================================================== */


    
    /**
     * Handles standard Contact Form submissions
     */
    function send_to_zoho_crm($entry, $form)
    {
        $access_token = $this->zoho_object->get_access_token();
        $email = rgar($entry, '3');
        $phone = rgar($entry, '4');
        $lead_from = 'Website Contact Form';
        $lead_id = null;
        $lead_found = false;
        $contact_found = false;
        $response = null;
        $message = '';
        $payload = [];


        // 1. Check for existing Contact first
        $contact = $this->search_record('Contacts', 'email', $email);
        if ($contact) return; // Exit if already a customer

        // 2. Check for Lead (Email or Phone)
        $lead = $this->search_record('Leads', 'email', $email);
        if (!$lead) $lead = $this->search_record('Leads', 'phone', $phone);


        // UTM values from cookies
        $incoming_utm = $_COOKIE['utm_source'] ?? '';
        $log_payload = [
            'Name' => trim(rgar($entry, '1.3') . ' ' . rgar($entry, '1.6')),
            'Email' => $email,
            'Phone' => $phone,
            'Lead_Source' => $incoming_utm,
            'Custom_Lead_via_dialpad_callrail' => 'Yes',
            'Created_Date' => get_date_from_gmt(gmdate('Y-m-d H:i:s'), 'c'),
            'UTM_Source' => $incoming_utm,
            'UTM_Medium' => $_COOKIE['utm_medium'] ?? '',
            'UTM_Term' => $_COOKIE['utm_term'] ?? '',
            'UTM_Campaign' => $_COOKIE['utm_campaign'] ?? '',
            'UTM_Content' => $_COOKIE['utm_content'] ?? '',
            'G_clid' => $_COOKIE['gclid'] ?? '',
            'Landing_Page_URL_1' => $_COOKIE['landing_page_url'] ?? '',
            'FBclid' => $_COOKIE['fbclid'] ?? '',
            'Website_Session_ID' => $_COOKIE['wp_analytics_session'] ?? ''
        ];

        // 🔹 Step 1: Check in Contacts (by email only)
        if (!empty($email)) {
            $endpoint = ZOHO_CRM_API_BASE_URL . "/Contacts";
            $contact_response = wp_remote_get($endpoint . "/search?email=" . urlencode($email), [
                'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token]
            ]);

            $contact_body = !is_wp_error($contact_response) ? json_decode(wp_remote_retrieve_body($contact_response), true) : null;
            if (!empty($contact_body['data'][0])) {
                return; // Skip if contact found
            }
        }

        // 🔹 Step 2: Search Leads by email
        if (!empty($email)) {
            $endpoint = ZOHO_CRM_API_BASE_URL . "/Leads";
            $response = wp_remote_get($endpoint . "/search?email=" . urlencode($email), [
                'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token]
            ]);

            $body = !is_wp_error($response) ? json_decode(wp_remote_retrieve_body($response), true) : null;
            if (!empty($body['data'][0])) {
                $lead_id = $body['data'][0]['id'];
                $lead_found = true;
                $existing_utm = $body['data'][0]['Utm_Source'] ?? '';
                $utm_diff = !empty($incoming_utm) && $incoming_utm !== $existing_utm;

                // Create DialPad_Logs entry if UTM changed
                if ($utm_diff) {
                    $this->log_dialpad_entry_to_zoho($log_payload, $lead_id);
                    $message = "Lead found (UTM changed) → DialPad_Logs created. ID: $lead_id";
                } else {
                    $message = "Lead found (UTM unchanged) → No log created. ID: $lead_id";
                }

                $payload = ['email' => $email, 'phone' => $phone];
                $this->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, 'lead_generation');
                return;
            }
        }

        // 🔹 Step 3: Search Leads by phone
        if (!$lead_found && !empty($phone)) {
            $endpoint = ZOHO_CRM_API_BASE_URL . "/Leads";
            $response = wp_remote_get($endpoint . "/search?phone=" . urlencode($phone), [
                'headers' => ['Authorization' => 'Zoho-oauthtoken ' . $access_token]
            ]);

            $body = !is_wp_error($response) ? json_decode(wp_remote_retrieve_body($response), true) : null;
            if (!empty($body['data'][0])) {
                $lead_id = $body['data'][0]['id'];
                $lead_found = true;
                $existing_utm = $body['data'][0]['Utm_Source'] ?? '';
                $utm_diff = !empty($incoming_utm) && $incoming_utm !== $existing_utm;

                if ($utm_diff) {
                    $this->log_dialpad_entry_to_zoho($log_payload, $lead_id);
                    $message = "Lead found by phone (UTM changed) → DialPad_Logs created. ID: $lead_id";
                } else {
                    $message = "Lead found by phone (UTM unchanged) → No log created. ID: $lead_id";
                }

                $payload = ['phone' => $phone];
                $this->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, 'lead_generation');
                return;
            }
        }

        // 🔹 Step 4: No lead → Create new
        $created_date = get_date_from_gmt(gmdate('Y-m-d H:i:s'), 'c');
        $payload = [
            'First_Name' => rgar($entry, '1.3'),
            'Last_Name' => rgar($entry, '1.6'),
            'Email' => $email,
            'Phone' => $phone,
            'Company' => rgar($entry, '5'),
            'Description' => rgar($entry, '11'),
            'Web_Source' => $lead_from,
            'Lead_Source' => $incoming_utm,
            'Utm_Source' => $incoming_utm,
            'Utm_Campaign' => $_COOKIE['utm_campaign'] ?? '',
            'Utm_Medium' => $_COOKIE['utm_medium'] ?? '',
            'Utm_Term' => $_COOKIE['utm_term'] ?? '',
            'Google_Click_Identifier' => $_COOKIE['gclid'] ?? '',
            'Website_Session_ID' => $_COOKIE['wp_analytics_session'] ?? '',
            'Fbclid' => $_COOKIE['fbclid'] ?? '',
            'Landing_Page_Url' => $_COOKIE['landing_page'] ?? '',
            'Landing_Page_URL_1' => $_COOKIE['landing_page_url'] ?? '',
            'Utm_Content' => $_COOKIE['utm_content'] ?? '',
            'Created_Date' => $created_date,
            'Lead_Status' => 'Not Contacted',
            'Owner' => [
                "id" => $this->santiago_leon_owner_id,
            ]
        ];

        $leadData = ['data' => [$payload]];
        // $endpoint = ZOHO_CRM_API_BASE_URL . "/Leads";
        $module = 'Leads';
        $response = wp_remote_post(ZOHO_CRM_API_BASE_URL . "/{$module}", [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($leadData)
        ]);

        if (!is_wp_error($response)) {
            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            $lead_id = $response_body['data'][0]['details']['id'] ?? null;
            $message = "Lead created successfully! Lead ID: $lead_id";

            if ($lead_id) {
                // Always log new lead
                $this->log_dialpad_entry_to_zoho($log_payload, $lead_id);
            }
        } else {
            $message = $response->get_error_message();
        }

        $this->insert_zoho_lead_log($payload, $response, $lead_from, $email, $phone, $message, 'lead_generation');
    }


    private function build_log_payload($entry, $created_date)
    {
        return [
            'Name'                 => trim($entry->first_name . ' ' . $entry->last_name),
            'Phone'                => $entry->phone_number,
            'Email'                => $entry->email,
            'Lead_Source'          => $entry->utm_source ?? '',
            'Custom_Lead_via_dialpad_callrail' => 'Yes',
            'Created_Date'         => $created_date,
            'UTM_Source'           => $entry->utm_source ?? '',
            'UTM_Medium'           => $entry->utm_medium ?? '',
            'UTM_Term'             => $entry->utm_term ?? '',
            'UTM_Campaign'         => $entry->utm_campaign ?? '',
            'UTM_Content'          => $entry->utm_content ?? '',
            'G_clid'               => $entry->gclid ?? '',
            'Landing_Page_URL_1'   => $entry->landing_page_url ?? '',
            'FBclid'               => $entry->fbclid ?? '',
            'Website_Session_ID'   => $entry->wp_analytics_session ?? ''
        ];
    }

    

    private function zohoGet($endpoint) {
        return wp_remote_get($endpoint, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token()
            ]
        ]);
    }

    private function zohoPost($endpoint, $data) {
        return wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type'  => 'application/json'
            ],
            'body' => wp_json_encode(['data' => [$data]])
        ]);
    }

    private function zohoPut($endpoint, $data) {
        return wp_remote_request($endpoint, [
            'method' => 'PUT',
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $this->zoho_object->get_access_token(),
                'Content-Type'  => 'application/json'
            ],
            'body' => wp_json_encode(['data' => [$data]])
        ]);
    }



    /**
     * UNIVERSAL SEARCH HELPER
     * Searches for a record in a specific module by a specific key (email/phone).
     */
    public function search_record($module, $criteria_key, $value) {
        if (empty($value)) return null;

        $access_token = $this->zoho_object->get_access_token();
        $endpoint = ZOHO_CRM_API_BASE_URL . "/{$module}/search?{$criteria_key}=" . urlencode($value);

        $response = wp_remote_get($endpoint, [
            'headers' => ['Authorization' => "Zoho-oauthtoken {$access_token}"]
        ]);

        if (is_wp_error($response)) return null;

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return (!empty($body['data'][0])) ? $body['data'][0] : null;
    }

    /**
     * UNIVERSAL LOGGING TO CUSTOM MODULE (DialPad_Logs)
     */
    public function log_to_zoho_custom_module($payload, $lead_id = null, $contact_id = null) {
        $access_token = $this->zoho_object->get_access_token();
        
        if ($lead_id)    $payload['Lead'] = ['id' => $lead_id];
        if ($contact_id) $payload['Contact'] = ['id' => $contact_id];

        // Sanitize Landing Page URL
        if (!empty($payload['Landing_Page_URL_1'])) {
            $payload['Landing_Page_URL_1'] = preg_replace('/\s+/', '', $payload['Landing_Page_URL_1']);
            if (!filter_var($payload['Landing_Page_URL_1'], FILTER_VALIDATE_URL)) {
                unset($payload['Landing_Page_URL_1']);
            }
        }

        return wp_remote_post(ZOHO_CRM_API_BASE_URL . "/DialPad_Logs", [
            'headers' => [
                'Authorization' => 'Zoho-oauthtoken ' . $access_token,
                'Content-Type'  => 'application/json'
            ],
            'body' => json_encode(['data' => [$payload]])
        ]);
    }


} // Class ends 

function ck_zoho_crm_leads_object()
{
    return ZohoCrmLeads::get_instance();
}
ck_zoho_crm_leads_object();
