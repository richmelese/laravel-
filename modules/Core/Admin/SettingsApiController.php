<?php

namespace Modules\Core\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Models\Settings;

class SettingsApiController extends Controller
{
    public function payment(): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }

        $gateways = get_payment_gateways();
        $data = [];

        foreach ($gateways as $gatewayId => $gatewayObj) {
            $optionDefs = $gatewayObj->getOptionsConfigs();
            $options = [];

            foreach ($optionDefs as $def) {
                $id = $def['id'] ?? null;
                if (!$id) {
                    continue;
                }

                $default = $def['std'] ?? '';
                $key = 'g_' . $gatewayId . '_' . $id;
                $value = setting_item($key, $default);

                $options[$id] = [
                    'key' => $key,
                    'type' => $def['type'] ?? 'input',
                    'label' => $def['label'] ?? $id,
                    'value' => $value,
                    'default' => $default,
                ];
            }

            $data[$gatewayId] = [
                'id' => $gatewayId,
                'name' => $gatewayObj->name ?? $gatewayId,
                'enabled' => (bool) setting_item('g_' . $gatewayId . '_enable', 0),
                'options' => $options,
            ];
        }

        // Currency fields sit next to "data" (the admin SPA reads them from the top level).
        return response()->json(array_merge(['data' => $data], $this->currencySettingsPayload()));
    }

    /**
     * Main + extra currency settings in the shape the admin SPA sends/reads
     * (main_currency, currency_format, thousand_separator, decimal_separator, decimals, extra_currencies).
     */
    protected function currencySettingsPayload(): array
    {
        $extras = [];
        foreach (setting_item_array('extra_currency') as $item) {
            if (empty($item['currency_main'])) {
                continue;
            }
            $extras[] = [
                'code' => strtoupper($item['currency_main']),
                'format' => $item['currency_format'] ?? 'left',
                'thousand_separator' => $item['currency_thousand'] ?? ',',
                'decimal_separator' => $item['currency_decimal'] ?? '.',
                'decimals' => (int) ($item['currency_no_decimal'] ?? 2),
                'exchange_rate' => $item['rate'] ?? '',
            ];
        }

        return [
            'main_currency' => strtoupper((string) setting_item('currency_main', 'usd')),
            'currency_format' => setting_item('currency_format', 'left'),
            'thousand_separator' => setting_item('currency_thousand', ','),
            'decimal_separator' => setting_item('currency_decimal', '.'),
            'decimals' => (int) setting_item('currency_no_decimal', 0),
            'extra_currencies' => $extras,
        ];
    }

    /**
     * Persist currency fields from the payment settings request into BookingCore's
     * setting keys (currency_main, currency_format, ..., extra_currency). Returns saved keys.
     */
    protected function saveCurrencySettings(Request $request): array
    {
        $map = [
            'main_currency' => 'currency_main',
            'currency_format' => 'currency_format',
            'thousand_separator' => 'currency_thousand',
            'decimal_separator' => 'currency_decimal',
            'decimals' => 'currency_no_decimal',
        ];
        $saved = [];
        foreach ($map as $field => $settingKey) {
            if (!$request->exists($field)) {
                continue;
            }
            $val = $request->input($field);
            if ($field === 'main_currency') {
                $val = strtolower(trim((string) $val));
                if ($val === '') {
                    continue;
                }
            }
            setting_update_item($settingKey, (string) ($val ?? ''));
            $saved[] = $settingKey;
        }

        if ($request->exists('extra_currencies') && is_array($request->input('extra_currencies'))) {
            $extras = [];
            foreach ($request->input('extra_currencies') as $item) {
                if (!is_array($item) || empty($item['code'])) {
                    continue;
                }
                $extras[] = [
                    'currency_main' => strtolower(trim((string) $item['code'])),
                    'currency_format' => (string) ($item['format'] ?? 'left'),
                    'currency_thousand' => (string) ($item['thousand_separator'] ?? ','),
                    'currency_decimal' => (string) ($item['decimal_separator'] ?? '.'),
                    'currency_no_decimal' => (string) ($item['decimals'] ?? '2'),
                    'rate' => (string) ($item['exchange_rate'] ?? ''),
                ];
            }
            setting_update_item('extra_currency', json_encode($extras));
            $saved[] = 'extra_currency';
        }

        return $saved;
    }

    public function updatePayment(Request $request): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }

        $gateways = get_payment_gateways();
        $saved = array_fill_keys($this->saveCurrencySettings($request), true);

        // Supports two request styles:
        // 1) Flat keys: { "g_chapa_enable": 1, "g_chapa_secret_key": "..." }
        // 2) Nested: { "gateways": { "chapa": { "enable": 1, "secret_key": "..." } } }
        $flat = $request->all();
        foreach ($flat as $key => $val) {
            if (!is_string($key) || strpos($key, 'g_') !== 0) {
                continue;
            }
            setting_update_item($key, is_array($val) ? json_encode($val) : $val);
            $saved[$key] = $val;
        }

        $nestedGateways = $request->input('gateways', []);
        if (is_array($nestedGateways)) {
            foreach ($nestedGateways as $gatewayId => $options) {
                if (!isset($gateways[$gatewayId]) || !is_array($options)) {
                    continue;
                }
                foreach ($options as $optionId => $val) {
                    $key = 'g_' . $gatewayId . '_' . $optionId;
                    setting_update_item($key, is_array($val) ? json_encode($val) : $val);
                    $saved[$key] = $val;
                }
            }
        }

        return response()->json([
            'message' => 'Payment settings saved',
            'updated' => array_keys($saved),
        ]);
    }

    public function hotel(): JsonResponse
    {
        return $this->respondSettingsGroup('hotel');
    }

    public function updateHotel(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'hotel');
    }

    public function space(): JsonResponse
    {
        return $this->respondSettingsGroup('space');
    }

    public function updateSpace(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'space');
    }

    public function car(): JsonResponse
    {
        return $this->respondSettingsGroup('car');
    }

    public function updateCar(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'car');
    }

    public function event(): JsonResponse
    {
        return $this->respondSettingsGroup('event');
    }

    public function updateEvent(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'event');
    }

    public function tour(): JsonResponse
    {
        return $this->respondSettingsGroup('tour');
    }

    public function updateTour(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'tour');
    }

    public function boat(): JsonResponse
    {
        return $this->respondSettingsGroup('boat');
    }

    public function updateBoat(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'boat');
    }

    public function news(): JsonResponse
    {
        return $this->respondSettingsGroup('news');
    }

    public function updateNews(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'news');
    }

    public function booking(): JsonResponse
    {
        return $this->respondSettingsGroup('booking');
    }

    public function updateBooking(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'booking');
    }

    public function enquiry(): JsonResponse
    {
        return $this->respondSettingsGroup('enquiry');
    }

    public function updateEnquiry(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'enquiry');
    }

    public function user(): JsonResponse
    {
        return $this->respondSettingsGroup('user');
    }

    public function updateUser(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'user');
    }

    public function userPlans(): JsonResponse
    {
        return $this->respondSettingsGroup('user_plans');
    }

    public function updateUserPlans(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'user_plans');
    }

    public function vendor(): JsonResponse
    {
        return $this->respondSettingsGroup('vendor');
    }

    public function updateVendor(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'vendor');
    }

    public function style(): JsonResponse
    {
        return $this->respondSettingsGroup('style');
    }

    public function updateStyle(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'style');
    }

    public function soloTour(): JsonResponse
    {
        return $this->respondSettingsGroup('solo_tour');
    }

    public function updateSoloTour(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'solo_tour');
    }

    public function advance(): JsonResponse
    {
        return $this->respondSettingsGroup('advance');
    }

    public function updateAdvance(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'advance');
    }

    public function media(): JsonResponse
    {
        return $this->respondSettingsGroup('media');
    }

    public function updateMedia(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'media');
    }

    public function email(): JsonResponse
    {
        return $this->respondSettingsGroup('email');
    }

    public function updateEmail(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'email');
    }

    /**
     * POST /api-admin/settings/email/test { "to": "someone@example.com" }
     * Sends a plain test email with the saved mail settings and returns the real
     * SMTP error when it fails (instead of failing silently on registration, bookings…).
     */
    public function testEmail(Request $request): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }

        $to = trim((string) $request->input('to', ''));
        if ($to === '') {
            $to = (string) (setting_item('admin_email') ?: optional($request->user())->email);
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => __('Enter a valid email address to send the test to.')], 422);
        }

        $mailer = (string) config('mail.default');
        try {
            \Illuminate\Support\Facades\Mail::raw(
                __("This is a test email from :site. If you received it, your email settings work.", ['site' => setting_item('site_title', config('app.name'))]),
                function ($message) use ($to) {
                    $message->to($to)->subject(__('Test email from :site', ['site' => setting_item('site_title', config('app.name'))]));
                }
            );
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            $hint = null;
            if (stripos($error, '535') !== false || stripos($error, 'Username and Password not accepted') !== false
                || stripos($error, 'BadCredentials') !== false) {
                $hint = __('The SMTP username/password was rejected. For Gmail, turn on 2-Step Verification and use a 16-character App Password (Google Account → Security → App passwords), not your normal password.');
            } elseif (stripos($error, 'Connection could not be established') !== false || stripos($error, 'timed out') !== false) {
                $hint = __('Could not connect to the SMTP server. Check host and port (Gmail: smtp.gmail.com, port 465 + SSL or 587 + TLS) and that your server allows outgoing SMTP.');
            }
            // 200 so the admin UI can show the full SMTP error + hint.
            return response()->json([
                'sent'    => false,
                'message' => __('Test email failed.'),
                'error'   => $error,
                'hint'    => $hint,
                'mailer'  => $mailer,
            ]);
        }

        $note = in_array($mailer, ['log', 'array'], true)
            ? __('Mail driver is ":driver", so the email was written to the log instead of being sent. Set Email Driver to SMTP.', ['driver' => $mailer])
            : null;

        return response()->json([
            'message' => $note ?: __('Test email sent to :to. Check the inbox (and spam folder).', ['to' => $to]),
            'mailer'  => $mailer,
            'sent'    => $note === null,
        ]);
    }

    public function sms(): JsonResponse
    {
        $response = $this->respondSettingsGroup('sms');
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        $payload = $response->getData(true);
        $payload['data']['options'] = [
            'drivers' => \Modules\Sms\SettingClass::SMS_DRIVER,
            'countries' => function_exists('get_country_lists') ? get_country_lists() : [],
            'message_codes' => array_values(\Modules\Sms\Listeners\SendSmsBookingListen::CODE),
        ];

        return response()->json($payload);
    }

    /**
     * POST /api-admin/settings/sms/test — send a test SMS with the saved driver settings.
     * Body: { country: "US", to: "2019480710", message: "..." }
     */
    public function testSms(Request $request): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }
        $request->validate([
            'to' => 'required|string',
            'message' => 'required|string',
            'country' => 'required|string',
        ]);
        try {
            $to = (string) new \Propaganistas\LaravelPhone\PhoneNumber($request->input('to'), $request->input('country'));
            \Modules\Sms\Core\Facade\Sms::to($to)->content($request->input('message'))->send();
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage(), 'sent' => false], 422);
        }
        $driver = setting_item('sms_driver') ?: 'log';

        return response()->json([
            'message' => $driver === 'log'
                ? __('SMS driver is "log": the message was written to the log file, not sent to a phone.')
                : __('Test SMS sent to :to', ['to' => $to]),
            'sent' => $driver !== 'log',
            'driver' => $driver,
        ]);
    }

    public function wallet(): JsonResponse
    {
        $response = $this->respondSettingsGroup('wallet');
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        $payload = $response->getData(true);
        $payload['data']['options'] = [
            'email_codes' => array_values(\Modules\User\Emails\CreditPaymentEmail::CODE),
        ];

        return response()->json($payload);
    }

    public function updateWallet(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'wallet');
    }

    public function ai(): JsonResponse
    {
        return $this->respondSettingsGroup('ai');
    }

    public function updateAi(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'ai');
    }

    /**
     * GET /api-admin/settings/pages — published CMS pages for "Terms & Conditions" style selects.
     */
    public function pages(Request $request): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }
        $query = \Modules\Page\Models\Page::query()->select('id', 'title', 'slug', 'status');
        if ($q = trim((string) $request->query('q', ''))) {
            $query->where('title', 'like', '%' . $q . '%');
        }
        $rows = $query->orderBy('title')->limit(500)->get()->map(function ($p) {
            return ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'status' => $p->status];
        });

        return response()->json(['data' => $rows]);
    }

    public function updateSms(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'sms');
    }

    /**
     * GET /api-admin/settings/general — the "General Settings" page (site info, language,
     * homepage, header & footer, contact page), plus the option lists that page needs.
     */
    public function general(): JsonResponse
    {
        $response = $this->respondSettingsGroup('general');
        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        $payload = $response->getData(true);
        $settings = $payload['data']['settings'] ?? [];
        if (($settings['date_format'] ?? '') === '') {
            $settings['date_format'] = 'm/d/Y';
        }
        if (($settings['page_contact_title'] ?? '') === '') {
            $settings['page_contact_title'] = "We'd love to hear from you";
        }
        if (($settings['page_contact_sub_title'] ?? '') === '') {
            $settings['page_contact_sub_title'] = "Send us a message and we'll respond as soon as possible";
        }
        $payload['data']['settings'] = $settings;

        $timezones = [];
        foreach ((array) generate_timezone_list() as $value => $label) {
            $timezones[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        $languages = [];
        if (class_exists(\Modules\Language\Models\Language::class)) {
            foreach (\Modules\Language\Models\Language::getActive() as $lang) {
                $languages[] = ['locale' => $lang->locale, 'name' => $lang->name];
            }
        }

        $pages = [];
        if (class_exists(\Modules\Page\Models\Page::class)) {
            $pages = \Modules\Page\Models\Page::query()
                ->select(['id', 'title'])
                ->orderBy('title')
                ->limit(500)
                ->get()
                ->map(fn ($p) => ['id' => $p->id, 'title' => $p->title])
                ->all();
        }

        $media = [];
        foreach (['logo_id', 'site_favicon', 'page_contact_image'] as $key) {
            $media[$key] = !empty($settings[$key]) ? get_file_url($settings[$key], 'full') : null;
        }

        $payload['data']['options'] = [
            'timezones' => $timezones,
            'languages' => $languages,
            'pages'     => $pages,
            'media'     => $media,
        ];

        return response()->json($payload);
    }

    public function updateGeneral(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'general');
    }

    public function support(): JsonResponse
    {
        return $this->respondSettingsGroup('support');
    }

    public function updateSupport(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'support');
    }

    public function review(): JsonResponse
    {
        return $this->respondSettingsGroup('review');
    }

    public function updateReview(Request $request): JsonResponse
    {
        return $this->updateSettingsGroup($request, 'review');
    }

    protected function respondSettingsGroup(string $groupId): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }

        $group = $this->getSettingsGroup($groupId);
        if (!$group) {
            return response()->json(['message' => ucfirst($groupId) . ' settings group not found'], 404);
        }

        $keys = (array) ($group['keys'] ?? []);
        $settings = [];
        foreach ($keys as $key) {
            $settings[$key] = setting_item($key, '');
        }

        return response()->json([
            'data' => [
                'group' => $groupId,
                'settings' => $settings,
            ],
        ]);
    }

    protected function updateSettingsGroup(Request $request, string $groupId): JsonResponse
    {
        if ($permission = $this->checkPermission()) {
            return $permission;
        }

        $group = $this->getSettingsGroup($groupId);
        if (!$group) {
            return response()->json(['message' => ucfirst($groupId) . ' settings group not found'], 404);
        }

        $keys = array_flip((array) ($group['keys'] ?? []));
        $saved = [];
        foreach ($request->all() as $key => $val) {
            if (!isset($keys[$key])) {
                continue;
            }
            setting_update_item($key, is_array($val) ? json_encode($val) : $val);
            $saved[$key] = $val;
        }

        return response()->json([
            'message' => ucfirst($groupId) . ' settings saved',
            'updated' => array_keys($saved),
        ]);
    }

    protected function getSettingsGroup(string $groupId): ?array
    {
        $pages = Settings::getSettingPages();
        foreach ($pages as $page) {
            if (($page['id'] ?? null) === $groupId) {
                return $page;
            }
        }

        return null;
    }

    protected function checkPermission(): ?JsonResponse
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }
        if (!method_exists($user, 'hasPermission') || !$user->hasPermission('setting_update')) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return null;
    }
}
