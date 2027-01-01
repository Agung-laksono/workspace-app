<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del', 'ins',
        'sub', 'sup', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
        'blockquote', 'pre', 'code', 'hr', 'a', 'img', 'span', 'div',
        'table', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'figure', 'figcaption',
    ];

    private const DROP_WITH_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet',
        'svg', 'math', 'form', 'input', 'textarea', 'button', 'select',
        'option', 'meta', 'link', 'base', 'frame', 'frameset',
    ];

    private const ALLOWED_ATTRS = [
        '*' => ['class', 'style', 'title'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height'],
        'table' => ['border', 'cellpadding', 'cellspacing'],
        'colgroup' => ['span', 'width'],
        'col' => ['span', 'width'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];

    private const ALLOWED_CSS_PROPS = [
        'color', 'background-color', 'text-align', 'font-weight', 'font-style',
        'font-size', 'line-height', 'text-decoration', 'text-decoration-line',
        'max-width', 'width', 'height', 'padding', 'padding-top', 'padding-right',
        'padding-bottom', 'padding-left', 'margin', 'border', 'border-width',
        'border-style', 'border-color', 'border-top', 'border-right', 'border-bottom',
        'border-left', 'border-collapse', 'list-style-type', 'vertical-align', 'white-space',
    ];

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html;
        }

        if (strip_tags($html) === $html) {
            return $html;
        }

        $previousState = libxml_use_internal_errors(true);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<?xml encoding="utf-8" ?><div id="__sanitizer_root__">'.$html.'</div>';
        $doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        $root = $doc->getElementById('__sanitizer_root__');
        if (! $root) {
            return e($html);
        }

        self::sanitizeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $doc->saveHTML($child);
        }

        return $output;
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
                continue;
            }

            if (! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT_TAGS, true)) {
                $parent->removeChild($node);
                continue;
            }

            self::sanitizeChildren($node);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            self::sanitizeAttributes($node, $tag);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowedForTag = array_merge(self::ALLOWED_ATTRS['*'], self::ALLOWED_ATTRS[$tag] ?? []);
        $toRemove = [];

        foreach ($element->attributes as $attr) {
            $name = strtolower($attr->name);
            if (str_starts_with($name, 'on') || ! in_array($name, $allowedForTag, true)) {
                $toRemove[] = $attr->name;
            }
        }

        foreach ($toRemove as $attrName) {
            $element->removeAttribute($attrName);
        }

        if ($tag === 'a' && $element->hasAttribute('href')) {
            $href = trim($element->getAttribute('href'));
            if (! self::isSafeUrl($href, true)) {
                $element->removeAttribute('href');
            }
            if (strtolower($element->getAttribute('target')) === '_blank') {
                $element->setAttribute('rel', 'noopener noreferrer');
            }
        }

        if ($tag === 'img' && $element->hasAttribute('src')) {
            $src = trim($element->getAttribute('src'));
            if (! self::isSafeUrl($src, false)) {
                $element->parentNode?->removeChild($element);

                return;
            }
        }

        if ($element->hasAttribute('style')) {
            $cleanStyle = self::sanitizeStyle($element->getAttribute('style'));
            if ($cleanStyle === '') {
                $element->removeAttribute('style');
            } else {
                $element->setAttribute('style', $cleanStyle);
            }
        }
    }

    private static function isSafeUrl(string $url, bool $allowMailtoAndHash): bool
    {
        if ($url === '') {
            return false;
        }

        $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($url)) ?? '';

        if (str_starts_with($normalized, '/') && ! str_starts_with($normalized, '//')) {
            return true;
        }

        if ($allowMailtoAndHash && (str_starts_with($normalized, '#') || str_starts_with($normalized, 'mailto:'))) {
            return true;
        }

        return str_starts_with($normalized, 'http://') || str_starts_with($normalized, 'https://');
    }

    private static function sanitizeStyle(string $style): string
    {
        if (preg_match('/(url\s*\(|expression\s*\(|@import|javascript:|vbscript:)/i', $style)) {
            return '';
        }

        $clean = [];
        foreach (explode(';', $style) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }
            [$prop, $val] = explode(':', $declaration, 2);
            $prop = strtolower(trim($prop));
            $val = trim($val);
            if ($val !== '' && in_array($prop, self::ALLOWED_CSS_PROPS, true)) {
                $clean[] = "{$prop}: {$val}";
            }
        }

        return implode('; ', $clean);
    }
}
