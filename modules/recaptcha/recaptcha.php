<?php
    require_once INCLUDES_DIR."/class/Captcha.php";

    /**
     * Class: ReCaptcha
     * Protects user registration with Google reCAPTCHA v3 (invisible, score-based).
     *
     * Keys come from https://www.google.com/recaptcha/admin (choose "Score based (v3)")
     * and are entered under Settings → reCAPTCHA. Registration checks also need
     * "Enable Recaptcha" under Settings → Users.
     */
    class ReCaptcha extends Modules {
        public function __init() {
            global $captchaHooks;
            $captchaHooks[] = "ReCaptchaCaptcha";
        }

        static function __install() {
            $config = Config::current();
            $config->set("recaptcha_site_key", "");
            $config->set("recaptcha_secret_key", "");
            $config->set("recaptcha_min_score", 0.5);
        }

        static function __uninstall($confirm) {
            $config = Config::current();
            $config->remove("recaptcha_site_key");
            $config->remove("recaptcha_secret_key");
            $config->remove("recaptcha_min_score");
        }

        # Adds the widget to registration forms that call trigger.call("user_register").
        public function user_register() {
            return Config::current()->enable_recaptcha ? ReCaptchaCaptcha::getCaptcha() : "";
        }

        static function settings_nav($navs) {
            if (Visitor::current()->group->can("change_settings"))
                $navs["recaptcha_settings"] = array("title" => __("reCAPTCHA", "recaptcha"));

            return $navs;
        }

        static function admin_recaptcha_settings($admin) {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $admin->display("recaptcha_settings",
                                       array("recaptcha_configured" => ReCaptchaCaptcha::configured(),
                                             "recaptcha_has_secret" => (string) Config::current()->recaptcha_secret_key !== ""));

            if (!isset($_POST['hash']) or $_POST['hash'] != Config::current()->secure_hashkey)
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $score = (float) fallback($_POST['recaptcha_min_score'], 0.5);
            $set = array($config->set("recaptcha_site_key", trim($_POST['recaptcha_site_key'])),
                         $config->set("recaptcha_min_score", min(1.0, max(0.0, $score))));

            # The secret is never shown again; an empty field keeps the saved one.
            if (trim(fallback($_POST['recaptcha_secret_key'], "")) !== "")
                $set[] = $config->set("recaptcha_secret_key", trim($_POST['recaptcha_secret_key']));
            elseif (!empty($_POST['recaptcha_clear_secret']))
                $set[] = $config->set("recaptcha_secret_key", "");

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=recaptcha_settings");
        }
    }

    class ReCaptchaCaptcha implements Captcha {
        const ACTION = "register";
        const VERIFY_URL = "https://www.google.com/recaptcha/api/siteverify";

        static function configured() {
            $config = Config::current();
            return (string) $config->recaptcha_site_key !== "" and (string) $config->recaptcha_secret_key !== "";
        }

        /**
         * Function: getCaptcha
         * Returns a hidden token field plus the script that fills it on submit.
         */
        static function getCaptcha() {
            if (!self::configured())
                return "";

            $key = htmlspecialchars(Config::current()->recaptcha_site_key, ENT_QUOTES, "UTF-8");
            $key_js = json_encode((string) Config::current()->recaptcha_site_key);
            $action = self::ACTION;

            return <<<HTML
<input type="hidden" name="g-recaptcha-response" class="chyrp-recaptcha" data-action="$action" value="" />
<script src="https://www.google.com/recaptcha/api.js?render=$key" async defer></script>
<script>
(function () {
    if (window.chyrpRecaptcha) return;
    window.chyrpRecaptcha = true;
    // Fetch a fresh token when the form is submitted (tokens expire after two minutes).
    document.addEventListener("submit", function (event) {
        var form = event.target, field = form.querySelector("input.chyrp-recaptcha");
        if (!field || form.getAttribute("data-recaptcha-ready")) return;
        event.preventDefault();
        var submitter = event.submitter;
        // Re-submit on the next tick: browsers ignore a submit requested while
        // this submit event is still being dispatched.
        var send = function (token) {
            setTimeout(function () {
                field.value = token || "";
                form.setAttribute("data-recaptcha-ready", "1");
                if (form.requestSubmit) form.requestSubmit(submitter); else form.submit();
                form.removeAttribute("data-recaptcha-ready");
            }, 0);
        };
        if (!window.grecaptcha) return send("");
        grecaptcha.ready(function () {
            grecaptcha.execute($key_js, { action: field.getAttribute("data-action") }).then(send, function () { send(""); });
        });
    }, true);
})();
</script>
HTML;
        }

        /**
         * Function: verifyCaptcha
         * Asks Google to verify the submitted token; fails closed if it can't.
         */
        static function verifyCaptcha() {
            if (!self::configured())
                return true; # Not set up yet; the settings page says so.

            $token = isset($_POST['g-recaptcha-response']) ? (string) $_POST['g-recaptcha-response'] : "";
            if ($token === "")
                return false;

            $config = Config::current();
            $response = self::siteverify($config->recaptcha_secret_key, $token, $_SERVER['REMOTE_ADDR']);
            return self::accept($response, self::ACTION, (float) $config->recaptcha_min_score);
        }

        /**
         * Function: accept
         * Decides on a decoded siteverify response.
         */
        static function accept($response, $action, $min_score) {
            if (!is_array($response) or empty($response["success"]))
                return false;

            if (!isset($response["action"]) or $response["action"] !== $action)
                return false;

            return isset($response["score"]) and (float) $response["score"] >= $min_score;
        }

        /**
         * Function: siteverify
         * POSTs to Google's siteverify endpoint. Returns the decoded JSON, or null on failure.
         */
        static function siteverify($secret, $token, $remote_ip = null) {
            $fields = array("secret" => $secret, "response" => $token);
            if (!empty($remote_ip))
                $fields["remoteip"] = $remote_ip;

            $body = http_build_query($fields);

            if (function_exists("curl_init")) {
                $curl = curl_init(self::VERIFY_URL);
                curl_setopt_array($curl, array(CURLOPT_POST => true,
                                               CURLOPT_POSTFIELDS => $body,
                                               CURLOPT_RETURNTRANSFER => true,
                                               CURLOPT_CONNECTTIMEOUT => 5,
                                               CURLOPT_TIMEOUT => 10));
                $result = curl_exec($curl);
                curl_close($curl);
            } else {
                $context = stream_context_create(array("http" => array("method" => "POST",
                                                                       "header" => "Content-Type: application/x-www-form-urlencoded\r\n",
                                                                       "content" => $body,
                                                                       "timeout" => 10)));
                $result = @file_get_contents(self::VERIFY_URL, false, $context);
            }

            if (!is_string($result) or $result === "")
                return null;

            $decoded = json_decode($result, true);
            return is_array($decoded) ? $decoded : null;
        }
    }
