/* jQuery(document).ready(function($) {
    
    // Helper: Get cookie
    function getCookie(name) {
        let value = `; ${document.cookie}`;
        let parts = value.split(`; ${name}=`);
        if (parts.length === 2) return parts.pop().split(';').shift();
    }

    // Helper: Set cookie
    function setCookie(name, value, days) {
        if (!value) return;
        let d = new Date();
        d.setTime(d.getTime() + (days * 24 * 60 * 60 * 1000));
        let expires = "expires=" + d.toUTCString();
        document.cookie = name + "=" + value + ";" + expires + ";path=/";
    }

    // ✅ Ensure wp_analytics_session exists
    function generateUUID() {
        // RFC4122 version 4 compliant UUID
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
            var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
        });
    }

    var sessionId = getCookie('wp_analytics_session');
    if (!sessionId) {
        sessionId = generateUUID();
        setCookie('wp_analytics_session', sessionId, 30); // 30 days
    }

    // ✅ Your existing UTM + cookie logic continues below
    function getUrlParameter(name) {
        name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
        var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
        var results = regex.exec(location.search);
        return results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
    }

    var utmParams = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'adgroup', 'network', 'device', 'placement'];

    utmParams.forEach(function(param) {
        var value = getUrlParameter(param);
        if (value) {
            setCookie(param, value, 30);
        }
    });

    if (!getCookie("landing_page")) {
        setCookie("landing_page", window.location.pathname, 30);
    }

    if (!getCookie("landing_page_url")) {
        setCookie("landing_page_url", window.location.href, 30);
    }

    if (!getCookie("utm_source")) {
        var ref = document.referrer;
        var source = "Direct";
        if (ref.indexOf("google.") !== -1) {
            source = "Organic Google";
        } else if (ref.indexOf("facebook.com") !== -1) {
            source = "Facebook";
        }
        setCookie("utm_source", source, 30);
    }
}); */
