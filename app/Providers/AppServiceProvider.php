<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use App\Providers\LivewireServiceProvider;
use Illuminate\Pagination\Paginator;
use Livewire\Mechanisms\HandleComponents\HandleComponents as OriginalHandleComponents;
use App\Overrides\HandleComponents;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {

        // Always load core module to make sure the core functions are available
        $this->app->register(\Modules\Core\ModuleProvider::class);

        if (class_exists("App\\Pro\\ServiceProvider")) {
            $this->app->register("App\\Pro\\ServiceProvider");
        }
        if (file_exists(base_path('/pro/ServiceProvider.php')) and class_exists("\\Pro\\ServiceProvider")) {
            $this->app->register("\\Pro\\ServiceProvider");
        }

        $this->app->register(LivewireServiceProvider::class);

        $this->app->singleton(OriginalHandleComponents::class, HandleComponents::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(Request $request)
    {

        if (env('APP_HTTPS')) {
            \URL::forceScheme('https');
            $this->app['request']->server->set('HTTPS', 'on');
        }
        Schema::defaultStringLength(191);

        app()->setLocale('en');

        if (strpos($request->path(), 'install') === false && file_exists(storage_path() . '/installed')) {
            $this->setLang();
        }


        if (is_installed()) {
            $this->initConfigFromDB();


            // set default pagination template for admin router
            if($request->is('admin/*')){
                Paginator::useBootstrapFour();
            }
        }

        // check deleted user
        if (auth()->id() and !auth()->check()) {
            auth()->logout();
        }
    }

    protected function initConfigFromDB()
    {

        // Load Config from Database
        if ($data = setting_item('site_title')) {
            Config::set('app.name', $data);
        }

        if (!empty(setting_item('email_from_address'))) {
            Config::set('mail.from.address', setting_item("email_from_address"));
        }
        if (!empty(setting_item('email_from_name'))) {
            Config::set('mail.from.name', setting_item("email_from_name"));
        }
        if (!empty(setting_item('site_timezone'))) {
            Config::set('app.timezone', setting_item("site_timezone"));
            date_default_timezone_set(config('app.timezone'));
        }

        // Load Email Config from Database
        if (!empty(setting_item('email_driver'))) {
            Config::set('mail.default', setting_item("email_driver"));
            switch (setting_item("email_driver")) {
                case 'mailgun':
                    $mailgunDefaults = config('services.mailgun', []);
                    Config::set('services.mailgun', [
                        'domain' => setting_item('email_mailgun_domain') ?: ($mailgunDefaults['domain'] ?? null),
                        'secret' => setting_item('email_mailgun_secret') ?: ($mailgunDefaults['secret'] ?? null),
                        'endpoint' => setting_item('email_mailgun_endpoint')
                            ?: ($mailgunDefaults['endpoint'] ?? 'api.mailgun.net'),
                        'scheme' => $mailgunDefaults['scheme'] ?? 'https',
                    ]);
                    break;
                case 'postmark':
                    if (!empty(setting_item('email_postmark_token'))) {
                        Config::set('services.postmark.token', setting_item("email_postmark_token"));
                    }
                    break;
                case 'ses':
                    if (!empty(setting_item('email_ses_key'))) {
                        Config::set('services.ses.key', setting_item("email_ses_key"));
                    }
                    if (!empty(setting_item('email_ses_secret'))) {
                        Config::set('services.ses.secret', setting_item("email_ses_secret"));
                    }
                    if (!empty(setting_item('email_ses_region'))) {
                        Config::set('services.ses.region', setting_item("email_ses_region"));
                    }
                    break;
                case 'sparkpost':
                    if (!empty(setting_item('email_sparkpost_secret'))) {
                        Config::set('services.sparkpost.secret', setting_item("email_sparkpost_secret"));
                    }
                    break;
            }
        }
        if (!empty(setting_item('email_host'))) {
            Config::set('mail.mailers.smtp.host', setting_item("email_host"));
        }
        if (!empty(setting_item('email_port'))) {
            Config::set('mail.mailers.smtp.port', setting_item("email_port"));
        }
        if (!empty(setting_item('email_encryption'))) {
            Config::set('mail.mailers.smtp.encryption', setting_item("email_encryption"));
        }
        if (!empty(setting_item('email_username'))) {
            Config::set('mail.mailers.smtp.username', setting_item("email_username"));
        }
        if (!empty(setting_item('email_password'))) {
            Config::set('mail.mailers.smtp.password', setting_item("email_password"));
        }
        // "From" address/name from Admin → Email Settings (were saved but never applied,
        // so mail kept using .env MAIL_FROM_*). Gmail/most SMTP servers require the
        // from-address to match (or be an alias of) the SMTP username.
        if (!empty(setting_item('email_from_address'))) {
            Config::set('mail.from.address', setting_item('email_from_address'));
        }
        if (!empty(setting_item('email_from_name'))) {
            Config::set('mail.from.name', setting_item('email_from_name'));
        }
        $this->replaceDemoBrand();

        // Pusher
        if (!empty(setting_item('broadcast_driver'))) {
            Config::set('broadcasting.default', setting_item('broadcast_driver', 'log'));
        }
        if (!empty(setting_item('pusher_api_key'))) {
            Config::set('chatify.pusher.key', setting_item("pusher_api_key"));
            Config::set('broadcasting.connections.pusher.key', setting_item('pusher_api_key'));
        }
        if (!empty(setting_item('pusher_api_secret'))) {
            Config::set('chatify.pusher.secret', setting_item("pusher_api_secret"));
            Config::set('broadcasting.connections.pusher.secret', setting_item('pusher_api_secret'));
        }
        if (!empty(setting_item('pusher_app_id'))) {
            Config::set('chatify.pusher.app_id', setting_item("pusher_app_id"));
            Config::set('broadcasting.connections.pusher.app_id', setting_item('pusher_app_id'));
        }
        if (!empty(setting_item('pusher_cluster'))) {
            Config::set('chatify.pusher.options.cluster', setting_item('pusher_cluster'));
            Config::set('broadcasting.connections.pusher.options.host', 'api-' . setting_item('pusher_cluster') . '.pusher.com');
            Config::set('chatify.pusher.options.host', 'api-' . setting_item('pusher_cluster') . '.pusher.com');
        }


        // Allow old s3, gcs files work after turn off cloud storage
        if (!empty(setting_item('filesystem_s3_key'))) {
            Config::set('filesystems.disks.s3.key', setting_item("filesystem_s3_key"));
        }
        if (!empty(setting_item('filesystem_s3_secret_access_key'))) {
            Config::set('filesystems.disks.s3.secret', setting_item("filesystem_s3_secret_access_key"));
        }
        if (!empty(setting_item('filesystem_s3_region'))) {
            Config::set('filesystems.disks.s3.region', setting_item("filesystem_s3_region"));
        }
        if (!empty(setting_item('filesystem_s3_bucket'))) {
            Config::set('filesystems.disks.s3.bucket', setting_item("filesystem_s3_bucket"));
        }

        if ($val = setting_item('gcs_project_id')) {
            Config::set('filesystems.disks.gcs.project_id', $val);
        }
        if ($val = setting_item('gcs_key_file')) {
            Config::set('filesystems.disks.gcs.key_file_path', storage_path('app/gcs/' . $val));
        }
        if ($val = setting_item('gcs_bucket')) {
            Config::set('filesystems.disks.gcs.bucket', $val);
        }
        if (!empty($filesystem_driver  = setting_item('filesystem_default', 'uploads'))) {
            Config::set('filesystems.default', $filesystem_driver);
        }


        if (!setting_item('user_enable_2fa')) {
            $features = config('fortify.features');
            $key = array_search('two-factor-authentication', $features);
            if (false !== $key) {
                unset($features[$key]);
                Config::set('fortify.features', array_values($features));
            }
        }

        // After DB + .env merge: Mailgun without domain+secret throws IncompleteDsnException ("User is not set.")
        // on SendEmailVerificationNotification / any mail (e.g. signup).
        $this->ensureMailgunMailerIsComplete();
        $this->ensureLocalMailTransportFallback();
    }

    /**
     * In local environment, avoid verification mail hard-failing when SMTP has no credentials
     * or sendmail is used on Windows (common dev setups).
     */
    protected function ensureLocalMailTransportFallback(): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $default = config('mail.default');
        if ($default === 'smtp') {
            $smtp = config('mail.mailers.smtp', []);
            $user = trim((string) ($smtp['username'] ?? ''));
            $pass = trim((string) ($smtp['password'] ?? ''));
            if ($user === '' && $pass === '') {
                Log::warning('Local env: SMTP has no username/password; using log mailer so mail does not throw.');
                Config::set('mail.default', 'log');

                return;
            }
        }
        if ($default === 'sendmail' && PHP_OS_FAMILY === 'Windows') {
            Log::warning('Local env on Windows: sendmail is unreliable; using log mailer.');
            Config::set('mail.default', 'log');
        }
    }

    /**
     * Symfony Mailgun transport requires domain + API key; missing values break every mail send.
     */
    protected function ensureMailgunMailerIsComplete(): void
    {
        if (config('mail.default') !== 'mailgun') {
            return;
        }
        $mg = config('services.mailgun', []);
        $domain = trim((string) ($mg['domain'] ?? ''));
        $secret = trim((string) ($mg['secret'] ?? ''));
        if ($domain !== '' && $secret !== '') {
            return;
        }
        $fallback = $this->resolveFallbackMailDriverName();
        Log::warning('Mailgun is configured but domain or API secret is empty; using mailer "'.$fallback.'" instead.');
        Config::set('mail.default', $fallback);
    }

    protected function resolveFallbackMailDriverName(): string
    {
        foreach ([env('MAIL_MAILER'), env('MAIL_DRIVER')] as $candidate) {
            $name = is_string($candidate) ? trim($candidate) : '';
            if ($name !== '' && strtolower($name) !== 'mailgun') {
                return $name;
            }
        }

        return 'log';
    }

    protected function setLang()
    {
        $request = \request();
        $locale = $request->segment(1);
        $languages = \Modules\Language\Models\Language::getActive();
        $localeCodes = Arr::pluck($languages, 'locale');

        if (in_array($locale, $localeCodes)) {
            app()->setLocale($locale);
        } else {
            app()->setLocale(setting_item('site_locale'));
        }

        if (!empty($locale) and $locale == setting_item('site_locale')) {
            $segments = $request->segments();
            if (!empty($segments) and count($segments) > 1) {
                array_shift($segments);
                return redirect()->to(implode('/', $segments))->send();
            }
        }
    }

    /**
     * Never show the demo "Booking Core" brand: when the server's .env still has
     * APP_NAME=BookingCore / MAIL_FROM_NAME="Booking Core", use the site title (or Tonetor).
     */
    protected function replaceDemoBrand(): void
    {
        $isDemo = fn ($v) => is_string($v) && preg_match('/booking\s*core/i', $v);
        $brand = setting_item('site_title');
        if (empty($brand) || $isDemo($brand)) {
            $brand = 'Tonetor';
        }
        if ($isDemo(config('app.name'))) {
            Config::set('app.name', $brand);
        }
        $fromName = config('mail.from.name');
        if (empty($fromName) || $isDemo($fromName)) {
            Config::set('mail.from.name', $brand);
        }
    }
}
