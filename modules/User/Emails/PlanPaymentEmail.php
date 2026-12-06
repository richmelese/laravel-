<?php

    namespace Modules\User\Emails;

    use Illuminate\Bus\Queueable;
    use Illuminate\Mail\Mailable;
    use Illuminate\Queue\SerializesModels;

    class PlanPaymentEmail extends Mailable
    {
        use Queueable, SerializesModels;

        public $token;
        const CODE = [
            'first_name' => '[first_name]',
            'last_name'  => '[last_name]',
            'email'      => '[email]',
            'amount'      => '[amount]',
            'plan_name'      => '[plan_name]',
            'create_user'      => '[create_user]',
            'payment_gateway'      => '[payment_gateway]',
            'status_name'      => '[status_name]',
        ];

        protected $payment;
        protected $is_new;
        protected $email_to;

        public function __construct($is_new,$payment,$email_to='admin')
        {
            $this->is_new = $is_new;
            $this->payment = $payment;
            $this->email_to = $email_to;
        }

        public function build()
        {
            // Settings are stored as plan_{new|update}_payment_{admin|user}_{subject|content}.
            $event = $this->is_new ? 'new' : 'update';
            $who = $this->email_to == 'admin' ? 'admin' : 'user';
            $subject = setting_item_with_lang("plan_{$event}_payment_{$who}_subject");
            $content = setting_item_with_lang("plan_{$event}_payment_{$who}_content");
            if (empty($subject)) {
                $subject = static::defaultSubject($this->is_new, $who);
            }
            if (empty($content)) {
                $content = static::defaultContent($this->is_new, $who);
            }
            $body = $this->replaceContentEmail($content);

            $subject = strip_tags($this->replaceContentEmail($subject));
            return $this->subject($subject)->view('User::emails.blank')->with(['content' => $body,'payment'=>$this->payment,'email_to'=>$this->email_to,'is_new'=>$this->is_new]);
        }
        public static function defaultSubject($is_new, $who)
        {
            if ($who == 'admin') {
                return $is_new ? __('New plan request: [plan_name]') : __('Plan request updated: [plan_name]');
            }
            return $is_new ? __('Your plan request: [plan_name]') : __('Your plan request was updated: [plan_name]');
        }

        public static function defaultContent($is_new, $who)
        {
            if ($who == 'admin') {
                return $is_new
                    ? __('<p>Hello Administrator,</p><p>[first_name] ([email]) requested the plan <strong>[plan_name]</strong>.</p><p>Amount: [amount]<br>Payment method: [payment_gateway]<br>Status: [status_name]</p>')
                    : __('<p>Hello Administrator,</p><p>The plan request <strong>[plan_name]</strong> from [first_name] ([email]) was updated.</p><p>Amount: [amount]<br>Status: [status_name]</p>');
            }
            return $is_new
                ? __('<p>Hello [first_name],</p><p>Thank you for requesting the plan <strong>[plan_name]</strong>.</p><p>Amount: [amount]<br>Payment method: [payment_gateway]<br>Status: [status_name]</p>')
                : __('<p>Hello [first_name],</p><p>Your plan request <strong>[plan_name]</strong> was updated.</p><p>Status: [status_name]</p>');
        }

        public function replaceContentEmail($content)
        {
            if (!empty($content)) {
                foreach (self::CODE as $item => $value) {
                    $replace = '';
                    switch ($item){
                        case "first_name":
                        case "last_name":
                            if($this->payment->user){
                                $replace = $this->payment->user->display_name;
                            }
                            break;
                        case "credit":
                            $replace = $this->payment->getMeta('credit');
                            break;
                        case "payment_gateway":
                            $replace = $this->payment->gatewayObj ? $this->payment->gatewayObj->getDisplayName() : '';
                            break;
                        case "plan_name":
                            $plan = !empty($this->payment->object_id) ? \Modules\User\Models\Plan::find($this->payment->object_id) : null;
                            $replace = $plan->title ?? '';
                            break;
                        case "status_name":
                            $replace = $this->payment->statusName ?? ($this->payment->status ?? '');
                            break;
                        case "amount":
                            $replace = function_exists('format_money') ? format_money($this->payment->amount) : ($this->payment->amount ?? '');
                            break;
                        default:
                            $replace = $this->payment->$item ?? '';
                            break;
                    }
                    $content = str_replace($value, $replace, $content);
                }
            }
            return $content;
        }

    }
