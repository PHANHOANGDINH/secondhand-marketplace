<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Làm sạch HTML của trang thông tin trước khi lưu.
 *
 * Only plain text formatting survives: no scripts, styles, classes, events, forms, frames or pictures. Links go to a page
 * of this site or to https/mailto/tel addresses, everything else loses its address.
 */
class ContentHtml
{
    private const TAGS = ['p', 'br', 'h2', 'h3', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote', 'hr'];

    public function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(200000)->allowElement('a', ['href'])->allowLinkSchemes(['https', 'mailto', 'tel'])->allowRelativeLinks()->forceAttribute('a', 'rel', 'noopener');
        foreach (self::TAGS as $tag) {
            $config = $config->allowElement($tag);
        }
        // An editor wraps lines in <div>: keep the text, drop the wrapper.
        foreach (['div', 'span', 'section', 'article', 'font', 'h1', 'h4', 'h5', 'h6', 'table', 'tbody', 'tr', 'td'] as $tag) {
            $config = $config->blockElement($tag);
        }

        return trim((new HtmlSanitizer($config))->sanitize($html));
    }
}
