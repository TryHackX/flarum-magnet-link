<?php

namespace TryHackX\MagnetLink\Listener;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Contracts\Translation\TranslatorInterface;

class HideMagnetsInEmails
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function handle(MessageSending $event): void
    {
        $message = $event->message;
        $text = $message->getTextBody();
        $html = $message->getHtmlBody();

        if (is_string($text) && (stripos($text, '[magnet') !== false || stripos($text, 'magnet:?') !== false)) {
            $note = '['.$this->note().']';

            $message->text(preg_replace(['/\[magnet\b[^\]]*\].*?\[\/magnet[^\]]*\]/is', '/magnet:\?\S+/i'], addcslashes($note, '\\$'), $text) ?? $note, $message->getTextCharset() ?? 'utf-8');
        }

        if (is_string($html) && str_contains($html, 'class="MagnetLink"')) {
            $note = '<em>'.htmlspecialchars($this->note()).'</em>';

            $message->html(preg_replace('#<span class="MagnetLink"[^>]*>.*?</span>\s*</span>#s', addcslashes($note, '\\$'), $html) ?? $html, $message->getHtmlCharset() ?? 'utf-8');
        }
    }

    private function note(): string
    {
        return $this->translator->trans('tryhackx-magnet-link.email.magnet_hidden');
    }
}
