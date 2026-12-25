<?php
/**
 * Plugin Name: DigiDecor Client Desk
 * Description: سامانه حساب مشتریان DigiDecor3D؛ ثبت‌نام و ورود با موبایل، تأیید پیامکی و مدیریت پروفایل.
 * Version: 1.0.3
 * Author: DigiDecor3D
 * Text Domain: digidecor-client-desk
 */
if (!defined('ABSPATH')) exit;

final class DigiDecor_Client_Desk {
    const VERSION = '1.0.3';
    const OPT = 'ddcd_settings';
    const NONCE = 'ddcd_frontend';
    private static $instance = null;
    public static function instance() { if (self::$instance === null) self::$instance = new self(); return self::$instance; }
    private function __construct() {
        register_activation_hook(__FILE__, [$this, 'activate']);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'maybe_create_account_page'], 20);
        add_shortcode('ddcd_account', [$this, 'shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        foreach (['send_otp','verify_register','login_password','login_otp','reset_password','update_profile','change_phone'] as $action) {
            add_action('wp_ajax_ddcd_'.$action, [$this, $action]);
            add_action('wp_ajax_nopriv_ddcd_'.$action, [$this, $action]);
        }
    }
    public function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = $wpdb->prefix . 'ddcd_otp';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            phone varchar(20) NOT NULL,
            purpose varchar(24) NOT NULL,
            code_hash varchar(255) NOT NULL,
            expires_at datetime NOT NULL,
            attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY phone_purpose (phone,purpose),
            KEY expires_at (expires_at)
        ) {$charset};");
        if (!get_option(self::OPT)) add_option(self::OPT, ['api_url'=>'https://api.iranpayamak.com/ws/v1/sms/pattern','pattern_code'=>'MIGH4jAz1A','line_number'=>'90008361','otp_ttl'=>120]);
        $this->create_account_page();
    }
    /** Create the customer account page once; never overwrite an existing page. */
    public function maybe_create_account_page() {
        if (!get_option('ddcd_account_page_id')) $this->create_account_page();
    }
    private function create_account_page() {
        $existing_id = absint(get_option('ddcd_account_page_id'));
        if ($existing_id && get_post($existing_id)) return $existing_id;
        $page = get_page_by_path('hesab-karbari', OBJECT, 'page');
        if ($page) {
            if (has_shortcode($page->post_content, 'ddcd_account')) {
                update_option('ddcd_account_page_id', $page->ID);
                return $page->ID;
            }
            return 0; // Do not alter a page that belongs to the site owner.
        }
        $id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'حساب کاربری',
            'post_name' => 'hesab-karbari',
            'post_content' => '[ddcd_account]',
            'comment_status' => 'closed',
        ], true);
        if (!is_wp_error($id) && $id) {
            update_option('ddcd_account_page_id', (int) $id);
            return (int) $id;
        }
        return 0;
    }
    private function settings() { return wp_parse_args(get_option(self::OPT, []), ['api_url'=>'https://api.iranpayamak.com/ws/v1/sms/pattern','api_key'=>'','pattern_code'=>'MIGH4jAz1A','line_number'=>'90008361','otp_ttl'=>120]); }
    public function admin_menu() { add_options_page('DigiDecor Client Desk','DigiDecor Client Desk','manage_options','ddcd-settings',[$this,'settings_page']); }
    public function register_settings() { register_setting('ddcd_settings_group', self::OPT, [$this,'sanitize_settings']); }
    public function sanitize_settings($input) {
        $old = $this->settings();
        return [
            'api_url' => esc_url_raw($input['api_url'] ?? $old['api_url']),
            'api_key' => sanitize_text_field($input['api_key'] ?? $old['api_key']),
            'pattern_code' => sanitize_text_field($input['pattern_code'] ?? $old['pattern_code']),
            'line_number' => sanitize_text_field($input['line_number'] ?? $old['line_number']),
            'otp_ttl' => min(600, max(60, absint($input['otp_ttl'] ?? 120))),
        ];
    }
    public function settings_page() {
        if (!current_user_can('manage_options')) return;
        $s=$this->settings(); ?>
        <div class="wrap"><h1>DigiDecor Client Desk</h1><p>تنظیمات اتصال پیامک و اعتبار کد یک‌بارمصرف. کلید API فقط در این بخش وارد شود و در گفتگو یا کد سایت قرار نگیرد.</p>
        <?php $account_id = absint(get_option('ddcd_account_page_id')); if ($account_id && get_post($account_id)) : ?><div class="notice notice-success inline"><p>صفحه حساب کاربری آماده است: <a href="<?php echo esc_url(get_permalink($account_id)); ?>" target="_blank" rel="noopener">مشاهده صفحه حساب کاربری</a></p></div><?php else : ?><div class="notice notice-warning inline"><p>صفحه حساب کاربری خودکار ساخته نشد؛ یک صفحه بسازید و کد <code>[ddcd_account]</code> را داخل آن قرار دهید.</p></div><?php endif; ?>
        <p>امکانات این نسخه: ثبت‌نام با تأیید موبایل، ورود با رمز یا کد پیامکی، بازیابی رمز و ویرایش اطلاعات پایه حساب.</p>
        <form method="post" action="options.php"><?php settings_fields('ddcd_settings_group'); ?>
        <table class="form-table"><tr><th>آدرس API پترن</th><td><input class="regular-text" type="url" name="<?php echo esc_attr(self::OPT); ?>[api_url]" value="<?php echo esc_attr($s['api_url']); ?>"></td></tr>
        <tr><th>کلید API</th><td><input class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr(self::OPT); ?>[api_key]" value="<?php echo esc_attr($s['api_key']); ?>"><p class="description">کلید را در این گفتگو ارسال نکنید. دسترسی API را به ارسال پترن محدود کنید.</p></td></tr>
        <tr><th>شناسه پترن تأییدشده</th><td><input class="regular-text" name="<?php echo esc_attr(self::OPT); ?>[pattern_code]" value="<?php echo esc_attr($s['pattern_code']); ?>"></td></tr>
        <tr><th>شماره خط خدماتی</th><td><input class="regular-text" name="<?php echo esc_attr(self::OPT); ?>[line_number]" value="<?php echo esc_attr($s['line_number']); ?>"></td></tr>
        <tr><th>اعتبار کد (ثانیه)</th><td><input type="number" min="60" max="600" name="<?php echo esc_attr(self::OPT); ?>[otp_ttl]" value="<?php echo esc_attr($s['otp_ttl']); ?>"></td></tr></table><?php submit_button('ذخیره تنظیمات'); ?></form></div><?php
    }
    public function assets() {
        if (!is_singular()) return;
        global $post; if (!$post || !has_shortcode($post->post_content, 'ddcd_account')) return;
        wp_enqueue_style('ddcd-style', plugins_url('assets/account.css', __FILE__), [], self::VERSION);
        wp_enqueue_script('ddcd-script', plugins_url('assets/account.js', __FILE__), ['jquery'], self::VERSION, true);
        wp_localize_script('ddcd-script','DDCD',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce(self::NONCE)]);
    }
    public function shortcode() {
        ob_start(); ?>
        <section class="ddcd" dir="rtl"><div class="ddcd-shell">
        <header class="ddcd-head"><span class="ddcd-kicker">DIGIDECOR3D</span><h2><?php echo is_user_logged_in() ? 'حساب کاربری شما' : 'ورود به حساب کاربری'; ?></h2><p><?php echo is_user_logged_in() ? 'اطلاعات حساب خود را مدیریت کنید.' : 'برای ادامه و ثبت درخواست طراحی وارد حساب خود شوید.'; ?></p></header>
        <div class="ddcd-message" role="status" aria-live="polite"></div>
        <?php if (!is_user_logged_in()): ?>
          <div class="ddcd-panel" data-panel="login">
            <form data-action="login_password" class="ddcd-login-form">
              <label for="ddcd-login-phone">شماره موبایل</label><input id="ddcd-login-phone" name="phone" inputmode="tel" autocomplete="tel" placeholder="09xxxxxxxxx" required>
              <label for="ddcd-login-password">رمز عبور</label><input id="ddcd-login-password" type="password" name="password" autocomplete="current-password" required>
              <button class="ddcd-submit">ورود</button>
            </form>
            <div class="ddcd-login-links"><a href="#ddcd-register" data-show-panel="register">ثبت‌نام نکرده‌اید؟ ایجاد حساب کاربری</a><a href="#ddcd-otp" data-show-panel="otp">ورود با کد یک‌بارمصرف</a><a href="#ddcd-reset" data-show-panel="reset" class="ddcd-forgot" hidden>رمز عبور را فراموش کرده‌اید؟ بازیابی رمز</a></div>
          </div>
          <div class="ddcd-panel" data-panel="register" hidden>
            <div class="ddcd-panel-title"><h3>ایجاد حساب کاربری</h3><a href="#ddcd-login" data-show-panel="login">بازگشت به ورود</a></div>
            <form data-action="send_otp" data-purpose="register">
              <label>نام</label><input name="first_name" autocomplete="given-name" placeholder="نام" required>
              <label>نام خانوادگی</label><input name="last_name" autocomplete="family-name" placeholder="نام خانوادگی" required>
              <label>شماره موبایل</label><input name="phone" inputmode="tel" autocomplete="tel" placeholder="09xxxxxxxxx" required>
              <label>رمز عبور</label><input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="حداقل ۸ کاراکتر" required>
              <div class="ddcd-code-wrap" hidden><label>کد تأیید پیامکی</label><input name="code" inputmode="numeric" maxlength="6" placeholder="کد ۶ رقمی"></div>
              <button class="ddcd-submit">ارسال کد تأیید</button><button type="button" class="ddcd-verify" data-verify="verify_register" hidden>تأیید و ایجاد حساب</button>
            </form>
          </div>
          <div class="ddcd-panel" data-panel="otp" hidden>
            <div class="ddcd-panel-title"><h3>ورود با کد یک‌بارمصرف</h3><a href="#ddcd-login" data-show-panel="login">بازگشت به ورود</a></div>
            <form data-action="send_otp" data-purpose="login"><label>شماره موبایل</label><input name="phone" inputmode="tel" placeholder="09xxxxxxxxx" required><div class="ddcd-code-wrap" hidden><label>کد پیامکی</label><input name="code" inputmode="numeric" maxlength="6" placeholder="کد ۶ رقمی"></div><button class="ddcd-submit">ارسال کد ورود</button><button type="button" class="ddcd-verify" data-verify="login_otp" hidden>تأیید و ورود</button></form>
          </div>
          <div class="ddcd-panel" data-panel="reset" hidden>
            <div class="ddcd-panel-title"><h3>بازیابی رمز عبور</h3><a href="#ddcd-login" data-show-panel="login">بازگشت به ورود</a></div>
            <form data-action="send_otp" data-purpose="reset"><label>شماره موبایل ثبت‌شده</label><input name="phone" inputmode="tel" placeholder="09xxxxxxxxx" required><div class="ddcd-code-wrap" hidden><label>کد بازیابی</label><input name="code" inputmode="numeric" maxlength="6" placeholder="کد ۶ رقمی"><label>رمز عبور جدید</label><input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="حداقل ۸ کاراکتر"></div><button class="ddcd-submit">ارسال کد بازیابی</button><button type="button" class="ddcd-verify" data-verify="reset_password" hidden>تعیین رمز جدید</button></form>
          </div>
        <?php else: $u=wp_get_current_user(); ?>
          <div class="ddcd-profile"><p class="ddcd-welcome">خوش آمدید، <?php echo esc_html($u->display_name); ?></p><form data-action="update_profile"><label>نام</label><input name="first_name" value="<?php echo esc_attr(get_user_meta($u->ID,'first_name',true)); ?>" required><label>نام خانوادگی</label><input name="last_name" value="<?php echo esc_attr(get_user_meta($u->ID,'last_name',true)); ?>" required><label>ایمیل (اختیاری)</label><input name="email" type="email" value="<?php echo esc_attr($u->user_email); ?>"><button class="ddcd-submit">ذخیره تغییرات</button></form>
          <form data-action="send_otp" data-purpose="change_phone" class="ddcd-phone-change"><h4>تغییر شماره موبایل</h4><label>شماره موبایل جدید</label><input name="phone" inputmode="tel" placeholder="09xxxxxxxxx" required><div class="ddcd-code-wrap" hidden><label>کد تأیید</label><input name="code" inputmode="numeric" maxlength="6" placeholder="کد پیامکی"></div><button class="ddcd-submit ddcd-secondary">ارسال کد برای شماره جدید</button><button type="button" class="ddcd-verify" data-verify="change_phone" hidden>تأیید شماره جدید</button></form><a class="ddcd-logout" href="<?php echo esc_url(wp_logout_url(get_permalink())); ?>">خروج از حساب</a></div>
        <?php endif; ?>
        </div></section><?php return ob_get_clean();
    }
    private function json_error($message,$status=400) { wp_send_json_error(['message'=>$message],$status); }
    private function guard() { if (!check_ajax_referer(self::NONCE,'nonce',false)) $this->json_error('نشست شما منقضی شده است. صفحه را تازه‌سازی کنید.',403); }
    private function phone($raw) {
        $p = preg_replace('/[^0-9۰-۹٠-٩+]/u','',(string)$raw);
        $p = strtr($p,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $p = preg_replace('/\D/','',$p);
        if (strpos($p,'0098')===0) $p='0'.substr($p,4); elseif (strpos($p,'98')===0) $p='0'.substr($p,2);
        return preg_match('/^09[0-9]{9}$/',$p) ? $p : '';
    }
    private function rate_limit($phone,$purpose) {
        $key='ddcd_rl_'.md5($phone.'|'.$purpose); $n=(int)get_transient($key);
        if ($n>=4) $this->json_error('تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.',429);
        set_transient($key,$n+1,10*MINUTE_IN_SECONDS);
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ik='ddcd_ip_'.md5($ip.'|'.$purpose); $in=(int)get_transient($ik);
        if ($in>=12) $this->json_error('تعداد درخواست‌ها از این اتصال بیش از حد مجاز است.',429);
        set_transient($ik,$in+1,10*MINUTE_IN_SECONDS);
    }
    private function user_by_phone($phone) {
        $user=get_user_by('login',$phone); if ($user) return $user;
        $ids=get_users(['meta_key'=>'ddcd_phone','meta_value'=>$phone,'number'=>1,'fields'=>'ID']);
        return !empty($ids) ? get_user_by('id',(int)$ids[0]) : false;
    }
    public function send_otp() {
        $this->guard(); $phone=$this->phone($_POST['phone']??''); $purpose=sanitize_key($_POST['purpose']??'');
        if (!$phone || !in_array($purpose,['register','reset','login','change_phone'],true)) $this->json_error('شماره موبایل یا نوع درخواست معتبر نیست.');
        $exists=$this->user_by_phone($phone);
        if ($purpose==='register' && $exists) $this->json_error('برای این شماره قبلاً حساب ساخته شده است.');
        if ($purpose==='change_phone' && !is_user_logged_in()) $this->json_error('برای تغییر شماره ابتدا وارد حساب شوید.',401);
        if ($purpose==='change_phone' && $exists) $this->json_error('این شماره قبلاً به حساب دیگری اختصاص دارد.');
        if ($purpose==='change_phone' && $phone===get_user_meta(get_current_user_id(),'ddcd_phone',true)) $this->json_error('این شماره با شماره فعلی یکسان است.');
        if (in_array($purpose,['reset','login'],true) && !$exists) $this->json_error('اطلاعات واردشده معتبر نیست.');
        $this->rate_limit($phone,$purpose);
        $code=(string)random_int(100000,999999); $s=$this->settings();
        if (empty($s['api_key']) || empty($s['pattern_code']) || empty($s['api_url'])) $this->json_error('اتصال پیامک هنوز در تنظیمات سایت کامل نشده است.',503);
        $payload=['code'=>$s['pattern_code'],'attributes'=>['code'=>$code],'recipient'=>$phone,'line_number'=>$s['line_number'],'number_format'=>'english'];
        $response=wp_remote_post($s['api_url'],['timeout'=>20,'headers'=>['Api-Key'=>$s['api_key'],'Accept'=>'application/json','Idempotency-Key'=>wp_generate_uuid4(),'Content-Type'=>'application/json'],'body'=>wp_json_encode($payload),'data_format'=>'body']);
        if (is_wp_error($response)) { error_log('DDCD SMS transport error: '.$response->get_error_code()); $this->json_error('ارسال پیامک انجام نشد. کمی بعد دوباره تلاش کنید.',502); }
        $http=(int)wp_remote_retrieve_response_code($response);
        $raw_body=wp_remote_retrieve_body($response);
        $body=json_decode($raw_body,true);
        // The provider may return different successful 2xx responses or a non-JSON/empty body.
        // Treat transport-level 2xx as accepted unless the JSON body explicitly reports failure.
        $provider_failed=($http<200 || $http>=300);
        if (is_array($body)) {
            if (array_key_exists('success',$body) && $body['success']===false) $provider_failed=true;
            if (isset($body['status']) && is_string($body['status']) && in_array(strtolower($body['status']),['error','failed','failure','rejected'],true)) $provider_failed=true;
        }
        if ($provider_failed) {
            error_log('DDCD SMS provider rejected request; HTTP '.$http);
            $this->json_error('ارسال پیامک از طرف سرویس تأیید نشد. لطفاً کمی بعد دوباره تلاش کنید.',502);
        }
        global $wpdb; $table=$wpdb->prefix.'ddcd_otp';
        $wpdb->delete($table,['phone'=>$phone,'purpose'=>$purpose]);
        $wpdb->insert($table,['phone'=>$phone,'purpose'=>$purpose,'code_hash'=>wp_hash_password($code),'expires_at'=>gmdate('Y-m-d H:i:s',time()+absint($s['otp_ttl'])),'attempts'=>0,'created_at'=>current_time('mysql',true)]);
        wp_send_json_success(['message'=>'کد تأیید ارسال شد.']);
    }
    private function consume_code($phone,$purpose,$code) {
        global $wpdb; $table=$wpdb->prefix.'ddcd_otp';
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE phone=%s AND purpose=%s ORDER BY id DESC LIMIT 1",$phone,$purpose));
        if (!$row || strtotime($row->expires_at.' UTC')<time() || (int)$row->attempts>=5) return false;
        if (!wp_check_password((string)$code,$row->code_hash)) { $wpdb->update($table,['attempts'=>(int)$row->attempts+1],['id'=>$row->id]); return false; }
        $wpdb->delete($table,['id'=>$row->id]); return true;
    }
    public function verify_register() {
        $this->guard(); $phone=$this->phone($_POST['phone']??''); $code=preg_replace('/\D/','',(string)($_POST['code']??''));
        $first=sanitize_text_field(wp_unslash($_POST['first_name']??'')); $last=sanitize_text_field(wp_unslash($_POST['last_name']??'')); $pass=(string)($_POST['password']??'');
        if (!$phone || strlen($code)!==6 || !$first || !$last || strlen($pass)<8) $this->json_error('اطلاعات ثبت‌نام کامل یا معتبر نیست.');
        if ($this->user_by_phone($phone)) $this->json_error('برای این شماره قبلاً حساب ساخته شده است.');
        if (!$this->consume_code($phone,'register',$code)) $this->json_error('کد تأیید نادرست یا منقضی شده است.');
        $id=wp_insert_user(['user_login'=>$phone,'user_pass'=>$pass,'first_name'=>$first,'last_name'=>$last,'display_name'=>trim($first.' '.$last),'role'=>'subscriber']);
        if (is_wp_error($id)) $this->json_error('ساخت حساب انجام نشد. دوباره تلاش کنید.',500);
        update_user_meta($id,'ddcd_phone_verified','1'); update_user_meta($id,'ddcd_phone',$phone); wp_set_current_user($id); wp_set_auth_cookie($id,true); wp_send_json_success(['message'=>'حساب شما با موفقیت ساخته شد.']);
    }
    public function login_password() {
        $this->guard(); $phone=$this->phone($_POST['phone']??''); $pass=(string)($_POST['password']??'');
        $user=$phone ? $this->user_by_phone($phone) : false; $auth=$user ? wp_authenticate($phone,$pass) : new WP_Error('invalid','invalid');
        if (is_wp_error($auth)) $this->json_error('شماره موبایل یا رمز عبور صحیح نیست.');
        wp_set_current_user($auth->ID); wp_set_auth_cookie($auth->ID,true); wp_send_json_success(['message'=>'با موفقیت وارد شدید.']);
    }
    public function login_otp() {
        $this->guard(); $phone=$this->phone($_POST['phone']??''); $code=preg_replace('/\D/','',(string)($_POST['code']??''));
        if (!$phone || strlen($code)!==6 || !$this->consume_code($phone,'login',$code)) $this->json_error('کد ورود نادرست یا منقضی شده است.');
        $user=$this->user_by_phone($phone); if (!$user) $this->json_error('اطلاعات ورود معتبر نیست.');
        wp_set_current_user($user->ID); wp_set_auth_cookie($user->ID,true); wp_send_json_success(['message'=>'با موفقیت وارد شدید.']);
    }
    public function reset_password() {
        $this->guard(); $phone=$this->phone($_POST['phone']??''); $code=preg_replace('/\D/','',(string)($_POST['code']??'')); $pass=(string)($_POST['password']??'');
        $user=$phone ? $this->user_by_phone($phone) : false;
        if (!$user || strlen($code)!==6 || strlen($pass)<8 || !$this->consume_code($phone,'reset',$code)) $this->json_error('کد یا اطلاعات بازیابی معتبر نیست.');
        wp_set_password($pass,$user->ID); wp_set_current_user($user->ID); wp_set_auth_cookie($user->ID,true); wp_send_json_success(['message'=>'رمز عبور تغییر کرد.']);
    }

    public function change_phone() {
        $this->guard(); if (!is_user_logged_in()) $this->json_error('برای تغییر شماره ابتدا وارد شوید.',401);
        $phone=$this->phone($_POST['phone']??''); $code=preg_replace('/\D/','',(string)($_POST['code']??''));
        if (!$phone || strlen($code)!==6) $this->json_error('شماره یا کد تأیید معتبر نیست.');
        if ($this->user_by_phone($phone)) $this->json_error('این شماره قبلاً به حساب دیگری اختصاص دارد.');
        if (!$this->consume_code($phone,'change_phone',$code)) $this->json_error('کد تأیید نادرست یا منقضی شده است.');
        $id=get_current_user_id();
        update_user_meta($id,'ddcd_phone',$phone); update_user_meta($id,'ddcd_phone_verified','1'); wp_set_current_user($id); wp_set_auth_cookie($id,true);
        wp_send_json_success(['message'=>'شماره موبایل با موفقیت تغییر کرد.']);
    }
    public function update_profile() {
        $this->guard(); if (!is_user_logged_in()) $this->json_error('برای ویرایش پروفایل ابتدا وارد شوید.',401);
        $id=get_current_user_id(); $first=sanitize_text_field(wp_unslash($_POST['first_name']??'')); $last=sanitize_text_field(wp_unslash($_POST['last_name']??'')); $email=sanitize_email(wp_unslash($_POST['email']??''));
        if (!$first || !$last || ($email && !is_email($email))) $this->json_error('اطلاعات پروفایل معتبر نیست.');
        $args=['ID'=>$id,'first_name'=>$first,'last_name'=>$last,'display_name'=>trim($first.' '.$last)]; if ($email) $args['user_email']=$email;
        $result=wp_update_user($args); if (is_wp_error($result)) $this->json_error('ذخیره پروفایل انجام نشد.');
        wp_send_json_success(['message'=>'پروفایل ذخیره شد.']);
    }
}
DigiDecor_Client_Desk::instance();
