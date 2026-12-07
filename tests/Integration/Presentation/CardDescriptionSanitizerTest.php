<?php

declare(strict_types=1);

namespace App\Tests\Integration\Presentation;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class CardDescriptionSanitizerTest extends KernelTestCase
{
    private HtmlSanitizerInterface $sanitizer;

    protected function setUp(): void
    {
        self::bootKernel();
        $sanitizer = self::getContainer()->get('html_sanitizer.sanitizer.app.card_description');
        self::assertInstanceOf(HtmlSanitizerInterface::class, $sanitizer);
        $this->sanitizer = $sanitizer;
    }

    public function testRemovesScripts(): void
    {
        $result = $this->sanitizer->sanitize('<p>Hello</p><script>alert(1)</script>');

        self::assertStringNotContainsString('script', $result);
        self::assertStringContainsString('<p>Hello</p>', $result);
    }

    public function testRemovesEventHandlersAndJavascriptLinks(): void
    {
        $result = $this->sanitizer->sanitize(
            '<img src="x" onerror="alert(1)"><a href="javascript:alert(1)">link</a><p onclick="alert(1)">x</p>'
        );

        self::assertStringNotContainsString('onerror', $result);
        self::assertStringNotContainsString('onclick', $result);
        self::assertStringNotContainsString('javascript:', $result);
    }

    public function testKeepsQuillChecklist(): void
    {
        $html = '<ol><li data-list="checked"><span class="ql-ui" contenteditable="false"></span>Done</li>'
            . '<li data-list="unchecked"><span class="ql-ui" contenteditable="false"></span>Todo</li></ol>';

        $result = $this->sanitizer->sanitize($html);

        self::assertStringContainsString('data-list="checked"', $result);
        self::assertStringContainsString('data-list="unchecked"', $result);
        self::assertStringContainsString('class="ql-ui"', $result);
    }

    public function testKeepsQuillFormatting(): void
    {
        $html = '<h2>Title</h2><p class="ql-align-center"><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> '
            . '<span style="color: rgb(230, 0, 0);">red</span></p>'
            . '<ol><li data-list="bullet" class="ql-indent-1">item</li></ol>'
            . '<blockquote>quote</blockquote>'
            . '<p><a href="https://example.com" target="_blank">link</a></p>';

        $result = $this->sanitizer->sanitize($html);

        foreach (['<h2>', 'class="ql-align-center"', '<strong>', '<em>', '<u>', '<s>', 'style="color: rgb(230, 0, 0);"', 'class="ql-indent-1"', '<blockquote>', 'href="https://example.com"', 'target="_blank"', 'rel="noopener noreferrer"'] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
    }
}
