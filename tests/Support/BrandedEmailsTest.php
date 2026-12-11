<?php

namespace BradTipper\RestfulFramework\Tests\Support;

use BradTipper\RestfulFramework\Support\BrandedEmails;
use PHPUnit\Framework\TestCase;

final class BrandedEmailsTest extends TestCase
{
    private function layout(): string
    {
        return '<html><head></head><body><h1>Heading</h1><p style="x">' . BrandedEmails::SLOT . '</p>'
            . '<footer>' . BrandedEmails::MARKER . ' App account.</footer></body></html>';
    }

    public function testPlainTextBecomesParagraphsWithClickableLinks(): void
    {
        $text = "Hello <b>there</b>.\n\nOpen it: https://app.example/invitations?token=abc";
        $composed = BrandedEmails::compose($this->layout(), 'Subject', '', $text);

        $this->assertNotNull($composed);
        $this->assertStringContainsString('Hello &lt;b&gt;there&lt;/b&gt;.', $composed['html']);
        $this->assertStringContainsString('<a href="https://app.example/invitations?token=abc"', $composed['html']);
        $this->assertStringNotContainsString(BrandedEmails::SLOT, $composed['html']);
        $this->assertSame($text, $composed['text']);
    }

    public function testTheEmptyHtmlSiliverstripeAddsToTextOnlyMailDoesNotHideTheText(): void
    {
        $empty = '<html><head><base href="https://api.example/"></head><body><div class="body"></div></body></html>';
        $composed = BrandedEmails::compose($this->layout(), 'Subject', $empty, 'Only text');

        $this->assertNotNull($composed);
        $this->assertStringContainsString('Only text', $composed['html']);
    }

    public function testAnHtmlBodyIsKeptAndTheBaseTagTravelsWithIt(): void
    {
        $html = '<html><head><base href="https://api.example/"></head><body><p>Hi Sam,</p><a href="Security/x">Reset</a></body></html>';
        $composed = BrandedEmails::compose($this->layout(), 'Subject', $html, '');

        $this->assertNotNull($composed);
        $this->assertStringContainsString('<p>Hi Sam,</p><a href="Security/x">Reset</a>', $composed['html']);
        $this->assertStringContainsString('<head><base href="https://api.example/">', $composed['html']);
        $this->assertStringContainsString('Hi Sam,Reset', $composed['text']);
    }

    public function testAnEmailAlreadyInTheLayoutIsLeftAlone(): void
    {
        $this->assertNull(BrandedEmails::compose($this->layout(), 'Subject', $this->layout(), 'text'));
    }

    public function testNothingToShowIsLeftAlone(): void
    {
        $this->assertNull(BrandedEmails::compose($this->layout(), 'Subject', '', '  '));
    }
}
