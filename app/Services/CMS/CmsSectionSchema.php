<?php

declare(strict_types=1);

namespace App\Services\CMS;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Section schema for the single Lamzya storefront theme.
 *
 * Setting types mirror Online Store input settings where useful:
 * text, textarea, url, image, color, range, checkbox, select
 * plus nested blocks (e.g. slideshow slides).
 */
final class CmsSectionSchema
{
    public const SETTING_TYPES = [
        'text',
        'textarea',
        'url',
        'image',
        'color',
        'range',
        'checkbox',
        'select',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'type' => 'hero',
                'label' => 'Hero',
                'settings' => [
                    ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => true],
                    ['type' => 'textarea', 'key' => 'subheading', 'label' => 'Subheading', 'required' => false],
                    ['type' => 'image', 'key' => 'image_url', 'label' => 'Background image', 'required' => false],
                    ['type' => 'color', 'key' => 'overlay_color', 'label' => 'Overlay color', 'required' => false, 'default' => '#1c1f24'],
                    ['type' => 'range', 'key' => 'overlay_opacity', 'label' => 'Overlay opacity', 'required' => false, 'min' => 0, 'max' => 90, 'step' => 5, 'default' => 45, 'unit' => '%'],
                    ['type' => 'text', 'key' => 'cta_label', 'label' => 'CTA label', 'required' => false],
                    ['type' => 'url', 'key' => 'cta_url', 'label' => 'CTA URL', 'required' => false],
                ],
                'blocks' => [],
            ],
            [
                'type' => 'image_with_text',
                'label' => 'Image with text',
                'settings' => [
                    ['type' => 'image', 'key' => 'image_url', 'label' => 'Image', 'required' => true],
                    ['type' => 'select', 'key' => 'image_position', 'label' => 'Image position', 'required' => false, 'options' => ['left', 'right'], 'default' => 'left'],
                    ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => true],
                    ['type' => 'textarea', 'key' => 'body', 'label' => 'Body', 'required' => false],
                    ['type' => 'text', 'key' => 'cta_label', 'label' => 'CTA label', 'required' => false],
                    ['type' => 'url', 'key' => 'cta_url', 'label' => 'CTA URL', 'required' => false],
                ],
                'blocks' => [],
            ],
            [
                'type' => 'slideshow',
                'label' => 'Slideshow',
                'settings' => [
                    ['type' => 'checkbox', 'key' => 'autoplay', 'label' => 'Autoplay', 'required' => false, 'default' => true],
                    ['type' => 'range', 'key' => 'height', 'label' => 'Min height (vh)', 'required' => false, 'min' => 40, 'max' => 90, 'step' => 5, 'default' => 70, 'unit' => 'vh'],
                ],
                'max_blocks' => 8,
                'blocks' => [
                    [
                        'type' => 'slide',
                        'label' => 'Slide',
                        'settings' => [
                            ['type' => 'image', 'key' => 'image_url', 'label' => 'Image', 'required' => true],
                            ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => false],
                            ['type' => 'textarea', 'key' => 'subheading', 'label' => 'Subheading', 'required' => false],
                            ['type' => 'text', 'key' => 'cta_label', 'label' => 'CTA label', 'required' => false],
                            ['type' => 'url', 'key' => 'cta_url', 'label' => 'CTA URL', 'required' => false],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'rich_text',
                'label' => 'Rich text',
                'settings' => [
                    ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => false],
                    ['type' => 'textarea', 'key' => 'body', 'label' => 'Body', 'required' => true],
                    ['type' => 'select', 'key' => 'align', 'label' => 'Alignment', 'required' => false, 'options' => ['left', 'center'], 'default' => 'left'],
                ],
                'blocks' => [],
            ],
            [
                'type' => 'featured_products',
                'label' => 'Featured products',
                'settings' => [
                    ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => false],
                    ['type' => 'select', 'key' => 'sort', 'label' => 'Sort', 'required' => false, 'options' => ['newest', 'price_asc', 'price_desc'], 'default' => 'newest'],
                    ['type' => 'range', 'key' => 'limit', 'label' => 'Products to show', 'required' => false, 'min' => 2, 'max' => 24, 'step' => 1, 'default' => 8],
                    ['type' => 'text', 'key' => 'collection', 'label' => 'Collection slug', 'required' => false],
                ],
                'blocks' => [],
            ],
            [
                'type' => 'featured_collections',
                'label' => 'Featured collections',
                'settings' => [
                    ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => false],
                    ['type' => 'range', 'key' => 'limit', 'label' => 'Collections to show', 'required' => false, 'min' => 2, 'max' => 12, 'step' => 1, 'default' => 6],
                ],
                'blocks' => [],
            ],
            [
                'type' => 'cta',
                'label' => 'Call to action',
                'settings' => [
                    ['type' => 'text', 'key' => 'heading', 'label' => 'Heading', 'required' => true],
                    ['type' => 'textarea', 'key' => 'body', 'label' => 'Body', 'required' => false],
                    ['type' => 'image', 'key' => 'image_url', 'label' => 'Background image', 'required' => false],
                    ['type' => 'color', 'key' => 'background_color', 'label' => 'Background color', 'required' => false, 'default' => '#1c1f24'],
                    ['type' => 'text', 'key' => 'cta_label', 'label' => 'CTA label', 'required' => false],
                    ['type' => 'url', 'key' => 'cta_url', 'label' => 'CTA URL', 'required' => false],
                ],
                'blocks' => [],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_column(self::definitions(), 'type');
    }

    /**
     * @param  mixed  $blocks
     * @return list<array{id: string, type: string, name: ?string, disabled: bool, settings: array<string, mixed>, blocks: list<array<string, mixed>>}>
     */
    public static function normalize(mixed $blocks): array
    {
        if (! is_array($blocks)) {
            return [];
        }

        $raw = array_is_list($blocks)
            ? $blocks
            : (is_array($blocks['sections'] ?? null) ? $blocks['sections'] : []);

        $sections = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? '');
            if ($type === 'featured_categories') {
                $type = 'featured_collections';
            }

            $settings = is_array($item['settings'] ?? null) ? $item['settings'] : [];
            if ($type === 'featured_products' && empty($settings['collection']) && ! empty($settings['category'])) {
                $settings['collection'] = $settings['category'];
            }

            $definition = self::definitionFor($type);
            if ($definition === null) {
                continue;
            }

            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '') {
                $id = (string) Str::ulid();
            }

            $name = trim((string) ($item['name'] ?? ''));
            if (mb_strlen($name) > 120) {
                $name = mb_substr($name, 0, 120);
            }

            $nested = is_array($item['blocks'] ?? null) ? $item['blocks'] : [];

            $sections[] = [
                'id' => $id,
                'type' => $type,
                'name' => $name !== '' ? $name : null,
                'disabled' => self::toBoolean($item['disabled'] ?? false),
                'settings' => self::sanitizeSettings($definition['settings'], $settings),
                'blocks' => self::normalizeNestedBlocks($definition, $nested),
            ];
        }

        return $sections;
    }

    public static function validateBlocks(Validator $validator, string $attribute = 'blocks'): void
    {
        $blocks = $validator->getData()[$attribute] ?? null;

        if ($blocks === null) {
            return;
        }

        if (! is_array($blocks)) {
            $validator->errors()->add($attribute, 'Blocks must be an array of sections.');

            return;
        }

        $raw = array_is_list($blocks)
            ? $blocks
            : (is_array($blocks['sections'] ?? null) ? $blocks['sections'] : null);

        if ($raw === null) {
            $validator->errors()->add($attribute, 'Blocks must be a list of sections or { sections: [...] }.');

            return;
        }

        foreach ($raw as $index => $item) {
            if (! is_array($item)) {
                $validator->errors()->add("{$attribute}.{$index}", 'Each section must be an object.');
                continue;
            }

            $type = (string) ($item['type'] ?? '');
            if ($type === 'featured_categories') {
                $type = 'featured_collections';
            }
            $definition = self::definitionFor($type);
            if ($definition === null) {
                $validator->errors()->add(
                    "{$attribute}.{$index}.type",
                    'Invalid section type. Allowed: '.implode(', ', self::types()).'.',
                );
                continue;
            }

            if (array_key_exists('name', $item) && $item['name'] !== null && ! is_string($item['name']) && ! is_numeric($item['name'])) {
                $validator->errors()->add("{$attribute}.{$index}.name", 'Section name must be a string.');
            } elseif (is_string($item['name'] ?? null) && mb_strlen($item['name']) > 120) {
                $validator->errors()->add("{$attribute}.{$index}.name", 'Section name may not be greater than 120 characters.');
            }

            if (array_key_exists('disabled', $item) && ! is_bool($item['disabled']) && ! in_array($item['disabled'], [0, 1, '0', '1', 'true', 'false'], true)) {
                $validator->errors()->add("{$attribute}.{$index}.disabled", 'Section disabled must be a boolean.');
            }

            $settings = is_array($item['settings'] ?? null) ? $item['settings'] : [];
            self::validateSettingFields($validator, "{$attribute}.{$index}.settings", $definition['settings'], $settings);

            $nested = is_array($item['blocks'] ?? null) ? $item['blocks'] : [];
            $maxBlocks = (int) ($definition['max_blocks'] ?? 0);
            if ($maxBlocks > 0 && count($nested) > $maxBlocks) {
                $validator->errors()->add("{$attribute}.{$index}.blocks", "This section allows at most {$maxBlocks} blocks.");
            }

            $allowedNested = collect($definition['blocks'] ?? [])->keyBy('type');
            foreach ($nested as $blockIndex => $block) {
                if (! is_array($block)) {
                    $validator->errors()->add("{$attribute}.{$index}.blocks.{$blockIndex}", 'Each nested block must be an object.');
                    continue;
                }

                $blockType = (string) ($block['type'] ?? '');
                if (! $allowedNested->has($blockType)) {
                    $validator->errors()->add("{$attribute}.{$index}.blocks.{$blockIndex}.type", 'Invalid nested block type.');
                    continue;
                }

                $blockDef = $allowedNested->get($blockType);
                $blockSettings = is_array($block['settings'] ?? null) ? $block['settings'] : [];
                self::validateSettingFields(
                    $validator,
                    "{$attribute}.{$index}.blocks.{$blockIndex}.settings",
                    $blockDef['settings'],
                    $blockSettings,
                );
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function definitionFor(string $type): ?array
    {
        foreach (self::definitions() as $definition) {
            if ($definition['type'] === $type) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private static function sanitizeSettings(array $fields, array $settings): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $hasValue = array_key_exists($key, $settings);
            $value = $hasValue ? $settings[$key] : ($field['default'] ?? null);

            if (! $hasValue && ! array_key_exists('default', $field)) {
                continue;
            }

            $clean[$key] = match ($field['type']) {
                'checkbox' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'range' => is_numeric($value) ? (int) $value : (int) ($field['default'] ?? 0),
                'image', 'url', 'text', 'textarea', 'color', 'select' => is_scalar($value) ? trim((string) $value) : '',
                default => $value,
            };
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<mixed>  $nested
     * @return list<array{id: string, type: string, settings: array<string, mixed>}>
     */
    private static function normalizeNestedBlocks(array $definition, array $nested): array
    {
        $allowed = collect($definition['blocks'] ?? [])->keyBy('type');
        if ($allowed->isEmpty()) {
            return [];
        }

        $maxBlocks = (int) ($definition['max_blocks'] ?? 50);
        $out = [];

        foreach ($nested as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            if (! $allowed->has($type)) {
                continue;
            }

            $blockDef = $allowed->get($type);
            $id = trim((string) ($block['id'] ?? ''));
            if ($id === '') {
                $id = (string) Str::ulid();
            }

            $settings = is_array($block['settings'] ?? null) ? $block['settings'] : [];
            $out[] = [
                'id' => $id,
                'type' => $type,
                'settings' => self::sanitizeSettings($blockDef['settings'], $settings),
            ];

            if (count($out) >= $maxBlocks) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $settings
     */
    private static function validateSettingFields(Validator $validator, string $prefix, array $fields, array $settings): void
    {
        foreach ($fields as $field) {
            $key = $field['key'];
            $path = "{$prefix}.{$key}";
            $value = $settings[$key] ?? null;
            $required = (bool) ($field['required'] ?? false);

            if ($required && blank($value) && $value !== 0 && $value !== '0' && $value !== false) {
                $validator->errors()->add($path, "The {$field['label']} field is required.");
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            match ($field['type']) {
                'range' => self::validateRange($validator, $path, $field, $value),
                'select' => self::validateSelect($validator, $path, $field, $value),
                'url' => self::validateUrl($validator, $path, $field, $value),
                'image' => self::validateImageValue($validator, $path, $field, $value),
                'color' => self::validateColor($validator, $path, $field, $value),
                'checkbox' => null,
                default => null,
            };
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function validateRange(Validator $validator, string $path, array $field, mixed $value): void
    {
        if (! is_numeric($value)) {
            $validator->errors()->add($path, "The {$field['label']} must be a number.");

            return;
        }

        $number = (int) $value;
        $min = (int) ($field['min'] ?? 0);
        $max = (int) ($field['max'] ?? 100);
        if ($number < $min || $number > $max) {
            $validator->errors()->add($path, "The {$field['label']} must be between {$min} and {$max}.");
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function validateSelect(Validator $validator, string $path, array $field, mixed $value): void
    {
        $options = $field['options'] ?? [];
        if (! in_array($value, $options, true)) {
            $validator->errors()->add($path, "The {$field['label']} is invalid.");
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function validateUrl(Validator $validator, string $path, array $field, mixed $value): void
    {
        if (! is_string($value)) {
            $validator->errors()->add($path, "The {$field['label']} must be a valid URL or path.");

            return;
        }

        // Allow relative storefront paths like /products.
        if (str_starts_with($value, '/')) {
            return;
        }

        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            $validator->errors()->add($path, "The {$field['label']} must be a valid URL or path.");
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function validateImageValue(Validator $validator, string $path, array $field, mixed $value): void
    {
        if (! is_string($value) || $value === '') {
            $validator->errors()->add($path, "The {$field['label']} must be an image URL.");

            return;
        }

        if (str_starts_with($value, '/storage/') || str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return;
        }

        $validator->errors()->add($path, "The {$field['label']} must be an uploaded image URL.");
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function validateColor(Validator $validator, string $path, array $field, mixed $value): void
    {
        if (! is_string($value) || ! preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
            $validator->errors()->add($path, "The {$field['label']} must be a hex color.");
        }
    }

    private static function toBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }
}
