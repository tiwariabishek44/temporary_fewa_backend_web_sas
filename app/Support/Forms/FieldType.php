<?php

namespace App\Support\Forms;

/**
 * Catalog of the form-generator field types and small helpers around them.
 *
 * Mirrors the field-type vocabulary already used by BusinessListingFieldDefinition /
 * RegistrationField. Each type defines how it renders (public Blade partial), how it
 * validates (rule fragment), and how its value serializes into a submission's `answers`.
 */
class FieldType
{
    public const TEXT = 'text';

    public const TEXTAREA = 'textarea';

    public const NUMBER = 'number';

    public const EMAIL = 'email';

    public const PHONE = 'phone';

    public const URL = 'url';

    public const DATE = 'date';

    public const SELECT = 'select';

    public const RADIO = 'radio';

    public const CHECKBOX = 'checkbox';

    public const FILE = 'file';

    public const LOCATION = 'location';

    public const IMAGE = 'image';

    /** All 13 supported field types, in canonical builder order. */
    public const ALL = [
        self::TEXT, self::TEXTAREA, self::NUMBER, self::EMAIL, self::PHONE,
        self::URL, self::DATE, self::SELECT, self::RADIO, self::CHECKBOX,
        self::FILE, self::LOCATION, self::IMAGE,
    ];

    /** Choice types whose values are constrained to a defined option set. */
    public const CHOICE = [self::SELECT, self::RADIO, self::CHECKBOX];

    /**
     * Aspect ratios an IMAGE field may be auto-cropped to (center cover-crop on
     * submit). Shared by the admin ratio picker (form-builder view), the builder
     * validation (Rule::in), and kept in one place so the two never drift.
     */
    public const ASPECT_RATIOS = ['1:1', '4:3', '3:4', '16:9', '9:16', '3:2', '2:3'];

    public static function hasOptions(string $type): bool
    {
        return in_array($type, self::CHOICE, true);
    }

    public static function isValid(string $type): bool
    {
        return in_array($type, self::ALL, true);
    }
}
