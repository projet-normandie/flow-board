<?php

declare(strict_types=1);

namespace App\Infrastructure\HtmlSanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Narrows the attributes the card description sanitizer lets through to what
 * the Quill toolbar produces, so a description cannot restyle the page (fake
 * login overlay, tracking background images):
 * - class: only ql-* tokens (indent, align, checklist marker...);
 * - style: only color and background-color with a plain color value;
 * - contenteditable: only "false" (Quill checklist marker).
 */
final class QuillAttributeSanitizer implements AttributeSanitizerInterface
{
    private const string CLASS_PATTERN = '/^ql-[a-z0-9-]+$/';
    private const array STYLE_PROPERTIES = ['color', 'background-color'];
    private const string COLOR_PATTERN = '/^(#[0-9a-f]{3,8}|rgba?\(\s*[\d.]+%?\s*,\s*[\d.]+%?\s*,\s*[\d.]+%?\s*(,\s*[\d.]+%?\s*)?\)|[a-z]+)$/i';

    public function getSupportedElements(): ?array
    {
        return null;
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['class', 'style', 'contenteditable'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return match ($attribute) {
            'class' => $this->sanitizeClass($value),
            'style' => $this->sanitizeStyle($value),
            'contenteditable' => strtolower(trim($value)) === 'false' ? 'false' : null,
            default => $value,
        };
    }

    private function sanitizeClass(string $value): ?string
    {
        $tokens = preg_split('/\s+/', trim($value), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = array_filter($tokens, static fn (string $token): bool => preg_match(self::CLASS_PATTERN, $token) === 1);

        return $kept === [] ? null : implode(' ', $kept);
    }

    private function sanitizeStyle(string $value): ?string
    {
        $kept = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $propertyValue] = array_map('trim', explode(':', $declaration, 2)) + [1 => ''];
            $property = strtolower($property);

            if (\in_array($property, self::STYLE_PROPERTIES, true) && preg_match(self::COLOR_PATTERN, $propertyValue) === 1) {
                $kept[] = $property . ': ' . $propertyValue;
            }
        }

        return $kept === [] ? null : implode('; ', $kept) . ';';
    }
}
