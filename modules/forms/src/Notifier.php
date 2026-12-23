<?php

namespace Modules\Forms;

use App\Cms\Mail\MailSettings;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Forms\Models\Submission;
use RuntimeException;
use Throwable;

/**
 * Уведомления о заявке. Она уже в базе, поэтому любая ошибка здесь только записывается:
 * её видят в админке, а посетитель о ней не узнаёт.
 */
class Notifier
{
    /** Секунд на ответ Telegram. Почта ограничена отдельно, в App\Cms\Mail\MailSettings. */
    protected const TELEGRAM_TIMEOUT = 5;

    protected const TELEGRAM_MAX_LENGTH = 4000;

    /** @return bool все ли уведомления ушли */
    public function notify(Submission $submission): bool
    {
        // Браузер мог уже закрыть соединение, а уведомления нужно довести до конца.
        ignore_user_abort(true);

        $errors = array_filter([
            $this->attempt('Email', fn () => $this->email($submission)),
            $this->attempt('Telegram', fn () => $this->telegram($submission)),
        ]);

        $submission->update(['notify_error' => $errors ? implode("\n", $errors) : null]);

        return $errors === [];
    }

    protected function attempt(string $channel, callable $send): ?string
    {
        try {
            $send();

            return null;
        } catch (Throwable $e) {
            // Адрес Telegram содержит токен бота, а сообщение об ошибке — адрес. В лог и в базу токен попасть не должен.
            $reason = Str::limit((string) preg_replace('~bot\d+:[\w-]+~', 'bot***', $e->getMessage()), 500);
            Log::warning("Forms: {$channel} notification failed: {$reason}");

            return "{$channel}: {$reason}";
        }
    }

    protected function email(Submission $submission): void
    {
        $form = $submission->form;

        if ($form->emails() === []) {
            return;
        }

        if (! MailSettings::configured()) {
            throw new RuntimeException(__('forms::forms.errors.mail_not_configured'));
        }

        $replyTo = collect($submission->data)->first(fn (array $item) => $item['type'] === 'email' && $item['value'] !== '')['value'] ?? null;

        Mail::raw($this->text($submission), function (Message $message) use ($form, $replyTo): void {
            $message->to($form->emails())->subject(__('forms::forms.notification.subject', ['form' => $form->name]));

            if ($replyTo && Validator::make(['email' => $replyTo], ['email' => 'email:rfc'])->passes()) {
                $message->replyTo($replyTo);
            }
        });
    }

    protected function telegram(Submission $submission): void
    {
        $form = $submission->form;

        if (blank($form->telegram_token) || blank($form->telegram_chat_id)) {
            return;
        }

        $response = Http::connectTimeout(self::TELEGRAM_TIMEOUT)
            ->timeout(self::TELEGRAM_TIMEOUT)
            ->post("https://api.telegram.org/bot{$form->telegram_token}/sendMessage", [
                'chat_id' => $form->telegram_chat_id,
                'text' => mb_strimwidth($this->text($submission), 0, self::TELEGRAM_MAX_LENGTH, '…'),
                'link_preview_options' => ['is_disabled' => true],
            ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException($response->json('description') ?? 'HTTP '.$response->status());
        }
    }

    protected function text(Submission $submission): string
    {
        return implode("\n\n", array_filter([
            __('forms::forms.notification.title', ['form' => $submission->form->name, 'site' => cms_setting('site_name')]),
            $submission->asText(),
            $submission->page_url ? __('forms::forms.notification.page', ['url' => $submission->page_url]) : null,
        ]));
    }
}
