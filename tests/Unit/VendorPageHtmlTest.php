<?php

namespace Tests\Unit;

use App\Support\VendorPage\VendorPageHtml;
use PHPUnit\Framework\TestCase;

/**
 * The vendor page's own HTML allow-list (Advantage Collective spec, Dec 7
 * 2026, rule 10): Brand SEO intro and page copy, and FAQ text.
 */
class VendorPageHtmlTest extends TestCase
{
    public function test_allowed_tags_and_the_two_chip_classes_are_kept(): void
    {
        $html = (string) VendorPageHtml::clean(
            '<p>Intro <strong>bold</strong> <em>soft</em></p>'
            .'<ul class="chips"><li>Ships from the US</li><li class="chip-warn">No lab report yet</li></ul>'
            .'<table><thead><tr><th>Size</th></tr></thead><tbody><tr><td>10mg</td></tr></tbody></table>'
            .'<details><summary>More</summary><p>Inside</p></details>'
        );

        $this->assertStringContainsString('<ul class="chips">', $html);
        $this->assertStringContainsString('<li class="chip-warn">No lab report yet</li>', $html);
        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringContainsString('<em>soft</em>', $html);
        $this->assertStringContainsString('<th>Size</th>', $html);
        $this->assertStringContainsString('<td>10mg</td>', $html);
        $this->assertStringContainsString('<details>', $html);
        $this->assertStringContainsString('<summary>More</summary>', $html);
    }

    public function test_scripts_handlers_frames_styles_images_and_unsafe_links_are_removed(): void
    {
        $html = (string) VendorPageHtml::clean(
            '<p onclick="steal()" style="color:red" class="lead chips">Hi</p>'
            .'<script>alert(1)</script>'
            .'<iframe src="https://evil.example/frame"></iframe>'
            .'<a href="javascript:alert(2)">bad</a>'
            .'<a href="//evil.example/x">other site</a>'
            .'<a href="https://example.com/a" target="_blank" onmouseover="x()">good</a>'
            .'<a href="/compare/bpc-157">site</a>'
            .'<img src="x.png" onerror="x()">'
            .'<h1>Big</h1><h4>Small</h4><b>Bold</b>'
        );

        foreach (['<script', 'alert(', 'onclick', 'onmouseover', 'onerror', 'style=', '<iframe', 'javascript:', 'evil.example', 'target=', '<img', 'lead'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
        $this->assertStringContainsString('<p class="chips">Hi</p>', $html);
        $this->assertStringContainsString('<a href="https://example.com/a">good</a>', $html);
        $this->assertStringContainsString('<a href="/compare/bpc-157">site</a>', $html);
        $this->assertStringContainsString('<a>bad</a>', $html);
        // Headings the page cannot hold become allowed ones.
        $this->assertStringContainsString('<h2>Big</h2>', $html);
        $this->assertStringContainsString('<h3>Small</h3>', $html);
        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringNotContainsString('<h1', $html);
    }

    public function test_empty_copy_is_null(): void
    {
        $this->assertNull(VendorPageHtml::clean(null));
        $this->assertNull(VendorPageHtml::clean('   '));
        $this->assertNull(VendorPageHtml::clean('<p></p>'));
        $this->assertNull(VendorPageHtml::clean('<script>alert(1)</script>'));
    }

    public function test_only_web_and_site_links_are_safe(): void
    {
        $this->assertTrue(VendorPageHtml::safeHref('https://example.com/page'));
        $this->assertTrue(VendorPageHtml::safeHref('http://example.com'));
        $this->assertTrue(VendorPageHtml::safeHref('/compare/bpc-157'));
        $this->assertTrue(VendorPageHtml::safeHref('#faq'));

        $this->assertFalse(VendorPageHtml::safeHref('javascript:alert(1)'));
        $this->assertFalse(VendorPageHtml::safeHref("java\tscript:alert(1)"));
        $this->assertFalse(VendorPageHtml::safeHref('JaVaScRiPt:alert(1)'));
        $this->assertFalse(VendorPageHtml::safeHref('data:text/html,hi'));
        $this->assertFalse(VendorPageHtml::safeHref('mailto:a@example.com'));
        $this->assertFalse(VendorPageHtml::safeHref('//evil.example/x'));
        $this->assertFalse(VendorPageHtml::safeHref('#'));
        $this->assertFalse(VendorPageHtml::safeHref(''));
    }

    public function test_text_is_plain_and_keeps_a_less_than_sign_that_opens_no_tag(): void
    {
        $this->assertSame('Ships in <24 hours', VendorPageHtml::text('Ships in <24 hours'));
        $this->assertSame('Hello', VendorPageHtml::text('<b>Hello</b>'));
        // Encoded tags are decoded first, so they cannot come back as tags.
        $this->assertSame('x', VendorPageHtml::text('&lt;script&gt;x&lt;/script&gt;'));
        $this->assertStringNotContainsString('</script', (string) VendorPageHtml::text('<<b>/script>'));
        $this->assertNull(VendorPageHtml::text('   '));
        $this->assertNull(VendorPageHtml::text('<p></p>'));
        $this->assertNull(VendorPageHtml::text(null));
    }

    public function test_faq_pairs_are_plain_text_and_need_both_halves(): void
    {
        $this->assertSame(
            [['question' => 'Where is it based?', 'answer' => 'In Austin.']],
            VendorPageHtml::faqs([
                ['question' => '<h3>Where is it based?</h3>', 'answer' => '<p>In <strong>Austin</strong>.</p>'],
                ['question' => 'No answer?', 'answer' => '  '],
                ['question' => '', 'answer' => 'No question.'],
                'not a pair',
            ])
        );
    }
}
