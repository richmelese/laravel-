<?php

    namespace Modules\User\Emails;

    use Illuminate\Bus\Queueable;
    use Illuminate\Mail\Mailable;
    use Illuminate\Queue\SerializesModels;

    /**
     * Security notice sent after a user's password was changed (profile "change password"
     * or "forgot password" reset). Subject and body come from Settings → User, with a default.
     */
    class PasswordChangedEmail extends Mailable
    {
        use Queueable, SerializesModels;

        public $user;

        const CODE = [
            'first_name' => '[first_name]',
            'last_name'  => '[last_name]',
            'name'       => '[name]',
            'email'      => '[email]',
            'site_title' => '[site_title]',
            'date'       => '[date]',
        ];

        public function __construct($user)
        {
            $this->user = $user;
        }

        /** Enabled unless the admin switched it off in Settings → User. */
        public static function enabled(): bool
        {
            return !empty(setting_item('enable_mail_user_password_changed', '1'));
        }

        public function build()
        {
            $subject = setting_item_with_lang('user_subject_email_password_changed', app()->getLocale());
            $subject = $subject ? strip_tags($this->replace($subject)) : __('Your password was changed');

            $template = setting_item_with_lang('user_content_email_password_changed', app()->getLocale());
            $body = !empty($template) ? $this->replace($template) : $this->defaultBody();

            return $this->subject($subject)->view('User::emails.forgotPassword')->with(['content' => $body]);
        }

        protected function replace($content)
        {
            $values = [
                'first_name' => (string) @$this->user->first_name,
                'last_name'  => (string) @$this->user->last_name,
                'name'       => (string) (@$this->user->name ?: trim(@$this->user->first_name.' '.@$this->user->last_name)),
                'email'      => (string) @$this->user->email,
                'site_title' => (string) setting_item('site_title'),
                'date'       => display_datetime(now()),
            ];
            foreach (self::CODE as $key => $placeholder) {
                $content = str_replace($placeholder, $values[$key], $content);
            }
            return $content;
        }

        protected function defaultBody()
        {
            return '
            <h1>Hello '.e(@$this->user->first_name).'!</h1>
            <p>The password for your account ('.e(@$this->user->email).') was changed on '.e(display_datetime(now())).'.</p>
            <p>If you made this change, no further action is required.</p>
            <p>If you did not change your password, reset it right away using "Forgot password" on the login page and contact us.</p>
            <p>Regards,<br>'.e(setting_item('site_title')).'</p>';
        }
    }
