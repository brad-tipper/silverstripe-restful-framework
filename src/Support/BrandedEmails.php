<?php

namespace BradTipper\RestfulFramework\Support;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

/**
 * Puts every outgoing email in the one branded layout (see EmailTemplate), just before it leaves. Mail
 * queued with `Mailer::notify()` already is; this catches the rest: Silverstripe's own emails (password
 * reset, two-factor), form submissions, an app's own `Email` objects and plain text sends.
 *
 * It also stops plain text emails arriving blank. Silverstripe gives a text-only email an empty HTML part
 * from its default template, and mail apps show that part instead of the text.
 *
 * Registered for the mailer in _config/restful-framework.yml. An email that already carries the layout's
 * footer line is left alone. So is one that opts out with `$email->getHeaders()->addTextHeader(
 * BrandedEmails::OPT_OUT_HEADER, 'none')`, for mail sent in someone else's name (an app's own customers).
 */
class BrandedEmails implements EventSubscriberInterface
{
    /** A line only EmailTemplate's footer has. */
    public const MARKER = 'You are receiving this because of activity on your';

    /** Set this header on an email that must keep its own design. It is removed before sending. */
    public const OPT_OUT_HEADER = 'X-Email-Layout';

    /** Stands in for the body while the layout is rendered. */
    public const SLOT = '__EMAIL_BODY__';

    public static function getSubscribedEvents(): array
    {
        return [MessageEvent::class => ['onMessage', -100]];
    }

    public function onMessage(MessageEvent $event): void
    {
        $email = $event->getMessage();
        if (!$email instanceof Email) {
            return;
        }
        if ($email->getHeaders()->has(self::OPT_OUT_HEADER)) {
            $email->getHeaders()->remove(self::OPT_OUT_HEADER);
            return;
        }
        $subject = (string) $email->getSubject();
        $layout = EmailTemplate::render([
            'heading' => $subject,
            'paragraphs' => [self::SLOT],
            'preheader' => $subject,
        ])['html'];
        $composed = self::compose($layout, $subject, (string) $email->getHtmlBody(), (string) $email->getTextBody());
        if ($composed === null) {
            return;
        }
        $email->html($composed['html']);
        $email->text($composed['text']);
    }

    /**
     * The email's body in the layout. Null when it is already in it or has nothing to show.
     *
     * @param string $layout the rendered layout, with SLOT where the body goes
     * @return array{html: string, text: string}|null
     */
    public static function compose(string $layout, string $subject, string $html, string $text): ?array
    {
        if (str_contains($html, self::MARKER)) {
            return null;
        }
        $body = preg_match('#<body[^>]*>(.*)</body>#is', $html, $match) ? $match[1] : $html;
        if (trim(strip_tags($body, '<img>')) === '') {
            if (trim($text) === '') {
                return null;
            }
            $body = self::paragraphs($text);
        }

        $wrapped = preg_replace_callback(
            '#<p[^>]*>' . self::SLOT . '</p>#',
            static fn () => '<div style="font-size:16px;line-height:1.55;color:#1f2933;">' . $body . '</div>',
            $layout
        );
        // Silverstripe's own emails use links relative to the site.
        if (preg_match('#<base\b[^>]*>#i', $html, $base)) {
            $wrapped = str_replace('<head>', '<head>' . $base[0], (string) $wrapped);
        }

        return [
            'html' => (string) $wrapped,
            'text' => trim($text) !== ''
                ? $text
                : trim(html_entity_decode(strip_tags($body), ENT_QUOTES, 'UTF-8')),
        ];
    }

    /** Plain text as escaped paragraphs, with web addresses made clickable. */
    public static function paragraphs(string $text): string
    {
        $html = '';
        foreach (preg_split('/\R{2,}/', trim($text)) ?: [] as $paragraph) {
            $escaped = htmlspecialchars($paragraph, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $linked = preg_replace('#https?://[^\s<]+#', '<a href="$0" style="word-break:break-all;">$0</a>', $escaped);
            $html .= '<p style="margin:0 0 16px;">' . nl2br((string) $linked) . '</p>';
        }
        return $html;
    }
}
