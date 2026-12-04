<?php

    namespace Modules\User\Emails;

    use Illuminate\Bus\Queueable;
    use Illuminate\Mail\Mailable;
    use Illuminate\Queue\SerializesModels;

    class ResetPasswordToken extends Mailable
    {
        use Queueable, SerializesModels;

        public $token;
        public $user;
        const CODE = [
            'first_name'    => '[first_name]',
            'last_name'     => '[last_name]',
            'name'          => '[name]',
            'email'         => '[email]',
            'buttonReset' => '[button_reset_password]',
            'resetCode'   => '[reset_code]',
            'siteTitle'   => '[site_title]',
        ];
        /**
         * True when the request came from the API (React app / mobile): the email then carries a
         * 6-digit code and the button opens the React "Forgot password" page instead of Blade.
         */
        private bool $isApi;

        public function __construct($token,$user,$isApi=false)
        {
            $this->token = $token;
            $this->user= $user;
            $this->isApi = $isApi;
        }

        public function build()
        {
            $subject = setting_item_with_lang('user_subject_email_forget_password', app()->getLocale());
            $subject = $subject ? strip_tags($this->replaceContentEmail($subject, false)) : __('Reset Password');

            $template = setting_item_with_lang('user_content_email_forget_password', app()->getLocale());
            if (!empty($template)) {
                $body = $this->replaceContentEmail($template);
                // API users reset with the code: make sure it is in the email even if the
                // template only has the button (or neither placeholder).
                if ($this->isApi && strpos($template, '[reset_code]') === false) {
                    $body .= $this->codeBlock();
                }
            } else {
                $body = $this->isApi ? $this->defaultBodyApi() : $this->defaultBody();
            }

            return $this->subject($subject)->view('User::emails.forgotPassword')->with(['content' => $body]);
        }

        public function replaceContentEmail($content, $html = true)
        {
            if (empty($content)) {
                return $content;
            }
            $values = [
                'first_name'  => (string) @$this->user->first_name,
                'last_name'   => (string) @$this->user->last_name,
                'name'        => (string) (@$this->user->name ?: trim(@$this->user->first_name.' '.@$this->user->last_name)),
                'email'       => (string) @$this->user->email,
                'buttonReset' => $html ? $this->buttonReset() : $this->resetLink(),
                'resetCode'   => (string) $this->token,
                'siteTitle'   => (string) setting_item('site_title'),
            ];
            foreach (self::CODE as $item => $placeholder) {
                $content = str_replace($placeholder, $values[$item], $content);
            }
            return $content;
        }

        protected function codeBlock()
        {
            return '<p style="text-align:center;font-size:13px;color:#555;margin-top:24px">'.e(__('Your reset code')).'</p>'
                .'<p style="text-align:center;font-size:28px;font-weight:bold;letter-spacing:6px;margin:4px 0 16px">'.e($this->token).'</p>';
        }

        public function defaultBody()
        {
            $body = '
            <h1>Hello!</h1>
            <p>You are receiving this email because we received a password reset request for your account.</p>
            <p style="text-align: center">' . $this->buttonReset() . '</p>
            <p>This password reset link expire in 60 minutes.</p>
            <p>If you did not request a password reset, no further action is required.
            </p>
            <p>Regards,<br>'.setting_item('site_title').'</p>';
            return $body;
        }

        public function defaultBodyApi()
        {
            $body = '
            <h1>Hello '.e(@$this->user->first_name).'!</h1>
            <p>You are receiving this email because we received a password reset request for your account.</p>
            '.$this->codeBlock().'
            <p style="text-align: center">' . $this->buttonReset() . '</p>
            <p>This code expires in 60 minutes.</p>
            <p>If you did not request a password reset, no further action is required.</p>
            <p>Regards,<br>'.setting_item('site_title').'</p>';
            return $body;
        }

        public function resetLink()
        {
            if ($this->isApi) {
                return config('app.frontend_url').'/forgot-password?'.http_build_query([
                    'email' => @$this->user->email,
                    'token' => $this->token,
                ]);
            }
            return route('password.reset',['token'=>$this->token]);
        }

        public function buttonReset()
        {
            $button = '<a style="border-radius: 3px;
                color: #fff;
                display: inline-block;
                text-decoration: none;
                background-color: #3490dc;
                border-top: 10px solid #3490dc;
                border-right: 18px solid #3490dc;
                border-bottom: 10px solid #3490dc;
                border-left: 18px solid #3490dc;" href="' . e($this->resetLink()) . '">'.e(__('Reset Password')).'</a>';
            return $button;
        }
    }
