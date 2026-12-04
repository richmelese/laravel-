<?php

    namespace Modules\User\Emails;

    use App\User;
    use Illuminate\Bus\Queueable;
    use Illuminate\Mail\Mailable;
    use Illuminate\Queue\SerializesModels;

    class RegisteredEmail extends Mailable
    {
        use Queueable, SerializesModels;

        public $user;
        public $content;
        public $to_address;

        public function __construct(User $user, $content, $to_address)
        {
            $this->user = $user;
            $this->content = $content;
            $this->to_address = $to_address;
        }

        public function build()
        {
            $default = $this->to_address === 'admin'
                ? $this->user->getDisplayName().' has registered.'
                : __('Welcome to :site', ['site' => setting_item('site_title')]);
            $key = $this->to_address === 'admin' ? 'admin_subject_email_user_registered' : 'user_subject_email_registered';
            $subject = setting_item_with_lang($key, app()->getLocale());
            $subject = $subject
                ? strip_tags(str_replace(
                    ['[first_name]', '[last_name]', '[name]', '[email]', '[site_title]'],
                    [$this->user->first_name, $this->user->last_name, $this->user->getDisplayName(), $this->user->email, setting_item('site_title')],
                    $subject
                ))
                : $default;
            return $this->subject($subject)->view('User::emails.registered')->with([
                'user'    => $this->user,
                'content' => $this->content,
                'to'      => $this->to_address,
            ]);
        }
    }
